<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-020b commercial post-review boundary. After UC-116 has recorded a manual
 * approval and durable REVIEW work, attach an authoritative exact monetary
 * result to the SAME pending validation. No WEB change, invoice, or payment.
 * A trusted price resolver must re-read the current contract; never use POST.
 */
final class SensitiveDiscountApprovedAmountBinder
{
    /**
     * @param \Closure(string,array,array):bool $authorizePriceBinding actor, case, operation
     * @param \Closure(\PDO,array,array):array<string,mixed> $resolveAuthoritativeQuote
     *   Returns ['gross'=>'100.00','discount'=>'20.00','net'=>'80.00',
     *            'rule_version'=>'v1','confirmed'=>true] from trusted sources.
     */
    /** @var array<string, true> */
    private array $allowedStatuses = [];

    /** @param list<string> $allowedOperationStatuses Confirmed pending commercial states. */
    public function __construct(
        array $allowedOperationStatuses,
        private \Closure $authorizePriceBinding,
        private \Closure $resolveAuthoritativeQuote
    ) {
        if ($allowedOperationStatuses === []) {
            throw SifException::unavailable('UC020b approved quote status policy is not configured.');
        }
        foreach ($allowedOperationStatuses as $status) {
            if (!is_string($status) || preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D', $status) !== 1) {
                throw SifException::validation('Invalid UC020b approved quote status configuration.');
            }
            $this->allowedStatuses[$status] = true;
        }
    }

