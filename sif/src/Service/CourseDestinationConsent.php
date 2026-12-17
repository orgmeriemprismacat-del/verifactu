<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Transitional consent for one exact residual lot and the same economic owner.
 * This is not UC090 REFUND/CREDIT_BALANCE, a payment authorization or a writer
 * of funds. Caller holds the established WEB/FLOW/SIF locks and transactions.
 * All dependencies are private, authenticated sources; no browser callbacks.
 */
final class CourseDestinationConsent
{
    private const RESOURCE='COURSE_TRANSFER_CONSENT';
    private const ACTION='COURSE_TRANSFER_CONSENT_CAPTURE';
    public const PURPOSE='TRANSITIONAL_SAME_OWNER_TRANSFER_V1';

    public function __construct(private \Closure $destinationAuthority,private \Closure $consentAuthority) {}

    /** Exact scope of the existing #2182 snapshot, not a new lot calculation. */
    public static function scope(string $lot,array $root,array $source,array $target,
        string $owner,array $receipt,?array $anchors):array
    {
        if (TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$receipt)!==$owner
            ||!CourseReceiptOwnershipJournal::sha($owner)
            ||!CourseReceiptOwnershipJournal::sha($anchors['certificate_fingerprint']??null)
            ||!CourseReceiptOwnershipJournal::sha($anchors['coverage_fingerprint']??null))
            throw new \DomainException('REVIEW: missing canonical receipt anchors');
        $rows=[];
        foreach ([$source,$target] as $row) {
            foreach (['enrollment_id','idpag'] as $k) {
                if (!is_int($row[$k]??null)||$row[$k]<=0||$row[$k]>2147483647)
                    throw new \DomainException('REVIEW: invalid consent enrollment');
            }
            if (!in_array($row['state']??null,['0','1','M','X','C'],true)
                ||!is_int($row['payment_cents']??null)||$row['payment_cents']<0
                ||$row['payment_cents']>999999999999
                ||!array_key_exists('price_cents',$row)
                ||($row['price_cents']!==null&&(!is_int($row['price_cents'])
                    ||$row['price_cents']<0||$row['price_cents']>999999999999)))
                throw new \DomainException('REVIEW: invalid consent enrollment state');
            $rows[]=['enrollment_id'=>$row['enrollment_id'],'idpag'=>$row['idpag'],'state'=>$row['state'],
                'payment_cents'=>$row['payment_cents'],'price_cents'=>$row['price_cents']];
        }
        if ($source['enrollment_id']===$target['enrollment_id']||$source['idpag']===$target['idpag'])
            throw new \DomainException('REVIEW: consent requires distinct enrollments');
        $current=$root['current_invoice_uuid']??null;
        if ($current!==null&&!CourseReceiptOwnershipJournal::uuid($current))
            throw new \DomainException('REVIEW: invalid current invoice scope');
        return ['purpose'=>self::PURPOSE,'lot_uuid'=>$lot,'root_movement_uuid'=>$root['root_movement_uuid'],
            'uuid_payment'=>$root['uuid_payment'],'uuid_factura'=>$root['uuid_factura'],'line_id'=>$root['line_id'],
            'root_enrollment_id'=>$root['root_enrollment_id'],'current_invoice_uuid'=>$current,
            'remaining_cents'=>$root['remaining_cents'],'owner_key'=>$owner,
            'receipt_evidence_hash'=>hash('sha256',$receipt['evidence_ref']),
            'certificate_fingerprint'=>$anchors['certificate_fingerprint'],
            'coverage_fingerprint'=>$anchors['coverage_fingerprint'],
            'source'=>$rows[0],'target'=>$rows[1]];
    }

    /** Capture only from a locked, server-derived snapshot and a live, explicit
     * authenticated owner response. The endpoint/application is not enabled.
     * The owner identity object must have been resolved before the transactions
     * using UC102/126 (its canonical resolver disallows nested transactions).
     * This method never commits; the owning SIF transaction must roll back on error.
     */
    public function capture(PDO $sif,PDO $web,string $request,string $lot,array $root,
        array $source,array $target,string $owner,array $receipt,?array $anchors):array
    {
        self::locked($sif,$web);
        if (getenv('SIF_COURSE_TRANSFER_CONSENT_DEV')!=='1'||!CourseReceiptOwnershipJournal::uuid($request))
            throw new \LogicException('Transfer consent capture disabled or invalid request');
        $scope=self::scope($lot,$root,$source,$target,$owner,$receipt,$anchors);
        $key=self::digest($scope);
        $old=$this->load($sif,$scope);
        $proof=$this->currentProof($sif,$web,$scope,$request);
        if ($old!==null) {
            if ($old['request']!==$request||$old['proof']!==$proof)
                throw new \DomainException('REVIEW: consent already recorded or changed');
            return ['consent_ref'=>$old['event'],'idempotency_reused'=>true,'financial_effect_authorized'=>false];
        }
        // Scope mutex belongs to the caller. Certificate/consent journal rows
        // are locked before checking or writing, with no external network IO.
        $event=(new SifAuditEventRepository())->append($sif,[
            'request_id'=>$request,'correlation_id'=>$key,'action'=>self::ACTION,'result'=>'SUCCESS',
            'resource_type'=>self::RESOURCE,'resource_id'=>(string)$source['enrollment_id'],
            'source_environment'=>'DEV','source_channel'=>'INTRANET','actor_type'=>'USER',
            'actor_id'=>$proof['actor_id'],'after_hash'=>self::digest($proof),
            'changeset'=>$proof,'occurred_at'=>CourseReceiptOwnershipJournal::clock($sif),
        ]);
        $stored=$this->load($sif,$scope);
        if ($stored===null||$stored['event']!==$event||$stored['request']!==$request||$stored['proof']!==$proof)
            throw new \DomainException('REVIEW: persisted consent differs; rollback required');
        self::locked($sif,$web);
        return ['consent_ref'=>$event,'idempotency_reused'=>false,'financial_effect_authorized'=>false];
    }

    /** Existing destination_consent composition, canonical receipt path only. */
    public function provider():\Closure
    {
        return function(PDO $sif,PDO $web,string $lot,array $root,array $source,array $target,
            string $owner,array $receipt=[],?array $anchors=null):array {
            self::locked($sif,$web);
            if (getenv('SIF_COURSE_TRANSFER_CONSENT_DEV')!=='1') return [];
            try {
                $scope=self::scope($lot,$root,$source,$target,$owner,$receipt,$anchors);
                $old=$this->load($sif,$scope);
                if ($old===null||$old['proof']!==$this->currentProof($sif,$web,$scope,$old['request'])) return [];
                $proof=array_intersect_key($receipt,array_flip(['lot_uuid','root_movement_uuid','uuid_payment',
                    'uuid_factura','line_id','root_enrollment_id','current_enrollment_id','current_idpag',
                    'remaining_cents','owner_key']));
                $proof+=['destination_enrollment_id'=>$target['enrollment_id'],'destination_idpag'=>$target['idpag'],
                    'destination_owner_key'=>$owner,'consent_verified'=>true,'consent_ref'=>$old['event'],
                    'consent_lot_uuid'=>$lot,'consent_cents'=>$root['remaining_cents']];
                self::locked($sif,$web);
                return TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,$target,$receipt+$proof)===$owner
                    ?$proof:[];
            } catch (\DomainException $e) {
                self::locked($sif,$web);return [];
            } catch (\Prisma\Sif\Exception\SifException $e) {
                self::locked($sif,$web);
                if (in_array($e->getCode(),[403,409,422],true)) return [];
                throw $e;
            }
        };
    }

    private function currentProof(PDO $sif,PDO $web,array $scope,string $request):array
    {
        $key=self::digest($scope);
        $destination=($this->destinationAuthority)($sif,$web,$scope);
        self::locked($sif,$web);
        if (!is_array($destination)||($destination['verified']??null)!==true
            ||($destination['scope_hash']??null)!==$key
            ||($destination['owner_key']??null)!==$scope['owner_key']
            ||!CourseReceiptOwnershipJournal::sha($destination['proof_hash']??null))
            throw new \DomainException('REVIEW: destination owner independently unverified');
        $consent=($this->consentAuthority)($sif,$web,$scope,$request);
        self::locked($sif,$web);
        $identity=$consent['identity']??null;
        if (!is_array($consent)||($consent['verified']??null)!==true
            ||($consent['purpose']??null)!==self::PURPOSE||($consent['request_id']??null)!==$request
            ||($consent['scope_hash']??null)!==$key||($consent['accepted']??null)!==true
            ||!CourseReceiptOwnershipJournal::sha($consent['proof_hash']??null)
            ||$consent['proof_hash']===$destination['proof_hash']
            ||!CourseReceiptOwnershipJournal::date($consent['valid_until']??null)
            ||!$identity instanceof LateDiscountPayerIdentity)
            throw new \DomainException('REVIEW: explicit authenticated consent unavailable');
        // Reuse the canonical mapping and current identity/representation lock.
        // Match the certified OWNER key, never the receipt's payer key.
        $identity->lockCurrent($sif);
        $identity->assertControlsPayerKey('verified-receipt-'.$scope['owner_key']);
        if ($consent['valid_until']<=CourseReceiptOwnershipJournal::clock($sif))
            throw new \DomainException('REVIEW: consent expired');
        self::locked($sif,$web);
        return ['version'=>1,'scope_hash'=>$key,'destination_proof_hash'=>$destination['proof_hash'],
            'consent_proof_hash'=>$consent['proof_hash'],'identity_hash'=>$identity->fingerprint(),
            'actor_id'=>$identity->actorId(),'valid_until'=>$consent['valid_until']];
    }

    /** Reload the exact audit envelope; no missing/ambiguous record is consent. */
    private function load(PDO $sif,array $scope):?array
    {
        $key=self::digest($scope);
        $q=$sif->prepare('SELECT UUID_EVENT,REQUEST_ID,CORRELATION_ID,CAUSATION_ID,ACTION,RESULT,
            RESOURCE_TYPE,RESOURCE_ID,SOURCE_ENVIRONMENT,ACTOR_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? ORDER BY ID LIMIT 2 FOR UPDATE');
        if (!$q instanceof \PDOStatement||!$q->execute([self::RESOURCE,$key]))
            throw new \RuntimeException('Transfer consent lookup unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]) return null;
        if (count($rows)!==1) throw new \DomainException('REVIEW: ambiguous consent history');
        return self::decode($scope,$rows[0]);
    }

    public static function decode(array $scope,array $row):array
    {
        $key=self::digest($scope);
        if (!CourseReceiptOwnershipJournal::uuid($row['UUID_EVENT']??null)
            ||!CourseReceiptOwnershipJournal::uuid($row['REQUEST_ID']??null)
            ||($row['CORRELATION_ID']??null)!==$key||($row['CAUSATION_ID']??null)!==null
            ||($row['RESOURCE_TYPE']??null)!==self::RESOURCE
            ||($row['RESOURCE_ID']??null)!==(string)$scope['source']['enrollment_id']
            ||($row['SOURCE_ENVIRONMENT']??null)!=='DEV'||($row['ACTION']??null)!==self::ACTION
            ||($row['RESULT']??null)!=='SUCCESS'||($row['BEFORE_HASH']??null)!==null
            ||!is_string($row['CHANGESET_JSON']??null)||strlen($row['CHANGESET_JSON'])>4096)
            throw new \DomainException('REVIEW: invalid consent audit envelope');
        try {$p=json_decode($row['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);}
        catch (\JsonException $e) {throw new \DomainException('REVIEW: invalid consent payload',0,$e);}
        if (!is_array($p)||count($p)!==7||($p['version']??null)!==1||($p['scope_hash']??null)!==$key
            ||!CourseReceiptOwnershipJournal::sha($p['destination_proof_hash']??null)
            ||!CourseReceiptOwnershipJournal::sha($p['consent_proof_hash']??null)
            ||$p['destination_proof_hash']===$p['consent_proof_hash']
            ||!CourseReceiptOwnershipJournal::sha($p['identity_hash']??null)
            ||!CourseReceiptOwnershipJournal::actor($p['actor_id']??null)||$p['actor_id']!==($row['ACTOR_ID']??null)
            ||!CourseReceiptOwnershipJournal::date($p['valid_until']??null))
            throw new \DomainException('REVIEW: invalid consent payload');
        // Canonical key order survives MySQL JSON serialization.
        $ordered=[];
        foreach (['version','scope_hash','destination_proof_hash','consent_proof_hash','identity_hash','actor_id','valid_until'] as $k)
            $ordered[$k]=$p[$k];
        if (($row['AFTER_HASH']??null)!==self::digest($ordered))
            throw new \DomainException('REVIEW: consent audit digest changed');
        return ['event'=>$row['UUID_EVENT'],'request'=>$row['REQUEST_ID'],'proof'=>$ordered];
    }

    public static function digest(array $value):string
    {return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));}

    private static function locked(PDO $sif,PDO $web):void
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web)
            throw new \LogicException('Consent requires separate DEV connections');
        CourseReceiptOwnershipJournal::transaction($sif);
        CourseReceiptOwnershipJournal::transaction($web);
    }
}
