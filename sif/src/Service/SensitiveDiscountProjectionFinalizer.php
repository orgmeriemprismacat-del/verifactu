<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountEconomicEffectGuard.php';

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Last SIF-side step AFTER a verified, committed WEB CAS receipt exists.
 *
 * This class never writes WEB, triggers payment, sends email or emits invoices.
 * It atomically marks UC-116 REVIEW and PRICE_PROJECTION DONE after an
 * independent backend has durably verified the WEB receipt AND proven an
 * all-channels payment fence. The two trust gates are deliberately mandatory.
 *
 * No caller may use a client-supplied `confirmed=true` as a WEB receipt.
 * The receipt closure must read authenticated, durable WEB evidence and prove
 * it matches the current enrollment, revision and money, not a POST value.
 */
final class SensitiveDiscountProjectionFinalizer
{
    /**
     * @param \Closure(string,array,array):bool $authorize actor, locked case, locked operation
     * @param \Closure(\PDO,\PDO,array,array):bool $paymentFence SIF, WEB, case, operation;
     *        return strict true ONLY if ALL payment writers honor the freeze.
     * @param \Closure(\PDO,array,array,array):array<string,mixed> $verifyDurableWebReceipt
     *        WEB database, case, operation, projection payload.
     *        Must verify an independently committed WEB CAS receipt.
     * @param \Closure(\PDO,array,array):array<string,mixed> $resolveFreshProposal
     *        SIF db, case, operation; trusted preflight-derived commercial quote.
     */
    /** @var array<string,true> */
    private array $pendingStatuses = [];

    /** @param list<string> $pendingOperationStatuses Explicitly configured pending commercial states. */
    public function __construct(
        array $pendingOperationStatuses,
        private \Closure $authorize,
        private \Closure $paymentFence,
        private \Closure $verifyDurableWebReceipt,
        private \Closure $resolveFreshProposal
    ) {
        if ($pendingOperationStatuses === []) {
            throw SifException::unavailable('UC020b finalization status policy not configured.');
        }
        foreach ($pendingOperationStatuses as $status) {
            if (!is_string($status) || preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D',$status)!==1) {
                throw SifException::validation('Invalid UC020b finalization status configuration.');
            }
            $this->pendingStatuses[$status]=true;
        }
    }

    /** @return array{uuid_validation:string,status:string,idempotency_reused:bool,web_applied:true,payment_enabled:false} */
    public function finalize(\PDO $sifDb, \PDO $webDb, string $actor, string $requestId): array
    {
        if ($sifDb->inTransaction() || $webDb->inTransaction()) {
            throw SifException::conflict('UC020b finalizer owns its SIF transaction.');
        }
        if (trim($actor)==='' || strlen($actor)>100
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId)!==1) {
            throw SifException::validation('Invalid UC020b finalizer identity.');
        }
        $row=$this->one($sifDb,
            "SELECT UUID_VALIDATION FROM discount_evidence_work WHERE REQUEST_ID=? AND WORK_KIND='PRICE_PROJECTION'",
            [$requestId]);
        $validation=(string)($row['UUID_VALIDATION']??'');
        if(!self::uuid($validation))throw SifException::conflict('UC020b durable projection not found.');
        $owner=$this->one($sifDb,
            'SELECT UUID_OPERATION FROM discount_validation WHERE UUID_VALIDATION=?',[$validation]);
        $operationId=(string)($owner['UUID_OPERATION']??'');
        if(!self::uuid($operationId))throw SifException::conflict('UC020b projection owner cannot be resolved.');

