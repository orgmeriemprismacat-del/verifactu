<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Private DEV candidate, not an endpoint. Only an authenticated reconciliation
 * owner may compose this service with the live grant and independent evidence
 * readers. No source defaults, no browser owner fields, no financial effects.
 * The service owns the SIF transaction and never overwrites a certificate.
 */
final class CourseReceiptOwnershipProducer
{
    public function __construct(private \Closure $authorize,private \Closure $verifiedProof) {}

    /** @param string $proofReference Opaque pointer to independent evidence,
     * not the payer profile, a fiscal recipient, OTP or a browser assertion.
     */
    public function issue(PDO $db,string $request,string $actor,int $enrollment,
        string $payment,string $proofReference):array
    {
        self::identity($request,$actor,$enrollment);
        if (!CourseReceiptOwnershipJournal::uuid($payment)||!self::reference($proofReference))
            throw new \DomainException('Invalid certificate source');
        return $this->run($db,function()use($db,$request,$actor,$enrollment,$payment,$proofReference):array {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$enrollment);
            $scope=self::receiptScopeLocked($db,$enrollment,$payment);
            $order=$scope['receipt_reference'];
            $context=['action'=>'ISSUE','request_id'=>$request,'scope'=>$scope,'proof_reference'=>$proofReference];
            $this->grant($db,$actor,'ISSUE',$context);
            $proof=$this->readProof($db,$actor,$context);
            $now=CourseReceiptOwnershipJournal::clock($db);
            $fields=self::approvedFields($proof,$scope,$proofReference,$now);
            $ref=CourseReceiptOwnershipJournal::reference($order,$enrollment);
            $existing=self::lockedRow($db,$order,$enrollment);
            $certificate=['DS_ORDER'=>$order,'UUID_OPERATION'=>$scope['uuid_operation'],'IDPAG'=>$scope['idpag'],
                'ID_INSC'=>$enrollment]+$fields+['EVIDENCE_REF'=>$ref,'VERIFIED_BY'=>$actor,
                'VERIFIED_AT'=>$existing['VERIFIED_AT']??$now];
            $fp=CourseReceiptOwnershipJournal::fingerprint($certificate);
            $record=['version'=>2,'certificate_fingerprint'=>$fp,'uuid_payment'=>$payment,
                'coverage_fingerprint'=>$scope['coverage_fingerprint'],
                'proof_reference_hash'=>hash('sha256',$proofReference),'proof_hash'=>$proof['proof_hash'],
                'valid_until'=>$proof['valid_until']];
            if ($existing!==null) {
                if (!hash_equals(CourseReceiptOwnershipJournal::fingerprint($existing),$fp))
                    throw new \DomainException('REVIEW: original certificate immutable; correction not allowed');
                $history=CourseReceiptOwnershipJournal::load($db,$existing);
                if ($history['active']!==true||$history['issue_request']!==$request||$history['proof']!==$record)
                    throw new \DomainException('REVIEW: certificate replay changed or no longer active');
                return self::result('ISSUED',$ref,$fp,$history['issue_event'],true);
            }
            $q=$db->prepare('INSERT INTO shared_receipt_verified_owner
                (DS_ORDER,UUID_OPERATION,IDPAG,ID_INSC,PAYER_TYPE,PAYER_REF,OWNER_TYPE,OWNER_REF,
                OWNERSHIP_BASIS,EVIDENCE_SOURCE,EVIDENCE_REF,VERIFIED_BY,VERIFIED_AT)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            if (!$q instanceof \PDOStatement||!$q->execute(array_values($certificate))||$q->rowCount()!==1)
                throw new \RuntimeException('Certificate insert unavailable');
            $event=CourseReceiptOwnershipJournal::append($db,$certificate,$request,$actor,$record);
            $stored=self::lockedRow($db,$order,$enrollment);
            if ($stored===null||CourseReceiptOwnershipJournal::fingerprint($stored)!==$fp)
                throw new \DomainException('REVIEW: persisted certificate differs');
            $history=CourseReceiptOwnershipJournal::load($db,$stored);
            if ($history['issue_event']!==$event||$history['issue_request']!==$request
                ||$history['active']!==true||$history['proof']!==$record)
                throw new \DomainException('REVIEW: persisted issuance differs');
            return self::result('ISSUED',$ref,$fp,$event,false);
        });
    }

