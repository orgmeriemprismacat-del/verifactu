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

    /** Single public capture entry: source and target are selected by ID,
     * but the lot, remaining amount and receipt anchors come only from the
     * existing #2182 snapshot and canonical receipt reader. Caller owns the
     * established advisory locks and both transactions; do not acquire WEB
     * row locks out of order. Acquire/recheck both FLOW scopes here.
     */
    public function captureFromSnapshot(PDO $sif,PDO $web,string $request,int $sourceId,int $targetId,
        string $lot,\Closure $protection,\Closure $approvalCurrent):array
    {
        self::locked($sif,$web);
        if (getenv('SIF_COURSE_TRANSFER_CONSENT_DEV')!=='1'
            ||!CourseReceiptOwnershipJournal::uuid($request)
            ||!CourseReceiptOwnershipJournal::uuid($lot)||$sourceId===$targetId
            ||min($sourceId,$targetId)<=0||max($sourceId,$targetId)>2147483647)
            throw new \LogicException('Transfer consent capture disabled or invalid request');
        $ids=[$sourceId,$targetId];sort($ids,SORT_NUMERIC);$rows=[];
        // Same ordered FLOW/documentary fence as the shared transfer writer.
        // Do not wait on a new SIF scope after taking its WEB row lock.
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
        self::locked($sif,$web);
        foreach ($ids as $id) $rows[$id]=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        $source=$rows[$sourceId];$target=$rows[$targetId];
        $receiptReader=CourseTermsFundEvidence::verifiedReceiptReader($approvalCurrent,true);
        $selected=null;
        // Reuse the same commercial evidence and snapshot. Capture the
        // selected lot's private anchors in-memory only, never in the ledger.
        $evidence=new TransitionalEnrollmentCommercialEvidence($web,
            static function(PDO $db,PDO $legacy,array $from) use ($protection):array {
                self::locked($db,$legacy);
                try {
                    $proof=$protection($db,$legacy,$from);
                } finally {
                    self::locked($db,$legacy);
                }
                return is_array($proof)?$proof:[];
            },
            static function(PDO $db,PDO $legacy,string $id,array $root,array $from,?array $to)
                use ($receiptReader,$lot,&$selected):array {
                if ($to!==null) throw new \LogicException('Unexpected transfer in consent capture');
                self::locked($db,$legacy);
                try {
                    $proof=$receiptReader($db,$legacy,$id,$root,$from);
                } finally {
                    self::locked($db,$legacy);
                }
                if ($id===$lot) $selected=['root'=>$root,'source'=>$from,'proof'=>$proof];
                unset($proof['_private_receipt']);
                return $proof;
            });
        try {
            $view=(new TransitionalEnrollmentFundSnapshot())->read($sif,$sourceId,$evidence);
        } finally {
            self::locked($sif,$web);
        }
        if (!is_array($selected)||$selected['source']!==$source
            ||($view['receipts_verified']??null)!==true
            ||($view['ledger_cents']??null)!==$source['payment_cents']
            ||($view['web_cents']??null)!==$source['payment_cents']
            ||($view['receipt_attributions_by_lot'][$lot]??null)!==$selected['root']
            ||($view['eligible_lots'][$lot]??null)!==($selected['root']['remaining_cents']??null)
            ||!is_array($selected['proof']['_private_receipt']??null))
            throw new \DomainException('REVIEW: no reconciled current receipt lot for consent');
        $receipt=$selected['proof'];$anchors=$receipt['_private_receipt'];
        unset($receipt['_private_receipt']);
        $owner=$receipt['owner_key']??null;
        if (!is_string($owner)) throw new \DomainException('REVIEW: receipt owner unavailable');
        return $this->capture($sif,$web,$request,$lot,$selected['root'],$source,$target,$owner,$receipt,$anchors);
    }

    /** Trusted FAC044 producer entry for direct receipts of a selected
     * commercial member. Discovery is made before either transaction; the
     * caller already owns the existing advisory fence for every member.
     * Reuse the same consent journal and authenticated authority as CURS.
     * No additional consent purpose, assertion or flag is introduced. */
    public function captureWalletFromSnapshot(PDO $sif,PDO $web,string $request,int $sourceId,int $targetId,
        string $dni,string $lot,array $discovered,array $providers):array
    {
        self::locked($sif,$web);
        if (getenv('SIF_COURSE_TRANSFER_CONSENT_DEV')!=='1'
            ||!CourseReceiptOwnershipJournal::uuid($request)||!CourseReceiptOwnershipJournal::uuid($lot)
            ||$sourceId===$targetId||min($sourceId,$targetId)<=0||max($sourceId,$targetId)>2147483647
            ||count($discovered)!==2||!array_key_exists($sourceId,$discovered)||!array_key_exists($targetId,$discovered)
            ||!($providers['protection']??null) instanceof \Closure
            ||!($providers['ownership_receipt_approval']??null) instanceof \Closure)
            throw new \LogicException('Wallet consent capture scope unavailable');
        $ids=[$sourceId,$targetId];sort($ids,SORT_NUMERIC);ksort($discovered,SORT_NUMERIC);
        $families=StudentWalletFamilyEvidence::transferFamilies($discovered);
        $lockIds=StudentWalletFamilyEvidence::transferLockIds($discovered);
        $history=StudentWalletFamilyEvidence::historyIds($sif,$lockIds);
        StudentWalletFamilyEvidence::lockHistory($sif,$web,$lockIds,$history);
        foreach ($ids as $id)
            if (StudentWalletFamilyEvidence::discover($web,$id,$dni)!==$discovered[$id])
                throw new \DomainException('REVIEW: consent family changed');
        $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,$ids,$families);
        RefundRegistrationSharedFamily::assertLocks($sif,$web,$baseline);
        $source=StudentWalletFamilyEvidence::lockedMember($web,$sourceId,$baseline[$sourceId]);
        $target=StudentWalletFamilyEvidence::lockedMember($web,$targetId,$baseline[$targetId]);
        if (($families[$sourceId]['owner']??null)==='USOC') StudentWalletFamilyEvidence::assertUsocObligation($sif,$source);
        if (($families[$targetId]['owner']??null)==='USOC') StudentWalletFamilyEvidence::assertUsocObligation($sif,$target);
        $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);$selected=null;
        $view=(new TransitionalEnrollmentFundSnapshot())->read($sif,$sourceId,
            static function(PDO $db,int $id,array $roots,?int $destination)use($web,$source,$baseline,$lot,$providers,&$selected):array {
                if ($id!==$source['enrollment_id']||$destination!==null)
                    throw new \DomainException('REVIEW: consent scope differs');
                $protection=($providers['protection'])($db,$web,$source);
                $protected=TransitionalEnrollmentCommercialEvidence::protectedAmount($source,is_array($protection)?$protection:[]);
                $verified=[];
                foreach ($roots as $key=>$root) {
                    if ($key!==$lot) {$verified[$key]=false;continue;}
                    $receipt=StudentWalletFamilyEvidence::transferReceipt($db,$web,$baseline[$id],$key,$root,$source,$providers);
                    $owner=TransitionalEnrollmentCommercialEvidence::verifiedOwner($key,$root,$source,null,$receipt);
                    if ($owner!==null) $selected=['root'=>$root,'receipt'=>$receipt,'owner'=>$owner];
                    $verified[$key]=$owner!==null;
                }
                return ['web_cents'=>$source['payment_cents'],'protected_cents'=>$protected,'verified_lots'=>$verified];
            });
        if ($selected===null||$view['receipts_verified']!==true||$view['ledger_cents']!==$source['payment_cents']
            ||$view['web_cents']!==$source['payment_cents']||$view['protected_cents']===null
            ||($view['receipt_attributions_by_lot'][$lot]??null)!==$selected['root']
            ||($view['eligible_lots'][$lot]??null)!==$selected['root']['remaining_cents'])
            throw new \DomainException('REVIEW: family consent lot not reconciled');
        $proof=$selected['receipt'];$anchors=$proof['_private_receipt']??null;unset($proof['_private_receipt']);
        $result=$this->capture($sif,$web,$request,$lot,$selected['root'],$source,$target,$selected['owner'],$proof,$anchors);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
        RefundRegistrationSharedFamily::assertLocks($sif,$web,$baseline);
        foreach ($ids as $id)
            if (StudentWalletFamilyEvidence::discover($web,$id,$dni)!==$discovered[$id])
                throw new \DomainException('REVIEW: consent family changed during capture');
        return $result;
    }

    /** Capture only from a locked, server-derived snapshot and a live, explicit
     * authenticated owner response. The endpoint/application is not enabled.
     * The owner identity object must have been resolved before the transactions
     * using UC102/126 (its canonical resolver disallows nested transactions).
     * This method never commits; the owning SIF transaction must roll back on error.
     */
    private function capture(PDO $sif,PDO $web,string $request,string $lot,array $root,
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

    /**
     * Historical ACK lookup for the original authenticated owner. The caller
     * retains the original server-derived scope and request; do not reconstruct
     * them from today's balance or accept them as authority to move money.
     * No live consent/destination callback and no new capture or DB write.
     */
    public function reconcileLocked(PDO $sif,array $originalScope,string $request,
        LateDiscountPayerIdentity $identity):array
    {
        if (getenv('SIF_ENV')!=='development'||!CourseReceiptOwnershipJournal::uuid($request)
            ||($originalScope['purpose']??null)!==self::PURPOSE
            ||!CourseReceiptOwnershipJournal::sha($originalScope['owner_key']??null)
            ||!is_int($originalScope['source']['enrollment_id']??null)
            ||$originalScope['source']['enrollment_id']<=0)
            throw new \DomainException('Invalid consent reconciliation scope');
        CourseReceiptOwnershipJournal::transaction($sif);
        $guard=new ManualFirstFractionRuntimeDatabaseGuard();
        $guard->assertStillSafeTarget($sif,'development');
        // Capture/provider take the consent journal lock before the current
        // principal lock. Recovery must use the same order. Check the preflight
        // identity mapping first; revalidate its current binding before reply.
        $identity->assertControlsPayerKey('verified-receipt-'.$originalScope['owner_key']);
        $old=$this->load($sif,$originalScope);
        $identity->lockCurrent($sif);
        $identity->assertControlsPayerKey('verified-receipt-'.$originalScope['owner_key']);
        if ($old===null||$old['request']!==$request
            ||$old['proof']['actor_id']!==$identity->actorId()
            ||$old['proof']['identity_hash']!==$identity->fingerprint())
            throw new \DomainException('REVIEW: no matching consent acknowledgement');
        $now=CourseReceiptOwnershipJournal::clock($sif);
        CourseReceiptOwnershipJournal::transaction($sif);
        $guard->assertStillSafeTarget($sif,'development');
        return ['status'=>'RECORDED','consent_ref'=>$old['event'],
            'expiry_state'=>$now<$old['proof']['valid_until']?'UNEXPIRED':'EXPIRED',
            'current_consent_verified'=>false,'financial_effect_authorized'=>false];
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
        self::locked($sif,$web);
        try {
            $destination=($this->destinationAuthority)($sif,$web,$scope);
        } finally {
            self::locked($sif,$web);
        }
        if (!is_array($destination)||($destination['verified']??null)!==true
            ||($destination['scope_hash']??null)!==$key
            ||($destination['owner_key']??null)!==$scope['owner_key']
            ||!CourseReceiptOwnershipJournal::sha($destination['proof_hash']??null))
            throw new \DomainException('REVIEW: destination owner independently unverified');
        try {
            $consent=($this->consentAuthority)($sif,$web,$scope,$request);
        } finally {
            self::locked($sif,$web);
        }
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
        return ['version'=>2,'request_id'=>$request,'scope_hash'=>$key,'destination_proof_hash'=>$destination['proof_hash'],
            'consent_proof_hash'=>$consent['proof_hash'],'identity_hash'=>$identity->fingerprint(),
            'actor_id'=>$identity->actorId(),'valid_until'=>$consent['valid_until'],
            // Preserve canonical bytes inside JSON; MySQL may reorder nested objects.
            'scope_json'=>json_encode($scope,JSON_THROW_ON_ERROR)];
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
        // V1 remains readable for historical ACK with the original scope;
        // it cannot establish a durable ancestry without that scope.
        $version=is_array($p)?($p['version']??null):null;
        if (!is_array($p)||!in_array($version,[1,2],true)||count($p)!==($version===2?9:8)
            ||($version===2&&($p['scope_json']??null)!==json_encode($scope,JSON_THROW_ON_ERROR))
            ||($p['request_id']??null)!==$row['REQUEST_ID']||($p['scope_hash']??null)!==$key
            ||!CourseReceiptOwnershipJournal::sha($p['destination_proof_hash']??null)
            ||!CourseReceiptOwnershipJournal::sha($p['consent_proof_hash']??null)
            ||$p['destination_proof_hash']===$p['consent_proof_hash']
            ||!CourseReceiptOwnershipJournal::sha($p['identity_hash']??null)
            ||!CourseReceiptOwnershipJournal::actor($p['actor_id']??null)||$p['actor_id']!==($row['ACTOR_ID']??null)
            ||!CourseReceiptOwnershipJournal::date($p['valid_until']??null))
            throw new \DomainException('REVIEW: invalid consent payload');
        // Canonical key order survives MySQL JSON serialization.
        $ordered=[];
        foreach (['version','request_id','scope_hash','destination_proof_hash','consent_proof_hash','identity_hash','actor_id','valid_until'] as $k)
            $ordered[$k]=$p[$k];
        if ($version===2) $ordered['scope_json']=$p['scope_json'];
        if (($row['AFTER_HASH']??null)!==self::digest($ordered))
            throw new \DomainException('REVIEW: consent audit digest changed');
        return ['event'=>$row['UUID_EVENT'],'request'=>$row['REQUEST_ID'],'proof'=>$ordered];
    }

    /**
     * Private historical lookup by the consent UUID persisted by the future
     * transfer caller. Returns capture evidence ONLY, never a proof of
     * consumption, current consent, or continued ownership. Caller owns FLOW,
     * authorization and the SIF transaction. Not an HTTP or browser method.
     */
    public function historicalCaptureLocked(PDO $sif,string $event):array
    {
        if (getenv('SIF_ENV')!=='development'||!CourseReceiptOwnershipJournal::uuid($event))
            throw new \DomainException('Invalid historical consent reference');
        CourseReceiptOwnershipJournal::transaction($sif);
        $guard=new ManualFirstFractionRuntimeDatabaseGuard();
        $guard->assertStillSafeTarget($sif,'development');
        $q=$sif->prepare('SELECT UUID_EVENT,REQUEST_ID,CORRELATION_ID,CAUSATION_ID,ACTION,RESULT,
            RESOURCE_TYPE,RESOURCE_ID,SOURCE_ENVIRONMENT,ACTOR_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND UUID_EVENT=? LIMIT 2 FOR UPDATE');
        if (!$q instanceof \PDOStatement||!$q->execute([self::RESOURCE,$event]))
            throw new \RuntimeException('Historical consent lookup unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1||($rows[0]['UUID_EVENT']??null)!==$event
            ||!is_string($rows[0]['CHANGESET_JSON']??null)||strlen($rows[0]['CHANGESET_JSON'])>4096)
            throw new \DomainException('REVIEW: missing or ambiguous historical consent');
        try {
            $p=json_decode($rows[0]['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
            if (!is_array($p)||($p['version']??null)!==2||!is_string($p['scope_json']??null))
                throw new \DomainException('REVIEW: original consent scope not durable');
            $scope=json_decode($p['scope_json'],true,16,JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {throw new \DomainException('REVIEW: malformed historical consent scope',0,$e);}
        if (!is_array($scope)||($scope['purpose']??null)!==self::PURPOSE
            ||!CourseReceiptOwnershipJournal::uuid($scope['lot_uuid']??null)
            ||!CourseReceiptOwnershipJournal::sha($scope['owner_key']??null)
            ||!is_int($scope['source']['enrollment_id']??null)||!is_int($scope['target']['enrollment_id']??null))
            throw new \DomainException('REVIEW: malformed historical consent scope');
        $record=self::decode($scope,$rows[0]);
        // Also detect a second event for the same scope, even when the UUID is unique.
        if ($this->load($sif,$scope)!==$record)
            throw new \DomainException('REVIEW: ambiguous historical consent scope');
        CourseReceiptOwnershipJournal::transaction($sif);
        $guard->assertStillSafeTarget($sif,'development');
        return ['status'=>'CAPTURE_RECORDED','consent_ref'=>$event,'request_id'=>$record['request'],
            'scope'=>$scope,'audit_hash'=>$rows[0]['AFTER_HASH'],
            'valid_until'=>$record['proof']['valid_until'],'consumption_verified'=>false,
            'current_consent_verified'=>false,'financial_effect_authorized'=>false];
    }

    public static function digest(array $value):string
    {return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));}

    private static function locked(PDO $sif,PDO $web):void
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
    }
}