        if ($sifDb->beginTransaction() !== true) {
            throw SifException::unavailable('UC020b cannot begin SIF finalization transaction.');
        }
        try {
            SensitiveDiscountPaymentFence::lockProjection($sifDb,$operationId);
            $op=$this->one($sifDb,
                'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, STATUS, CURRENCY,
                    PRODUCT_CODE, PRODUCT_EDITION, GROSS_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                    UUID_INTENT, UUID_PAYMENT, UUID_FACTURA
                 FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$operationId]);
            $case=$this->one($sifDb,
                'SELECT UUID_VALIDATION, UUID_OPERATION, SUBJECT_PARTY_KEY,
                    DISCOUNT_TYPE, STATUS, VALIDATED_BY, VALIDATED_AT,
                    RULE_VERSION, RULE_SNAPSHOT_JSON, RESULT_DISCOUNT_AMOUNT
                 FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE',[$validation]);
            if ($op===null||($op['UUID_OPERATION']??null)!==$operationId
                || ($op['SOURCE_TYPE']??null)!=='INSCRIPCIO'||($op['CURRENCY']??null)!=='EUR'
                || !isset($this->pendingStatuses[(string)($op['STATUS']??'')])
                || !empty($op['UUID_INTENT'])||!empty($op['UUID_PAYMENT'])||!empty($op['UUID_FACTURA'])
                || $case===null||($case['UUID_VALIDATION']??null)!==$validation
                || ($case['UUID_OPERATION']??null)!==$operationId
                || !in_array(($case['STATUS']??null),['APPROVED','REJECTED'],true)
                || !in_array((string)($case['DISCOUNT_TYPE']??''),['5','6','7','8'],true)
                || trim((string)($case['VALIDATED_BY']??''))===''
                || trim((string)($case['VALIDATED_AT']??''))==='') {
                throw SifException::conflict('UC020b source operation or resolved case is no longer eligible.');
            }
            if(($this->authorize)($actor,$case,$op)!==true) {
                throw SifException::forbidden('UC020b current case-specific finalization permission denied.');
            }
            $reviews=$this->all($sifDb,
                "SELECT REQUEST_ID, WORK_KIND, UUID_EVIDENCE, UUID_VALIDATION, STATUS, PAYLOAD_HASH, PAYLOAD_JSON
                 FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE",
                [$validation]);
            $work=$this->one($sifDb,
                'SELECT REQUEST_ID, WORK_KIND, UUID_VALIDATION, UUID_EVIDENCE, ACTOR_ID,
                    STATUS, PAYLOAD_HASH, PAYLOAD_JSON
                 FROM discount_evidence_work WHERE REQUEST_ID=? FOR UPDATE',[$requestId]);
            if(count($reviews)!==1 || $work===null
                || ($work['WORK_KIND']??null)!=='PRICE_PROJECTION'
                || ($work['UUID_VALIDATION']??null)!==$validation
                || ($work['UUID_EVIDENCE']??null)!==($reviews[0]['UUID_EVIDENCE']??null)
                || !in_array(($reviews[0]['STATUS']??null),['PENDING_PROJECTION','DONE'],true)
                || !in_array(($work['STATUS']??null),[SensitiveDiscountProjectionPayload::READY,SensitiveDiscountProjectionPayload::DONE],true)) {
                throw SifException::conflict('UC020b review/projection work is absent or contradictory.');
            }
            try { $reviewPayload=json_decode((string)($reviews[0]['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR); }
            catch(\JsonException $error){$reviewPayload=null;}
            if(!is_array($reviewPayload)
                || ($reviewPayload['actor']??null)!==(string)$case['VALIDATED_BY']
                || ($reviewPayload['validation']??null)!==$validation
                || ($reviewPayload['operation']??null)!==$operationId
                || ($reviewPayload['subject']??null)!==(string)$case['SUBJECT_PARTY_KEY']
                || ($reviewPayload['decision']??null)!==(string)$case['STATUS']
                || !self::sha($reviewPayload['content_hash']??null)) {
                throw SifException::conflict('UC020b REVIEW and validated case are not bound.');
            }
            $reviewCanonical=json_encode([
                'actor'=>$reviewPayload['actor'],'validation'=>$validation,
                'operation'=>$operationId,'subject'=>$reviewPayload['subject'],
                'decision'=>$reviewPayload['decision'],'content_hash'=>$reviewPayload['content_hash']
            ],JSON_THROW_ON_ERROR);
            if(!hash_equals((string)$reviews[0]['PAYLOAD_HASH'],hash('sha256',$reviewCanonical))) {
                throw SifException::conflict('UC020b REVIEW journal digest changed.');
            }
            $stage=(string)$work['STATUS'];
            $payload=SensitiveDiscountProjectionPayload::decodeVerified(
                $work['PAYLOAD_JSON']??null,$work['PAYLOAD_HASH']??null,$stage
            );
            if(($payload['review_sha256']??null)!==$reviews[0]['PAYLOAD_HASH']
                || ($payload['actor_sha256']??null)!==hash('sha256',(string)$work['ACTOR_ID'])) {
                throw SifException::conflict('UC020b projection has changed its review or actor binding.');
            }
            SensitiveDiscountEconomicEffectGuard::assertNoSifEffects($sifDb,$op);
            if(($this->paymentFence)($sifDb,$webDb,$case,$op)!==true) {
                throw SifException::unavailable('UC020b payment fence is not proven across all channels.');
            }
            $fresh=($this->resolveFreshProposal)($sifDb,$case,$op);
            if(!is_array($fresh) || ($fresh['uuid_validation']??null)!==$validation
                || ($fresh['uuid_operation']??null)!==$operationId
                || ($fresh['decision']??null)!==$case['STATUS']
                || ($fresh['proposal_fingerprint']??null)!==$payload['proposal_sha256']
                || ($fresh['payment_enabled']??null)!==false
                || ($fresh['price_applied']??null)!==false) {
                throw SifException::conflict('UC020b current trusted quote diverges from the projected offer.');
            }
            $receipt=($this->verifyDurableWebReceipt)($webDb,$case,$op,$payload);
            $expected=['committed','discount_type','id_insc','net','proposal_sha256','receipt_sha256','recorded_at_utc','uuid_operation','uuid_validation','valid_desc'];
            $keys=is_array($receipt)?array_keys($receipt):[];sort($keys);
            if(!is_array($receipt)||$keys!==$expected
                || ($receipt['committed']??null)!==true
                || ($receipt['uuid_validation']??null)!==$validation
                || ($receipt['uuid_operation']??null)!==$operationId
                || ($receipt['proposal_sha256']??null)!==$payload['proposal_sha256']
                || !self::sha($receipt['receipt_sha256']??null)
                || (string)($receipt['id_insc']??'')!==(string)($op['SOURCE_ID']??'')
                || !is_int($receipt['discount_type'])||!is_int($receipt['valid_desc'])
                || ($receipt['discount_type']??null)!==($fresh['new_discount_type']??null)
                || ($receipt['valid_desc']??null)!==($fresh['expected_valid_desc']??null)
                || !is_string($receipt['recorded_at_utc'])
                || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$receipt['recorded_at_utc'])!==1) {
                throw SifException::conflict('UC020b durable WEB confirmation receipt cannot be verified.');
            }
            try {$net=DecimalAmount::cents($receipt['net']); $planned=DecimalAmount::cents($fresh['proposed_net']);}
            catch(\InvalidArgumentException $e){throw SifException::conflict('UC020b final WEB receipt price is not exact.');}
            if($net<=0||$net!==$planned){throw SifException::conflict('UC020b final WEB receipt amount differs from trusted quote.');}
            try {
                $gross=DecimalAmount::cents($op['GROSS_AMOUNT']);
                $frozenDiscount=DecimalAmount::cents($op['DISCOUNT_AMOUNT']);
                $frozenNet=DecimalAmount::cents($op['NET_AMOUNT']);
                $bound=($case['STATUS']==='APPROVED')
                    ? DecimalAmount::cents($case['RESULT_DISCOUNT_AMOUNT']) : null;
            } catch(\InvalidArgumentException $e){
                throw SifException::conflict('UC020b original commercial amounts are invalid.');
            }
            if($gross<=0||$frozenDiscount<0||$frozenNet<0||$gross!==$frozenNet+$frozenDiscount
                || ($case['STATUS']==='APPROVED' && ($net!==$frozenNet||$bound!==$frozenDiscount))
                || ($case['STATUS']==='REJECTED' && ($case['RESULT_DISCOUNT_AMOUNT']??null)!==null)) {
                throw SifException::conflict('UC020b WEB receipt would modify an invalid or unapproved contract.');
            }
            if($stage===SensitiveDiscountProjectionPayload::DONE) {
                if($reviews[0]['STATUS']!=='DONE'
                    || !hash_equals($payload['web_receipt_sha256'],$receipt['receipt_sha256'])
                    || $payload['web_receipt_at_utc']!==$receipt['recorded_at_utc']) {
                    throw SifException::conflict('UC020b completed SIF projection does not match WEB receipt.');
                }
                SensitiveDiscountCommitAcknowledgement::commit($sifDb, 'UC020b SIF completed replay commit outcome is ambiguous.');

                return self::result($validation,true,$requestId);
            }
            if($reviews[0]['STATUS']!=='PENDING_PROJECTION') {
                throw SifException::conflict('UC020b review cannot be finished before projection receipt.');
            }
            $recorded=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$receipt['recorded_at_utc'],new \DateTimeZone('UTC'));
            if($recorded===false||$recorded->format('Y-m-d H:i:s')!==$receipt['recorded_at_utc']) {
                throw SifException::conflict('UC020b WEB receipt has an invalid UTC timestamp.');
            }
            $done=SensitiveDiscountProjectionPayload::withWebReceipt($payload,$receipt['receipt_sha256'],$recorded);
            $packed=SensitiveDiscountProjectionPayload::encode($done,SensitiveDiscountProjectionPayload::DONE);
            $s=$sifDb->prepare('UPDATE discount_evidence_work SET STATUS=\'DONE\',
                PAYLOAD_JSON=?,PAYLOAD_HASH=?,COMPLETED_AT=UTC_TIMESTAMP()
                WHERE REQUEST_ID=? AND WORK_KIND=\'PRICE_PROJECTION\'
                  AND STATUS=\'READY_FOR_WEB\' AND PAYLOAD_HASH=?');
            if($s===false)throw SifException::unavailable('UC020b projection completion update unavailable.');
            if ($s->execute([$packed['json'],$packed['hash'],$requestId,$work['PAYLOAD_HASH']]) !== true) {
                throw SifException::unavailable('UC020b projection completion SQL failed.');
            }
            if($s->rowCount()!==1)throw SifException::conflict('UC020b projection completion changed concurrently.');
            $s=$sifDb->prepare('UPDATE discount_evidence_work SET STATUS=\'DONE\',COMPLETED_AT=UTC_TIMESTAMP()
                WHERE UUID_VALIDATION=? AND WORK_KIND=\'REVIEW\' AND STATUS=\'PENDING_PROJECTION\'
                  AND PAYLOAD_HASH=?');
            if($s===false)throw SifException::unavailable('UC020b review completion update unavailable.');
            if ($s->execute([$validation,$reviews[0]['PAYLOAD_HASH']]) !== true) {
                throw SifException::unavailable('UC020b review completion SQL failed.');
            }
            if($s->rowCount()!==1)throw SifException::conflict('UC020b review completion changed concurrently.');
            SensitiveDiscountCommitAcknowledgement::commit($sifDb, 'UC020b SIF finalization commit outcome requires reconciliation.');

            return self::result($validation,false,$requestId);
        }catch(\Throwable $error){SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($sifDb);throw $error;}
    }

    private function one(\PDO $db,string $sql,array $args):?array
    {
        $s=$db->prepare($sql);if($s===false)throw SifException::unavailable('UC020b SIF reconciliation query unavailable.');
        if ($s->execute($args) !== true) throw SifException::unavailable('UC020b SIF reconciliation SELECT failed.');
        try { $row=$s->fetch(\PDO::FETCH_ASSOC); }
        catch (\PDOException $e) { throw SifException::unavailable('UC020b SIF reconciliation fetch failed.'); }
        if ($row !== false && !is_array($row)) throw SifException::unavailable('UC020b SIF reconciliation fetch failed.');
        return $row === false ? null : $row;
    }
    private function all(\PDO $db,string $sql,array $args):array
    {
        $s=$db->prepare($sql);if($s===false)throw SifException::unavailable('UC020b SIF reconciliation query unavailable.');
        if ($s->execute($args) !== true) throw SifException::unavailable('UC020b SIF reconciliation SELECT failed.');
        try { $rows=$s->fetchAll(\PDO::FETCH_ASSOC); }
        catch (\PDOException $e) { throw SifException::unavailable('UC020b SIF reconciliation fetchAll failed.'); }
        if (!is_array($rows)) throw SifException::unavailable('UC020b SIF reconciliation fetchAll failed.');
        return $rows;
    }
    private static function uuid(string $value):bool
    {return preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$value)===1;}
    private static function sha(mixed $value):bool
    {return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;}
    private static function result(string $uuid,bool $reused,string $requestId):array
    {
        return ['request_id'=>$requestId,'uuid_validation'=>$uuid,'status'=>'DONE','idempotency_reused'=>$reused,
            'web_applied'=>true,'payment_enabled'=>false];
    }
}
