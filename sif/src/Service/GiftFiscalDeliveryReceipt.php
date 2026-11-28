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
        $environment = (string) getenv('SIF_ENV');
        $qa = getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
        $proof = self::dispatchProof($row, $attempt, $prepared, $environment, is_string($qa) ? $qa : '');
        (new SifAuditEventRepository())->append($db, [
            'request_id'=>$attempt, 'correlation_id'=>$row['CORRELATION_ID'],
            'action'=>self::ACTION, 'result'=>'SUCCEEDED',
            'resource_type'=>'FACTURA', 'resource_id'=>$row['UUID_FACTURA'],
            'source_environment'=>strtoupper($environment), 'source_channel'=>'WORKER',
            'actor_type'=>'SYSTEM', 'actor_id'=>'REGAL_FISCAL_DELIVERY_WORKER',
            'reason_code'=>$proof['mode'], 'after_snapshot'=>$proof,
        ]);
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
            'preproduction'=>'FISCAL_CONTACT',
            default=>throw SifException::conflict('REGAL fiscal dispatch environment invalid'),
        };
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

    private static function snapshot(array $row,string $attempt,string $environment,string $mode,string $actualHash,string $documentHash): array
    {
        return [
            'uuid_notification'=>$row['UUID_NOTIFICATION'], 'uuid_attempt'=>$attempt,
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
