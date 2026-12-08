<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * #2039: persist actual dispatch scope before SMTP, then reconcile it with
 * the durable UC058 attempt. Never equate SMTP acceptance with mailbox receipt.
 * No raw recipient, PDF bytes, provider reference or gift credential in audit.
 */
final class GiftFiscalDeliveryReceipt
{
    public const ACTION = 'REGAL_FISCAL_DISPATCH_PREPARED';

    public static function recordBeforeTransport(\PDO $db, array $row, string $attempt, array $prepared): void
    {
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || ($row['STATUS'] ?? null) !== 'SENDING') {
            throw SifException::conflict('REGAL fiscal dispatch requires durable claim');
        }
        GiftFiscalDeliveryPolicy::assertRuntime($db);
        $environment = (string) getenv('SIF_ENV');
        $qa = getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
        $proof = self::dispatchProof($row, $attempt, $prepared, $environment, is_string($qa) ? $qa : '');
        // Lock in the same order as UC058 completion: outbox, then attempts.
        // A prior dispatch audit is a possible external side effect, even
        // if someone has subsequently put the notification back in PENDING.
        if (!$db->beginTransaction()) {
            throw SifException::unavailable('REGAL fiscal dispatch BEGIN uncertain');
        }
        try {
            $locked=self::rows($db,"SELECT * FROM notification_outbox
                WHERE UUID_NOTIFICATION=? FOR UPDATE",[$row['UUID_NOTIFICATION']]);
            if (count($locked)!==1 || ($locked[0]['STATUS']??null)!=='SENDING'
                || self::dispatchProof($locked[0],$attempt,$prepared,$environment,is_string($qa)?$qa:'')!==$proof) {
                throw SifException::conflict('REGAL fiscal claim changed');
            }
            $attempts=self::rows($db,"SELECT UUID_DELIVERY_ATTEMPT, ATTEMPT_NO, CHANNEL, STATUS,
                PROVIDER_REF, ERROR_CODE, FINISHED_AT FROM notification_delivery_attempt
                WHERE UUID_NOTIFICATION=? ORDER BY ATTEMPT_NO ASC LIMIT 101 FOR UPDATE",
                [$row['UUID_NOTIFICATION']]);
            $previous=self::rows($db,"SELECT REQUEST_ID FROM sif_audit_event
                WHERE ACTION=? AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=?
                AND CORRELATION_ID=? LIMIT 1", [self::ACTION,$row['UUID_FACTURA'],$row['CORRELATION_ID']]);
            self::assertActiveAttempt($attempt,$attempts,$previous);
            (new SifAuditEventRepository())->append($db, [
                'request_id'=>$attempt, 'correlation_id'=>$row['CORRELATION_ID'],
                'action'=>self::ACTION, 'result'=>'SUCCEEDED',
                'resource_type'=>'FACTURA', 'resource_id'=>$row['UUID_FACTURA'],
                'source_environment'=>strtoupper($environment), 'source_channel'=>'WORKER',
                'actor_type'=>'SYSTEM', 'actor_id'=>'REGAL_FISCAL_DELIVERY_WORKER',
                'reason_code'=>$proof['mode'], 'after_snapshot'=>$proof, 'changeset'=>$proof,
            ]);
            if (!$db->commit()) {
                throw SifException::unavailable('REGAL fiscal dispatch COMMIT uncertain');
            }
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    /** Pure guard for the ledger immediately before recording dispatch. */
    public static function assertActiveAttempt(string $attempt,array $attempts,array $priorAudit): void
    {
        if (!self::uuid($attempt) || !array_is_list($attempts) || $attempts===[]
            || count($attempts)>100 || $priorAudit!==[]) {
            throw SifException::conflict('REGAL fiscal dispatch history requires review');
        }
        $last=count($attempts)-1;
        $seen=[];
        foreach ($attempts as $i=>$a) {
            $id=is_array($a)?($a['UUID_DELIVERY_ATTEMPT']??null):null;
            if (!self::uuid($id) || isset($seen[$id])
                || (string)($a['ATTEMPT_NO']??'')!==(string)($i+1)
                || ($a['CHANNEL']??null)!=='SMTP'
                || !array_key_exists('PROVIDER_REF',$a) || $a['PROVIDER_REF']!==null
                || !array_key_exists('ERROR_CODE',$a) || !array_key_exists('FINISHED_AT',$a)) {
                throw SifException::conflict('REGAL fiscal dispatch ledger invalid');
            }
            $seen[$id]=true;
            if ($i===$last) {
                if ($id!==$attempt || ($a['STATUS']??null)!=='SENDING'
                    || $a['ERROR_CODE']!==null || $a['FINISHED_AT']!==null) {
                    throw SifException::conflict('REGAL fiscal dispatch attempt is not active');
                }
            } elseif (($a['STATUS']??null)!=='FAILED' || $a['ERROR_CODE']!=='PRE_SEND_CONFLICT'
                || !is_string($a['FINISHED_AT']) || trim($a['FINISHED_AT'])==='') {
                throw SifException::conflict('REGAL fiscal previous attempt requires review');
            }
        }
    }

    /** Pure validation of the final message immediately before transport. */
    public static function dispatchProof(array $row, string $attempt, array $prepared, string $environment, string $qa): array
    {
        foreach ([$attempt,$row['UUID_NOTIFICATION']??null,$row['UUID_FACTURA']??null,$row['UUID_PAYMENT']??null] as $uuid) {
            if (!self::uuid($uuid)) throw SifException::conflict('REGAL fiscal dispatch identity invalid');
        }
        $payload = self::payload($row);
        $to = self::email($prepared['to']??null);
        $mode = match ($environment) {
            'development'=>'QA_REDIRECT',
            'preproduction','production'=>'FISCAL_CONTACT',
            default=>throw SifException::conflict('REGAL fiscal dispatch environment invalid'),
        };
        if (GiftFiscalDeliveryPolicy::isInternalArchive($to)) {
            throw SifException::conflict('REGAL fiscal dispatch cannot target the internal resguard');
        }
        $actualHash = hash('sha256',$to);
        if ($mode==='QA_REDIRECT') {
            if (!hash_equals(self::email($qa),$to)) {
                throw SifException::conflict('REGAL fiscal QA recipient mismatch');
            }
        } elseif (!hash_equals($row['RECIPIENT_HASH'],$actualHash)) {
            throw SifException::conflict('REGAL fiscal recipient mismatch');
        }
        $attachments = $prepared['attachments']??null;
        $attachment = is_array($attachments) && array_is_list($attachments) && count($attachments)===1
            ? $attachments[0] : null;
        if (($prepared['ready']??null)!==true || ($prepared['archive_payment_copy']??null)!==false
            || !is_array($attachment) || ($attachment['name']??null)!=='factura.pdf'
            || !is_string($attachment['bytes']??null)
            || !hash_equals($payload['document_sha256'],hash('sha256',$attachment['bytes']))) {
            throw SifException::conflict('REGAL fiscal dispatch attachment mismatch');
        }
        return self::snapshot($row,$attempt,$environment,$mode,$actualHash,$payload['document_sha256']);
    }

    /**
     * Internal read-only projection of an existing fiscal notification.
     * Caller must enforce UC049 access before exposing this result.
     * Historic SENT without the dispatch audit stays unproven.
     */
    public function inspect(\PDO $db, string $invoice): string
    {
        $plan = (new GiftFiscalDeliveryPlanner())->inspect($db,$invoice);
        if ($plan['state']!=='ACCEPTANCE_REVIEW') return $plan['state'];
        $rows = self::rows($db,"SELECT * FROM notification_outbox
            WHERE UUID_FACTURA=? AND TEMPLATE_CODE=? LIMIT 2",[$invoice,GiftFiscalDeliveryPlanner::TEMPLATE]);
        if (count($rows)!==1) return 'ACCEPTANCE_REVIEW';
        $row=$rows[0];
        $attempts=self::rows($db,"SELECT UUID_DELIVERY_ATTEMPT, ATTEMPT_NO, CHANNEL, STATUS,
            PROVIDER_REF, ERROR_CODE, FINISHED_AT FROM notification_delivery_attempt
            WHERE UUID_NOTIFICATION=? ORDER BY ATTEMPT_NO ASC LIMIT 101",[$row['UUID_NOTIFICATION']]);
        if ($attempts===[] || count($attempts)>100) return 'ACCEPTANCE_REVIEW';
        $audit=self::rows($db,"SELECT REQUEST_ID, SOURCE_ENVIRONMENT, REASON_CODE, AFTER_HASH, CHANGESET_JSON
            FROM sif_audit_event WHERE ACTION=? AND RESULT='SUCCEEDED'
            AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND CORRELATION_ID=?
            AND SOURCE_CHANNEL='WORKER' AND ACTOR_TYPE='SYSTEM'
            AND ACTOR_ID='REGAL_FISCAL_DELIVERY_WORKER' LIMIT 101",
            [self::ACTION,$invoice,$row['CORRELATION_ID']]);
        // More than one pre-transport audit means a previous attempt may
        // have reached SMTP; never treat it as an unambiguous acceptance.
        return self::classify($row,$attempts,$audit);
    }

    /** Pure status classification; no inference from the current environment. */
    public static function classify(array $row,array $attempts,array $audit): string
    {
        try {
            if (($row['STATUS']??null)!=='SENT' || $attempts===[] || count($attempts)>100 || count($audit)!==1) {
                return 'ACCEPTANCE_REVIEW';
            }
            $payload=self::payload($row);
            foreach ([$row['UUID_NOTIFICATION']??null,$row['UUID_FACTURA']??null,$row['UUID_PAYMENT']??null] as $id) {
                if (!self::uuid($id)) return 'ACCEPTANCE_REVIEW';
            }
            $last=count($attempts)-1;
            foreach ($attempts as $i=>$a) {
                if (!is_array($a) || !self::uuid($a['UUID_DELIVERY_ATTEMPT']??null)
                    || (string)($a['ATTEMPT_NO']??'')!==(string)($i+1)
                    || ($a['CHANNEL']??null)!=='SMTP'
                    || !is_string($a['FINISHED_AT']??null) || trim($a['FINISHED_AT'])==='') return 'ACCEPTANCE_REVIEW';
                if ($i!==$last) {
                    if (($a['STATUS']??null)!=='FAILED' || ($a['ERROR_CODE']??null)!=='PRE_SEND_CONFLICT'
                        || ($a['PROVIDER_REF']??null)!==null) return 'ACCEPTANCE_REVIEW';
                } elseif (($a['STATUS']??null)!=='SENT' || ($a['ERROR_CODE']??null)!==null
                    || !is_string($a['PROVIDER_REF']??null) || trim($a['PROVIDER_REF'])==='') {
                    return 'ACCEPTANCE_REVIEW';
                }
            }
            $event=$audit[0];
            $proof=json_decode((string)($event['CHANGESET_JSON']??''),true,32,JSON_THROW_ON_ERROR);
            $attempt=$attempts[$last]['UUID_DELIVERY_ATTEMPT'];
            $env=$proof['environment']??null;
            $mode=$proof['mode']??null;
            $actual=$proof['actual_recipient_hash']??null;
            if (!is_array($proof) || !self::hash($actual)
                || !in_array([$env,$mode],[['development','QA_REDIRECT'],['preproduction','FISCAL_CONTACT'],['production','FISCAL_CONTACT']],true)
                || ($event['REQUEST_ID']??null)!==$attempt
                || ($event['SOURCE_ENVIRONMENT']??null)!==strtoupper($env)
                || ($event['REASON_CODE']??null)!==$mode
                || ($mode==='FISCAL_CONTACT' && !hash_equals($row['RECIPIENT_HASH'],$actual))) {
                return 'ACCEPTANCE_REVIEW';
            }
            $expected=self::snapshot($row,$attempt,$env,$mode,$actual,$payload['document_sha256']);
            $hash=hash('sha256',json_encode($expected,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));
            ksort($expected,SORT_STRING);ksort($proof,SORT_STRING);
            if ($proof!==$expected || ($event['AFTER_HASH']??null)!==$hash) return 'ACCEPTANCE_REVIEW';
            return $mode==='QA_REDIRECT'?'SMTP_ACCEPTED_QA':'SMTP_ACCEPTED_FISCAL_CONTACT';
        } catch (\Throwable) {
            return 'ACCEPTANCE_REVIEW';
        }
    }

    private static function rows(\PDO $db,string $sql,array $args): array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt||!$stmt->execute($args)) throw SifException::unavailable('REGAL fiscal receipt read unavailable');
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)||!in_array($stmt->errorCode(),['00000','02000'],true)) {
            throw SifException::unavailable('REGAL fiscal receipt read unavailable');
        }
        return $rows;
    }

    private static function snapshot(array $row,string $attempt,string $environment,string $mode,string $actualHash,string $documentHash): array
    {
        $payload=self::payload($row);
        ksort($payload,SORT_STRING);
        return [
            'uuid_notification'=>$row['UUID_NOTIFICATION'], 'uuid_attempt'=>$attempt,
            'idempotency_key'=>$row['IDEMPOTENCY_KEY'],
            'payload_sha256'=>hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR)),
            'uuid_factura'=>$row['UUID_FACTURA'], 'uuid_payment'=>$row['UUID_PAYMENT'],
            'recipient_hash'=>$row['RECIPIENT_HASH'], 'actual_recipient_hash'=>$actualHash,
            'document_sha256'=>$documentHash, 'environment'=>$environment, 'mode'=>$mode,
        ];
    }

    private static function payload(array $row): array
    {
        try { $p=json_decode((string)($row['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw SifException::conflict('REGAL fiscal dispatch payload invalid'); }
        if (($row['TEMPLATE_CODE']??null)!==GiftFiscalDeliveryPlanner::TEMPLATE
            || ($row['TEMPLATE_VERSION']??null)!=='v1' || ($row['RECIPIENT_TYPE']??null)!=='FISCAL_CONTACT'
            || !is_string($row['IDEMPOTENCY_KEY']??null)
            || preg_match('/^UC017\\|FISCAL\\|[a-f0-9]{64}$/D',$row['IDEMPOTENCY_KEY'])!==1
            || ($row['CORRELATION_ID']??null)!==$row['IDEMPOTENCY_KEY']
            || !self::hash($row['RECIPIENT_HASH']??null)
            || !is_array($p) || ($p['purpose']??null)!==GiftFiscalDeliveryPlanner::POLICY
            || !self::hash($p['document_sha256']??null)) {
            throw SifException::conflict('REGAL fiscal dispatch payload mismatch');
        }
        return $p;
    }

    private static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;
    }

    private static function hash(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }

    private static function email(mixed $v): string
    {
        if (!is_string($v) || preg_match('/[\x00-\x1F\x7F]/',$v)
            || !filter_var(trim($v),FILTER_VALIDATE_EMAIL)) {
            throw SifException::conflict('REGAL fiscal dispatch address invalid');
        }
        return strtolower(trim($v));
    }
}