    /** Exact unsigned source draft. Caller owns FLOW and strict DEV transaction. */
    public static function receiptScopeLocked(PDO $db,int $enrollment,string $payment,?\Closure $diagnostics=null):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $reader=new LateDiscountVerifiedReceiptPayerReader();
        $receipt=$diagnostics===null?$reader->receiptScope($db,$payment,$enrollment)
            :$reader->receiptScope($db,$payment,$enrollment,true,$diagnostics);
        $route=$receipt['route'];$global=$receipt['global'];
        return ['uuid_payment'=>$payment,'receipt_reference'=>$route['receipt_reference'],
            'uuid_operation'=>$route['uuid_operation'],'idpag'=>$route['idpag'],'enrollment_id'=>$enrollment,
            'confirmed_charge_cents'=>$global['confirmed_charge_cents'],
            'coverage_fingerprint'=>$global['snapshot_fingerprint']];
    }

    /** Revocation must remain possible after expiry or reversal of the CHARGE.
     * It never revokes the underlying receipt, invoice or payment itself.
     */
    public function revoke(PDO $db,string $request,string $actor,int $enrollment,
        string $order,string $expectedFingerprint,string $revocationProofReference):array
    {
        self::identity($request,$actor,$enrollment);
        if (!CourseReceiptOwnershipJournal::sha($expectedFingerprint)||!self::reference($revocationProofReference))
            throw new \DomainException('Invalid revocation scope');
        $ref=CourseReceiptOwnershipJournal::reference($order,$enrollment);
        return $this->run($db,function()use($db,$request,$actor,$enrollment,$order,$expectedFingerprint,$revocationProofReference,$ref):array {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$enrollment);
            $row=self::lockedRow($db,$order,$enrollment);
            if ($row===null||$row['EVIDENCE_REF']!==$ref
                ||!hash_equals($expectedFingerprint,CourseReceiptOwnershipJournal::fingerprint($row)))
                throw new \DomainException('REVIEW: exact managed certificate unavailable');
            $history=CourseReceiptOwnershipJournal::load($db,$row);
            if (str_starts_with($revocationProofReference,'fac044-owner-source-v1:')
                &&!hash_equals($history['proof']['proof_reference_hash'],hash('sha256',$revocationProofReference)))
                throw new \DomainException('REVIEW: revocation source is not the original certificate source');
            $context=['action'=>'REVOKE','request_id'=>$request,'enrollment_id'=>$enrollment,'receipt_reference'=>$order,
                'certificate_fingerprint'=>$expectedFingerprint,'issue_event'=>$history['issue_event'],
                'proof_reference'=>$revocationProofReference];
            $this->grant($db,$actor,'REVOKE',$context);
            $proof=$this->readProof($db,$actor,$context);
            if (!is_array($proof)||($proof['verified']??null)!==true
                ||($proof['context']??null)!==$context
                ||!CourseReceiptOwnershipJournal::sha($proof['proof_hash']??null))
                throw new \DomainException('REVIEW: independent revocation evidence missing');
            $proofHash=$proof['proof_hash'];$referenceHash=hash('sha256',$revocationProofReference);
            if ($history['revoked']!==null) {
                $old=$history['revoked'];
                if ($old['request']!==$request||$old['actor']!==$actor||$old['proof_hash']!==$proofHash
                    ||$old['reference_hash']!==$referenceHash)
                    throw new \DomainException('REVIEW: certificate already revoked by another request');
                return self::result('REVOKED',$ref,$expectedFingerprint,$old['event'],true);
            }
            if ($history['issue_request']===$request) throw new \DomainException('Revocation needs its own request identity');
            $event=CourseReceiptOwnershipJournal::append($db,$row,$request,$actor,[
                'version'=>2,'certificate_fingerprint'=>$expectedFingerprint,
                'revocation_proof_hash'=>$proofHash,'revocation_reference_hash'=>$referenceHash,
            ],$history['issue_event'],$history['issue_hash']);
            $after=CourseReceiptOwnershipJournal::load($db,$row);
            if ($after['active']!==false||$after['revoked']!==[
                'event'=>$event,'request'=>$request,'actor'=>$actor,'proof_hash'=>$proofHash,'reference_hash'=>$referenceHash])
                throw new \DomainException('REVIEW: persisted revocation differs');
            return self::result('REVOKED',$ref,$expectedFingerprint,$event,false);
        });
    }

    /**
     * Recover a historical ACK, not an authorization to use money. A private
     * authorized caller holds the enrollment FLOW and a strict transaction.
     * The original request and evidence reference must match the recorded
     * action and actor. Never repeat ISSUE/REVOKE to resolve an uncertain ACK.
     * Deliberately does not depend on today's external proof or its expiry.
     */
    public function reconcileLocked(PDO $db,string $request,string $actor,int $enrollment,
        string $order,string $operation,string $proofReference):array
    {
        self::identity($request,$actor,$enrollment);
        if (getenv('SIF_ENV')!=='development'||!in_array($operation,['ISSUE','REVOKE'],true)
            ||!self::reference($proofReference)) throw new \DomainException('Invalid certificate reconciliation scope');
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $ref=CourseReceiptOwnershipJournal::reference($order,$enrollment);
        $context=['action'=>'RECONCILE','request_id'=>$request,'enrollment_id'=>$enrollment,
            'receipt_reference'=>$order,'operation'=>$operation,'proof_reference'=>$proofReference];
        $this->grant($db,$actor,'RECONCILE',$context);
        $row=self::lockedRow($db,$order,$enrollment);
        if ($row===null||$row['EVIDENCE_REF']!==$ref)
            throw new \DomainException('REVIEW: no matching recorded certificate; do not retry automatically');
        $history=CourseReceiptOwnershipJournal::load($db,$row);
        $hash=hash('sha256',$proofReference);
        $revoked=$history['revoked'];
        if ($operation==='ISSUE') {
            if ($history['issue_request']!==$request||$row['VERIFIED_BY']!==$actor
                ||!hash_equals($history['proof']['proof_reference_hash'],$hash))
                throw new \DomainException('REVIEW: issuance reconciliation identity differs');
            $event=$history['issue_event'];
        } else {
            if ($revoked===null||$revoked['request']!==$request||$revoked['actor']!==$actor
                ||!hash_equals($revoked['reference_hash'],$hash))
                throw new \DomainException('REVIEW: revocation reconciliation identity differs');
            $event=$revoked['event'];
        }
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        return ['status'=>'RECORDED','operation'=>$operation,'audit_event'=>$event,
            'certificate_fingerprint'=>CourseReceiptOwnershipJournal::fingerprint($row),
            'lifecycle_state'=>$revoked!==null?'REVOKED':($history['active']?'UNEXPIRED':'EXPIRED'),
            'current_evidence_verified'=>false,'financial_effect_authorized'=>false];
    }

    /** Pure boundary: independent reader must return exact current scope,
     * private proof digest and explicit, typed payer/owner. No alias inference.
     */
    public static function approvedFields(mixed $proof,array $scope,string $reference,string $now):array
    {
        if (!is_array($proof)||($proof['verified']??null)!==true
            ||($proof['scope']??null)!==$scope||($proof['proof_reference']??null)!==$reference
            ||!CourseReceiptOwnershipJournal::sha($proof['proof_hash']??null)
            ||!CourseReceiptOwnershipJournal::date($proof['valid_until']??null)
            ||!CourseReceiptOwnershipJournal::date($now)||$proof['valid_until']<=$now
            ||!in_array($proof['payer_type']??null,['PERSON','ENTITY'],true)
            ||!in_array($proof['owner_type']??null,['PERSON','ENTITY'],true)
            ||!self::reference($proof['payer_ref']??null)||!self::reference($proof['owner_ref']??null)
            ||!in_array($proof['basis']??null,['DIRECT','THIRD_PARTY','ASSIGNMENT'],true)
            ||!in_array($proof['evidence_source']??null,['PROVIDER_VERIFIED','ACCOUNTING_APPROVED'],true))
            throw new \DomainException('REVIEW: independent certificate evidence missing or inconsistent');
        $same=$proof['payer_type']===$proof['owner_type']&&$proof['payer_ref']===$proof['owner_ref'];
        if (($proof['basis']==='DIRECT')!==$same) throw new \DomainException('REVIEW: ownership basis differs');
        return ['PAYER_TYPE'=>$proof['payer_type'],'PAYER_REF'=>$proof['payer_ref'],
            'OWNER_TYPE'=>$proof['owner_type'],'OWNER_REF'=>$proof['owner_ref'],
            'OWNERSHIP_BASIS'=>$proof['basis'],'EVIDENCE_SOURCE'=>$proof['evidence_source']];
    }

    private function grant(PDO $db,string $actor,string $action,array $context):void
    {
        // Only a private authenticated authority may bind an action to this
        // exact receipt/actor/request. Roles from a browser are not accepted.
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        try {
            $allowed=($this->authorize)($db,$actor,$action,$context);
        } finally {
            CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        }
        if ($allowed!==true) throw new \DomainException('Owner certificate grant absent');
    }

    private function readProof(PDO $db,string $actor,array $context):mixed
    {
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        try {
            return ($this->verifiedProof)($db,$actor,$context);
        } finally {
            CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        }
    }

    private static function lockedRow(PDO $db,string $order,int $id):?array
    {
        $q=$db->prepare('SELECT DS_ORDER,UUID_OPERATION,IDPAG,ID_INSC,PAYER_TYPE,PAYER_REF,OWNER_TYPE,
            OWNER_REF,OWNERSHIP_BASIS,EVIDENCE_SOURCE,EVIDENCE_REF,VERIFIED_BY,VERIFIED_AT
            FROM shared_receipt_verified_owner WHERE DS_ORDER=? ORDER BY ID_INSC LIMIT 2 FOR UPDATE');
        if (!$q instanceof \PDOStatement||!$q->execute([$order]))
            throw new \RuntimeException('Certificate lookup unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]) return null;
        if (count($rows)!==1||($rows[0]['DS_ORDER']??null)!==$order
            ||(string)($rows[0]['ID_INSC']??'')!==(string)$id)
            throw new \DomainException('REVIEW: foreign or ambiguous certificate');
        return $rows[0];
    }

    private function run(PDO $db,\Closure $operation):array
    {
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_COURSE_OWNER_CERT_DEV')!=='1'
            ||$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owner certificate producer disabled or invalid transaction');
        $guard=new ManualFirstFractionRuntimeDatabaseGuard();
        $guard->assertSafeTarget($db,'development');
        $began=false;
        $commit=false;
        try {
            if (!$db->beginTransaction()||!$db->inTransaction()) throw new \RuntimeException('Certificate BEGIN uncertain');
            $began=true;
            $guard->assertStillSafeTarget($db,'development');
            $result=$operation();
            CourseReceiptOwnershipJournal::transaction($db);
            $guard->assertStillSafeTarget($db,'development');
            $commit=true;
            if (!$db->commit()||$db->inTransaction()) throw new \RuntimeException('Certificate COMMIT uncertain');
            return $result;
        } catch (\Throwable $e) {
            // A callback may close our transaction before raising an error.
            // An inactive connection is NOT evidence that it rolled back.
            // Do not turn that situation into ordinary REVIEW or a safe retry.
            $active=$db->inTransaction();
            if ($began&&!$commit&&!$active)
                throw new \RuntimeException('Certificate transaction outcome uncertain; discard connection and recover original request',0,$e);
            if ($active) {
                try {if (!$db->rollBack()||$db->inTransaction()) throw new \RuntimeException('Rollback failed');}
                catch (\Throwable) {throw new \RuntimeException('Certificate rollback uncertain; discard connection',0,$e);}
            }
            if ($commit) throw new \RuntimeException('Certificate COMMIT uncertain; recover original request',0,$e);
            throw $e;
        }
    }

    private static function identity(string $request,string $actor,int $id):void
    {
        if (!CourseReceiptOwnershipJournal::uuid($request)||!CourseReceiptOwnershipJournal::actor($actor)
            ||$id<=0||$id>2147483647) throw new \DomainException('Invalid certificate request scope');
    }
    private static function reference(mixed $v):bool
    {return is_string($v)&&preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$v)===1;}
    private static function result(string $status,string $ref,string $fp,string $event,bool $reused):array
    {return ['status'=>$status,'evidence_ref'=>$ref,'certificate_fingerprint'=>$fp,
        'audit_event'=>$event,'idempotency_reused'=>$reused,'financial_effect_authorized'=>false];}
}