    /** @return array{uuid_validation:string,amount:string,idempotency_reused:bool,commercial_applied:false,payment_enabled:false} */
    public function bind(\PDO $db, string $actorId, string $uuidValidation): array
    {
        if ($db->inTransaction()) {
            throw SifException::conflict('UC020b binder owns its transaction.');
        }
        if (trim($actorId)==='' || strlen($actorId)>100
            || preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D',$uuidValidation)!==1) {
            throw SifException::validation('Invalid UC020b binding identity.');
        }
        // Resolve the parent without locking, then lock OPERATION -> CASE
        // consistently with SensitiveDiscountCaseRegistrationService.
        $parent=self::one($db, 'SELECT UUID_OPERATION FROM discount_validation WHERE UUID_VALIDATION=?', [$uuidValidation]);
        if(!is_array($parent) || trim((string)($parent['UUID_OPERATION']??''))==='') {
            throw SifException::conflict('UC020b unknown documentary case.');
        }
        if ($db->beginTransaction() !== true) {
            throw SifException::unavailable('UC020b cannot begin approved-amount binding transaction.');
        }
        try {
            $op=self::one($db, 'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE', [$parent['UUID_OPERATION']]);
            $case=self::one($db, 'SELECT * FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE', [$uuidValidation]);
            if (!is_array($case) || (string)($case['UUID_VALIDATION']??'')!==$uuidValidation
                || (string)($case['STATUS']??'')!=='APPROVED'
                || !in_array((string)($case['DISCOUNT_TYPE']??''),['5','6','7','8'],true)
                || trim((string)($case['VALIDATED_BY']??''))===''
                || trim((string)($case['VALIDATED_AT']??''))==='') {
                throw SifException::conflict('UC020b binding requires a manual approved documentary case.');
            }
            if (!is_array($op) || (string)($op['UUID_OPERATION']??'')!==(string)$case['UUID_OPERATION']
                || (string)($op['SOURCE_TYPE']??'')!=='INSCRIPCIO'
                || (string)($op['CURRENCY']??'')!=='EUR'
                || !isset($this->allowedStatuses[(string)($op['STATUS']??'')])
                || !empty($op['UUID_FACTURA']) || !empty($op['UUID_PAYMENT']) || !empty($op['UUID_INTENT'])) {
                throw SifException::conflict('UC020b binding target is not an unfiscalized enrollment.');
            }
            // Reject cases not created with the exact non-public UC020b rule
            // snapshot; a manual DB STATUS edit is not a qualified decision.
            try {
                $rule = json_decode((string)($case['RULE_SNAPSHOT_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) { $rule = null; }
            if (!is_array($rule)
                || ($rule['kind'] ?? null) !== 'SENSITIVE_DOCUMENTARY_PENDING'
                || ($rule['discount_type'] ?? null) !== (string)$case['DISCOUNT_TYPE']
                || ($rule['rule_version'] ?? null) !== (string)$case['RULE_VERSION']
                || ($rule['public_text'] ?? null) !== 'Descompte aplicat'
                || ($rule['price_applied'] ?? null) !== 'NO'
                || !preg_match('/^[a-f0-9]{64}$/D', (string)($rule['request_actor_sha256'] ?? ''))) {
                throw SifException::conflict('UC020b approved case has no trusted pending rule snapshot.');
            }
            // The review must originate in the UC-116 signed, authorized flow.
            // Multiple review versions are intentionally not auto-reconciled.
            $works=self::rows($db,
                "SELECT WORK_KIND,UUID_VALIDATION,UUID_EVIDENCE,STATUS,PAYLOAD_JSON,PAYLOAD_HASH FROM discount_evidence_work
                 WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE",
                [$uuidValidation]);
            if(count($works)!==1 || !is_array($works[0])
                || ($works[0]['WORK_KIND']??null)!=='REVIEW'
                || ($works[0]['UUID_VALIDATION']??null)!==$uuidValidation
                || !is_string($works[0]['UUID_EVIDENCE']??null)
                || !in_array((string)($works[0]['STATUS']??''),['PENDING_PROJECTION','DONE'],true)) {
                throw SifException::conflict('UC020b approved review journal is missing or ambiguous.');
            }
            try { $payload=json_decode((string)$works[0]['PAYLOAD_JSON'],true,32,JSON_THROW_ON_ERROR); }
            catch(\JsonException $e){$payload=null;}
            if(!is_array($payload) || ($payload['decision']??null)!=='APPROVED'
                || ($payload['validation']??null)!==$uuidValidation
                || ($payload['operation']??null)!==(string)$op['UUID_OPERATION']
                || ($payload['subject']??null)!==(string)$case['SUBJECT_PARTY_KEY']
                || ($payload['actor']??null)!==(string)$case['VALIDATED_BY']
                || !is_string($payload['content_hash']??null)
                || preg_match('/^[a-f0-9]{64}$/D',$payload['content_hash'])!==1) {
                throw SifException::conflict('UC020b REVIEW journal binding is invalid.');
            }
            // The same canonical REVIEW contract is verified by the journal
            // and finalizer. Hashing the trusted six fields prevents accepting
            // a stale or altered documentary decision before price binding.
            $reviewCanonical=json_encode([
                'actor'=>$payload['actor'],
                'validation'=>$payload['validation'],
                'operation'=>$payload['operation'],
                'subject'=>$payload['subject'],
                'decision'=>$payload['decision'],
                'content_hash'=>$payload['content_hash'],
            ],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            if(!is_string($works[0]['PAYLOAD_HASH']??null)
                || !preg_match('/^[a-f0-9]{64}$/D',$works[0]['PAYLOAD_HASH'])
                || !hash_equals($works[0]['PAYLOAD_HASH'],hash('sha256',$reviewCanonical))) {
                throw SifException::conflict('UC020b REVIEW journal integrity cannot be verified.');
            }
            // A durable REVIEW digest alone cannot qualify an erased or
            // replaced UC-116 attachment. Reuse the same evidence-row policy
            // as the projection journal, under the existing SIF transaction.
            $evidence=self::one($db,
                'SELECT UUID_EVIDENCE,STORAGE_STATUS,ACCESS_CLASSIFICATION,CONTENT_HASH,DELETED_AT
                 FROM discount_evidence WHERE UUID_EVIDENCE=? FOR UPDATE',
                [$works[0]['UUID_EVIDENCE']]);
            if($evidence===null
                || ($evidence['UUID_EVIDENCE']??null)!==$works[0]['UUID_EVIDENCE']
                || ($evidence['STORAGE_STATUS']??null)!=='READY'
                || ($evidence['ACCESS_CLASSIFICATION']??null)!=='RESTRICTED'
                || !in_array(($evidence['DELETED_AT']??null),[null,''],true)
                || !is_string($evidence['CONTENT_HASH']??null)
                || !hash_equals($payload['content_hash'],$evidence['CONTENT_HASH'])) {
                throw SifException::conflict('UC020b reviewed evidence changed before approved amount binding.');
            }
            if(($this->authorizePriceBinding)($actorId,$case,$op)!==true) {
                throw SifException::forbidden('UC020b price binding is not authorized for this case.');
            }
            $quote=($this->resolveAuthoritativeQuote)($db,$case,$op);
            $keys=array_keys($quote);sort($keys);
            if($keys!==['confirmed','discount','gross','net','rule_version']
                || ($quote['confirmed']??false)!==true
                || (string)($quote['rule_version']??'')!==(string)($case['RULE_VERSION']??'')) {
                throw SifException::unavailable('UC020b authoritative price rule is not confirmed.');
            }
            try {
                $gross=DecimalAmount::cents($quote['gross']);
                $discount=DecimalAmount::cents($quote['discount']);
                $net=DecimalAmount::cents($quote['net']);
                $operationGross=DecimalAmount::cents($op['GROSS_AMOUNT']);
                $operationDiscount=DecimalAmount::cents($op['DISCOUNT_AMOUNT']);
                $operationNet=DecimalAmount::cents($op['NET_AMOUNT']);
            } catch(\InvalidArgumentException $e){
                throw SifException::conflict('UC020b quote has invalid monetary precision.');
            }
            if($gross<=0 || $net<=0 || $discount<=0 || $gross!==$discount+$net
                || $gross!==$operationGross || $discount!==$operationDiscount
                || $net!==$operationNet) {
                throw SifException::conflict('UC020b verified quote and frozen operation differ.');
            }
            $amount=DecimalAmount::format($discount);
            if(($case['RESULT_DISCOUNT_AMOUNT']??null)!==null) {
                try{$existing=DecimalAmount::cents($case['RESULT_DISCOUNT_AMOUNT']);}
                catch(\InvalidArgumentException $e){$existing=-1;}
                if($existing!==$discount)throw SifException::conflict('UC020b stored amount conflicts with the current approved quote.');
                SensitiveDiscountCommitAcknowledgement::commit($db, 'UC020b binder replay commit outcome is uncertain.');
                return self::result($uuidValidation,$amount,true);
            }
            if((string)$works[0]['STATUS']!=='PENDING_PROJECTION'){
                throw SifException::conflict('UC020b binding cannot modify a completed projection.');
            }
            $s=self::query($db,
                'UPDATE discount_validation SET RESULT_DISCOUNT_AMOUNT=?
                 WHERE UUID_VALIDATION=? AND STATUS=\'APPROVED\' AND RESULT_DISCOUNT_AMOUNT IS NULL',
                [$amount,$uuidValidation]);
            if($s->rowCount()!==1)throw SifException::conflict('UC020b approved amount changed concurrently.');
            SensitiveDiscountCommitAcknowledgement::commit($db, 'UC020b binder commit outcome is uncertain.');
            return self::result($uuidValidation,$amount,false);
        } catch(\Throwable $e){SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($db);throw $e;}
    }


    /** A silent PDO error is a technical outage, not a rejected discount. */
    private static function query(\PDO $db, string $sql, array $params): \PDOStatement
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || $statement->execute($params) !== true) {
                throw SifException::unavailable('UC020b approved amount database operation unavailable.');
            }
            return $statement;
        } catch (\PDOException $error) {
            throw SifException::unavailable('UC020b approved amount database operation unavailable.');
        }
    }

    private static function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = self::query($db, $sql, $params);
        try { $row = $statement->fetch(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b approved amount row fetch unavailable.'); }
        if ($row !== false && !is_array($row)) {
            throw SifException::unavailable('UC020b approved amount row fetch unavailable.');
        }
        return $row === false ? null : $row;
    }

    private static function rows(\PDO $db, string $sql, array $params): array
    {
        $statement = self::query($db, $sql, $params);
        try { $rows = $statement->fetchAll(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b approved amount rows fetch unavailable.'); }
        if (!is_array($rows)) {
            throw SifException::unavailable('UC020b approved amount rows fetch unavailable.');
        }
        return $rows;
    }

    private static function result(string $validation,string $amount,bool $reused):array
    {
        return ['uuid_validation'=>$validation,'amount'=>$amount,'idempotency_reused'=>$reused,
            'commercial_applied'=>false,'payment_enabled'=>false];
    }
}
