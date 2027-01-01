<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * UC071-only receipt composition. The shared snapshot has already reconciled
 * and traced each residual lot through immutable CONSUMES edges to one real
 * EXTERNAL_ALLOCATION. Reuse the canonical direct-root certificate reader
 * (#2179/UC090) and bind its independent approval to the current lot/IDPAG.
 * Never reinterpret a transfer as a payment or derive the owner from a DNI,
 * the destination's fiscal recipient or its new IDPAG.
 */
final class TransitionalCourseChangeReceiptEvidence
{
    private static function uuid(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1; }

    private static function positiveId(mixed $v):bool
    { return is_int($v)&&$v>0&&$v<=2147483647; }

    /** Transform only the location of an already canonical physical receipt.
     * The current root comes from the shared locked snapshot, not HTTP. Its
     * current invoice scope is separate from the original receipt's invoice.
     * This pure transformation neither approves nor changes a movement. */
    public static function inheritedScope(array $physical,string $lot,array $root,array $source,int $originalIdpag):?array
    {
        if (!self::uuid($lot)||!self::uuid($root['root_movement_uuid']??null)
            ||$lot===$root['root_movement_uuid']||($root['incoming_transfer_uuid']??null)!==$lot
            ||!self::positiveId($root['root_enrollment_id']??null)
            ||!self::positiveId($source['enrollment_id']??null)||!self::positiveId($source['idpag']??null)
            ||!self::positiveId($originalIdpag)||$source['idpag']===$originalIdpag
            ||$source['enrollment_id']===$root['root_enrollment_id']
            ||($physical['verified']??null)!==true
            ||($physical['lot_uuid']??null)!==$root['root_movement_uuid']
            ||($physical['current_enrollment_id']??null)!==$root['root_enrollment_id']
            ||($physical['current_idpag']??null)!==$originalIdpag
            ||($physical['original_idpag']??null)!==$originalIdpag
            ||!array_key_exists('current_invoice_uuid',$root)
            ||($root['current_invoice_uuid']!==null&&!self::uuid($root['current_invoice_uuid']))) return null;
        foreach (['root_movement_uuid','root_enrollment_id','uuid_payment','uuid_factura','line_id','remaining_cents'] as $name)
            if (!array_key_exists($name,$root)||!array_key_exists($name,$physical)||$root[$name]!==$physical[$name]) return null;
        if (!is_int($root['remaining_cents'])||$root['remaining_cents']<=0
            ||!is_int($physical['original_lot_cents']??null)||$physical['original_lot_cents']<$root['remaining_cents']
            ||!is_int($physical['confirmed_charge_cents']??null)||$physical['confirmed_charge_cents']<$physical['original_lot_cents']) return null;
        // New fingerprint for inherited lots, original direct-root scope
        // remains byte-for-byte unchanged for existing signed approvals.
        $scope=$physical;
        $scope['lot_uuid']=$lot;
        $scope['current_enrollment_id']=$source['enrollment_id'];
        $scope['current_idpag']=$source['idpag'];
        $scope['current_invoice_uuid']=$root['current_invoice_uuid'];
        $scope['incoming_transfer_uuid']=$lot;
        return TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$scope)!==null?$scope:null;
    }

    /** Consume ONLY the verified roots supplied by TransitionalEnrollmentFundSnapshot.
     * The independent current-approval callback receives the actual current
     * scope, never an approval for another lot or a superseded residual. */
    public static function reader(\Closure $approval,?\Closure $accountingApproval=null):\Closure
    {
        $direct=CourseTermsFundEvidence::verifiedReceiptReader($approval,false,$accountingApproval);
        return static function(PDO $sif,PDO $web,string $lot,array $root,array $source)use($direct,$approval,$accountingApproval):array {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            if ($lot===($root['root_movement_uuid']??null)) return $direct($sif,$web,$lot,$root,$source);
            try {
                if (!self::uuid($lot)||!self::uuid($root['root_movement_uuid']??null)
                    ||!self::uuid($root['uuid_payment']??null)||($root['incoming_transfer_uuid']??null)!==$lot
                    ||!self::positiveId($root['root_enrollment_id']??null)
                    ||!self::positiveId($source['enrollment_id']??null)||!self::positiveId($source['idpag']??null)
                    ||!is_int($root['remaining_cents']??null)||$root['remaining_cents']<=0) return [];
                // The shared snapshot already holds the provenance rows.
                // Recheck the exact receiving movement and current fiscal scope;
                // do not infer the original invoice from the receiving movement.
                $q=$sif->prepare("SELECT m.MOVEMENT_TYPE,m.ID_INSC_DESTI,m.CURRENCY,m.IMPORT,
                    m.UUID_FACTURA,m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA
                    FROM enrollment_fund_movement m WHERE m.UUID_MOVEMENT=?
                    AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                        WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)
                    LIMIT 2 FOR UPDATE");
                if (!$q||!$q->execute([$lot])) throw new \RuntimeException('UC071 inherited movement unavailable');
                $rows=$q->fetchAll(PDO::FETCH_ASSOC);
                if (count($rows)!==1||$rows[0]['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'
                    ||(string)$rows[0]['ID_INSC_DESTI']!==(string)$source['enrollment_id']
                    ||$rows[0]['CURRENCY']!=='EUR'
                    ||!array_key_exists('current_invoice_uuid',$root)
                    ||TransitionalEnrollmentFundSnapshot::currentInvoiceScope($rows[0])!==$root['current_invoice_uuid']
                    ||TransitionalCourseTerms::cents((string)$rows[0]['IMPORT'])<$root['remaining_cents']) return [];
                // Original IDPAG is the immutable physical CHARGE, not the
                // current enrollment's projection or a payer profile.
                $q=$sif->prepare("SELECT IDPAG FROM payment_transaction
                    WHERE UUID_PAYMENT=? AND TIPUS_MOVIMENT='CHARGE' AND ESTAT='CONFIRMED' LIMIT 2 FOR UPDATE");
                if (!$q||!$q->execute([$root['uuid_payment']])) throw new \RuntimeException('UC071 original receipt unavailable');
                $ids=$q->fetchAll(PDO::FETCH_COLUMN);
                if (count($ids)!==1||(!is_int($ids[0])&&!is_string($ids[0]))
                    ||preg_match('/^[1-9][0-9]{0,9}$/D',(string)$ids[0])!==1
                    ||!self::positiveId((int)$ids[0])) return [];
                $originalIdpag=(int)$ids[0];
                $physicalSource=['enrollment_id'=>$root['root_enrollment_id'],'idpag'=>$originalIdpag];
                $physicalRoot=$root;
                unset($physicalRoot['incoming_transfer_uuid'],$physicalRoot['current_invoice_uuid']);
                $bound=null;
                // The canonical reader verifies real certificate, original
                // amount, original line and allocation before this closure.
                // Reuse it even on successive changes; never read a new payer.
                // Each rail retains its own independent approval, including
                // the accounting certificate and its exact inherited scope.
                $bind=static function(\Closure $current)use($sif,$web,$lot,$root,$source,$originalIdpag,&$bound):\Closure {
                    return static function(PDO $s,PDO $w,array $scope)use($sif,$web,$lot,$root,$source,$originalIdpag,$current,&$bound):bool {
                        if ($s!==$sif||$w!==$web) return false;
                        $candidate=self::inheritedScope($scope,$lot,$root,$source,$originalIdpag);
                        if ($candidate===null||$current($s,$w,$candidate)!==true) return false;
                        $bound=$candidate;
                        return true;
                    };
                };
                $reader=CourseTermsFundEvidence::verifiedReceiptReader($bind($approval),false,
                    $accountingApproval===null?null:$bind($accountingApproval));
                $proof=$reader($sif,$web,$root['root_movement_uuid'],$physicalRoot,$physicalSource);
                if ($proof===[]||$bound===null) return [];
                // Only canonical opaque ownership fields enter the shared
                // evidence adapter. Extended receipt facts stay in the digest.
                return array_intersect_key($bound,array_flip(['verified','evidence_source','evidence_ref',
                    'lot_uuid','root_movement_uuid','uuid_payment','uuid_factura','line_id',
                    'root_enrollment_id','current_enrollment_id','current_idpag','remaining_cents','owner_key']));
            } finally {
                CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            }
        };
    }

    /** Course-change-specific receiver for the existing typed snapshot
     * adapter. The destination follows the original owner per lot; no
     * consent evidence, replacement owner or new monetary capability. */
    public static function ownership(\Closure $approval,bool $destinationAllowed,?\Closure $accountingApproval=null):\Closure
    {
        $reader=self::reader($approval,$accountingApproval);
        return static function(PDO $sif,PDO $web,string $lot,array $root,array $source,?array $target)use($reader,$destinationAllowed):array {
            if ($target!==null&&!$destinationAllowed) return [];
            $proof=$reader($sif,$web,$lot,$root,$source);
            $owner=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof);
            if ($owner===null) return [];
            if ($target===null) return $proof;
            if (!self::positiveId($target['enrollment_id']??null)||!self::positiveId($target['idpag']??null)
                ||$target['enrollment_id']===$source['enrollment_id']||$target['idpag']===$source['idpag']) return [];
            return $proof+['destination_enrollment_id'=>$target['enrollment_id'],
                'destination_idpag'=>$target['idpag'],'destination_owner_key'=>$owner];
        };
    }
}
