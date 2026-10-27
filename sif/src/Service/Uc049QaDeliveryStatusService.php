<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * UC049 private DEV status reader. No claim, requeue or SMTP side effect.
 * SENT is reported only if a committed SMTP acceptance attempt exists.
 */
final class Uc049QaDeliveryStatusService
{
    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    public function read(\PDO $db, array $actor, string $commandId): array
    {
        if (getenv('SIF_ENV') !== 'development') {
            throw SifException::unavailable('UC049 QA status requires development');
        }
        Uc049InvoiceEmailPreflight::assertInternalFullReader($actor);
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($actor['request_id'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $actor['request_id']) !== 1
            || !is_string($actor['actor_id'] ?? null)
        ) {
            throw SifException::forbidden('UC049 status requires signed internal actor');
        }
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('UC049 delivery status requires independent consistent reads');
        }
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $commandId) !== 1) {
            throw SifException::validation('UC049 status command UUIDv4 invalid');
        }
        $key = 'UC049|DEV_QA|' . $commandId;
        $row = $this->outbox->findByIdempotencyKey($db, $key);
        if (!is_array($row)) {
            throw SifException::notFound('UC049 QA command unavailable');
        }
        try {
            $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC049 status stored identity is malformed');
        }
        if (!is_array($payload) || array_is_list($payload)) {
            throw SifException::conflict('UC049 status stored payload is not an object');
        }
        $required = [
            'actor_sha256', 'command_id', 'document_id', 'document_sha256',
            'fiscal_contact_evidence', 'invoice_uuid', 'purpose', 'relation_scope',
        ];
        $keys = array_keys($payload);
        sort($keys);
        sort($required);
        $actorHash = hash('sha256', $actor['actor_id']);
        if ($keys !== $required
            || ($payload['purpose'] ?? null) !== 'DEV_QA_REDIRECT_ONLY'
            || ($payload['command_id'] ?? null) !== $commandId
            || !is_string($payload['actor_sha256'] ?? null)
            || !hash_equals($actorHash, $payload['actor_sha256'])
            || ($row['IDEMPOTENCY_KEY'] ?? null) !== $key
            || ($row['CORRELATION_ID'] ?? null) !== $key
            || ($row['TEMPLATE_CODE'] ?? null) !== 'UC049_DEV_INVOICE_QA'
            || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($row['RECIPIENT_TYPE'] ?? null) !== 'FISCAL_CONTACT_QA'
            || ($row['UUID_FACTURA'] ?? null) !== ($payload['invoice_uuid'] ?? null)
            || !is_string($payload['invoice_uuid'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $payload['invoice_uuid']) !== 1
            || ($row['UUID_PAYMENT'] ?? null) !== null
            || !is_string($payload['relation_scope'] ?? null)
            || !in_array($payload['relation_scope'], [
                'SINGLE_ENROLLMENT_UNVERIFIED', 'COMPLEX_REVIEW_REQUIRED',
            ], true)
            || !is_string($payload['fiscal_contact_evidence'] ?? null)
            || !in_array($payload['fiscal_contact_evidence'], [
                'NO_OPERATOR_CONFIRMATION_RECORD', 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
            ], true)
            || !is_int($payload['document_id'] ?? null)
            || $payload['document_id'] <= 0 || $payload['document_id'] > 2147483647
            || !is_string($payload['document_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $payload['document_sha256']) !== 1
            || !is_string($row['RECIPIENT_HASH'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $row['RECIPIENT_HASH']) !== 1
            || !is_string($row['UUID_NOTIFICATION'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $row['UUID_NOTIFICATION']) !== 1
        ) {
            throw SifException::forbidden('UC049 QA command actor or frozen scope differs');
        }

        $status = $row['STATUS'] ?? null;
        if (!in_array($status, ['PENDING', 'SENDING', 'SENT', 'FAILED', 'CANCELLED'], true)) {
            throw SifException::conflict('UC049 outbox state unrecognized');
        }
        $stmt = $db->prepare(
            'SELECT ATTEMPT_NO, STATUS, CHANNEL, PROVIDER_REF
             FROM notification_delivery_attempt
             WHERE UUID_NOTIFICATION = ? ORDER BY ATTEMPT_NO DESC LIMIT 2'
        );
        if (!$stmt || !$stmt->execute([$row['UUID_NOTIFICATION']])) {
            throw SifException::unavailable('UC049 delivery attempt history unavailable');
        }
        $attempts = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($attempts) || count($attempts) > 2) {
            throw SifException::unavailable('UC049 delivery attempt history invalid');
        }
        $latest = $attempts[0] ?? null;
        if ($latest !== null && (!is_array($latest)
            || ($latest['CHANNEL'] ?? null) !== 'SMTP'
            || !in_array($latest['STATUS'] ?? null, ['SENDING','SENT','FAILED'], true)
            || (!is_string($latest['ATTEMPT_NO'] ?? null) && !is_int($latest['ATTEMPT_NO'] ?? null))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) ($latest['ATTEMPT_NO'] ?? '')) !== 1
        )) {
            throw SifException::conflict('UC049 delivery attempt is inconsistent');
        }
        $accepted = $status === 'SENT'
            && is_array($latest)
            && ($latest['STATUS'] ?? null) === 'SENT'
            && is_string($latest['PROVIDER_REF'] ?? null)
            && trim($latest['PROVIDER_REF']) !== '';
        if ($status === 'SENT' && !$accepted) {
            throw SifException::conflict('UC049 SENT lacks durable SMTP acceptance evidence');
        }
        if ($status === 'SENDING' && (!is_array($latest) || $latest['STATUS'] !== 'SENDING')) {
            throw SifException::conflict('UC049 in-flight state differs from SMTP attempt');
        }
        // Never report a notification as safely pending/cancelled when its
        // attempt ledger already records an in-flight or accepted send.
        // This also protects the actor-bound QA cancellation preflight.
        if (in_array($status, ['PENDING', 'CANCELLED', 'FAILED'], true)
            && is_array($latest)
            && in_array($latest['STATUS'], ['SENDING', 'SENT'], true)) {
            throw SifException::conflict('UC049 outbox state contradicts existing SMTP attempt');
        }
        return [
            'ok' => true,
            'uuid_notification' => $row['UUID_NOTIFICATION'],
            'status' => match ($status) {
                'PENDING' => 'PENDING',
                'SENDING' => 'AMBIGUOUS_REVIEW',
                'SENT' => 'SENT',
                'FAILED' => 'FAILED_REVIEW',
                'CANCELLED' => 'CANCELLED',
            },
            'smtp_accepted' => $accepted,
            'recipient_scope' => 'DEV_QA_REDIRECT_ONLY',
            'real_recipient_authorized' => false,
        ];
    }
}
