<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/** FAC044-only evidence for an original confirmed bank CHARGE.
 * The bank reference identifies the receipt, never its economic owner.
 * The independent signed accounting source must attest the exact scope
 * constructed from locked rows. This reader cannot reserve or pay money.
 */
final class PendingRefundBankReceiptEvidence
{
    public const SCHEMA='FAC044_BANK_RECEIPT_V1';

    private static function require(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: original bank receipt not established');
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q instanceof \PDOStatement || !$q->execute($args))
            throw new \RuntimeException('FAC044 bank receipt read unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function cents(mixed $v):int
    {
        self::require(is_string($v) && preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$v)===1);
        $c=TransitionalCourseTerms::cents($v);
        self::require($c>0);
        return $c;
    }

    private static function reference(mixed $v):bool
    {
        return is_string($v) && $v!=='' && trim($v)===$v && strlen($v)<=160;
    }

    /** Require canonical claim(s) and no ambiguous legacy flat reference.
     * Both historical bank aliases, when present, must refer to this UUID.
     */
    private static function claims(PDO $db,string $uuid,string $column,string $value,array $keys):void
    {
        $marks=implode(',',array_fill(0,count($keys),'?'));
        $claims=self::rows($db,"SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim
            WHERE RECEIPT_KEY IN ($marks) ORDER BY RECEIPT_KEY FOR UPDATE",$keys);
        self::require(count($claims)>=1 && count($claims)<=count($keys));
        $seen=[];
        foreach ($claims as $row) {
            $key=$row['RECEIPT_KEY'];
            self::require(in_array($key,$keys,true) && !isset($seen[$key]) && $row['UUID_PAYMENT']===$uuid);
            $seen[$key]=true;
        }
        // Column is selected only by the two static calls below.
        $legacy=self::rows($db,"SELECT UUID_PAYMENT FROM payment_transaction
            WHERE $column=? ORDER BY UUID_PAYMENT LIMIT 2 FOR UPDATE",[$value]);
        self::require(count($legacy)===1 && $legacy[0]['UUID_PAYMENT']===$uuid);
    }

    /** Private accounting publisher / verifier contract. Builds an unsigned
     * scope from already locked source + canonical snapshot root; the caller
     * still needs independent BANK accounting evidence before signing it.
     * No ownership is inferred from IDPAG, bank name or payment reference.
     */
    public static function scope(PDO $db,string $lot,array $root,array $source,string $owner,string $evidenceRef):array
    {
        self::require($db->inTransaction() && $db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            && !array_key_exists('incoming_transfer_uuid',$root)
            && CourseReceiptOwnershipJournal::uuid($lot)
            && ($root['root_movement_uuid']??null)===$lot
            && CourseReceiptOwnershipJournal::uuid($root['uuid_payment']??null)
            && CourseReceiptOwnershipJournal::uuid($root['uuid_factura']??null)
            && is_int($root['line_id']??null) && $root['line_id']>0
            && is_int($source['enrollment_id']??null) && $source['enrollment_id']>0
            && ($root['root_enrollment_id']??null)===$source['enrollment_id']
            && is_int($source['idpag']??null) && $source['idpag']>0
            && is_int($root['remaining_cents']??null) && $root['remaining_cents']>0);
        $uuid=$root['uuid_payment'];
        $rows=self::rows($db,'SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,METODE,IMPORT,DATA_MOVIMENT,
            PROVIDER_REF,DS_ORDER,IDPAG,REFERENCIA_BANCARIA,BANK_NAME
            FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        self::require(count($rows)===1);
        $p=$rows[0];
        self::require($p['UUID_PAYMENT']===$uuid && $p['TIPUS_MOVIMENT']==='CHARGE'
            && $p['ESTAT']==='CONFIRMED' && $p['METODE']==='TRANSFERENCIA'
            && ($p['DS_ORDER']===null || $p['DS_ORDER']==='')
            && (string)$p['IDPAG']===(string)$source['idpag']
            && self::reference($p['REFERENCIA_BANCARIA'])
            && is_string($p['DATA_MOVIMENT']) && $p['DATA_MOVIMENT']!==''
            && ($p['PROVIDER_REF']===null || $p['PROVIDER_REF']==='' || self::reference($p['PROVIDER_REF']))
            && ($p['BANK_NAME']===null || is_string($p['BANK_NAME'])));
        $gross=self::cents($p['IMPORT']);
        self::claims($db,$uuid,'REFERENCIA_BANCARIA',$p['REFERENCIA_BANCARIA'],
            ['BANK_REFERENCE|'.$p['REFERENCIA_BANCARIA'],'BANK_REF|'.$p['REFERENCIA_BANCARIA']]);
        if ($p['PROVIDER_REF']!==null && $p['PROVIDER_REF']!=='')
            self::claims($db,$uuid,'PROVIDER_REF',$p['PROVIDER_REF'],['PROVIDER_REF|'.$p['PROVIDER_REF']]);

        $roots=(new EnrollmentFundMovementRepository(new UuidGenerator()))
            ->findExternalAllocationsForPayment($db,$uuid,true);
        self::require(count($roots)>0 && count($roots)<=200);
        $parts=[];$total=0;
        foreach ($roots as $row) {
            $id=$row['UUID_MOVEMENT'];
            self::require(CourseReceiptOwnershipJournal::uuid($id) && !isset($parts[$id])
                && $row['UUID_PAYMENT']===$uuid && $row['UUID_FACTURA']===$root['uuid_factura']
                && (string)$row['ID_FACTURA_LINIA']===(string)$root['line_id']
                && (string)$row['ID_INSC_DESTI']===(string)$source['enrollment_id']
                && $row['CURRENCY']==='EUR');
            $c=self::cents($row['IMPORT']);
            self::require($c<=$gross-$total);
            $parts[$id]=$c;$total+=$c;
        }
        self::require($total===$gross && isset($parts[$lot]) && $root['remaining_cents']<=$parts[$lot]);
        ksort($parts,SORT_STRING);
        $allocations=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO
            FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE',[$uuid]);
        self::require(count($allocations)>0 && count($allocations)<=200);
        $allocated=0;$allocationFacts=[];
        foreach ($allocations as $row) {
            self::require($row['UUID_FACTURA']===$root['uuid_factura']
                && is_string($row['TIPUS_ASSIGNACIO']) && $row['TIPUS_ASSIGNACIO']!=='');
            $c=self::cents($row['IMPORT_ASSIGNAT']);
            self::require($c<=$gross-$allocated);
            $allocated+=$c;
            $allocationFacts[]=[$row['TIPUS_ASSIGNACIO'],$c];
        }
        self::require($allocated===$gross);
        $proof=[
            'verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>$evidenceRef,
            'owner_key'=>$owner,'lot_uuid'=>$lot,'root_movement_uuid'=>$lot,'uuid_payment'=>$uuid,
            'uuid_factura'=>$root['uuid_factura'],'line_id'=>$root['line_id'],
            'root_enrollment_id'=>$source['enrollment_id'],'current_enrollment_id'=>$source['enrollment_id'],
            'current_idpag'=>$source['idpag'],'remaining_cents'=>$root['remaining_cents'],
        ];
        self::require(TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof)===$owner);
        // Bind all receipt facts (including nullable bank/provider fields)
        // without exposing them outside the private evidence producer.
        return $proof+['schema'=>self::SCHEMA,'original_idpag'=>$source['idpag'],
            'confirmed_charge_cents'=>$gross,'original_lot_cents'=>$parts[$lot],
            'receipt_fingerprint'=>hash('sha256',json_encode([
                $p['DATA_MOVIMENT'],$p['REFERENCIA_BANCARIA'],$p['BANK_NAME'],$p['PROVIDER_REF'],
                $parts,$allocationFacts
            ],JSON_THROW_ON_ERROR))];
    }

    public static function read(PDO $sif,PDO $web,string $lot,array $root,array $source,array $signed):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        if (($signed['schema']??null)!==self::SCHEMA
            || !is_string($signed['owner_key']??null) || !is_string($signed['evidence_ref']??null)) return [];
        try {
            // The new persisted accounting source has a reserved reference
            // namespace. Every preview/admission must consult that *live*
            // certificate as well as the existing independent signed pair.
            // A missing, revoked, changed or expired certificate cannot fall
            // back to the legacy signed-bank-only proof.
            if (str_starts_with($signed['evidence_ref'],'accounting-v1:')) {
                $current=AccountingReceiptOwnership::readPrivateCurrent($sif,$web,$lot,$root,$source);
                if (!is_array($current) || ($current['owner_key']??null)!==$signed['owner_key']
                    || ($current['evidence_ref']??null)!==$signed['evidence_ref']) return [];
            }
            $scope=self::scope($sif,$lot,$root,$source,$signed['owner_key'],$signed['evidence_ref']);
            ksort($signed,SORT_STRING);ksort($scope,SORT_STRING);
            if ($signed!==$scope) return [];
            // The common availability reader gets only its opaque ownership
            // fields; no fingerprint, bank details or destination authority.
            return array_intersect_key($scope,array_flip(['verified','evidence_source','evidence_ref',
                'owner_key','lot_uuid','root_movement_uuid','uuid_payment','uuid_factura','line_id',
                'root_enrollment_id','current_enrollment_id','current_idpag','remaining_cents']));
        } catch (\DomainException $e) {
            return [];
        } finally {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        }
    }
}
