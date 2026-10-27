<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Manual UC-049 QA producer: HMAC actor -> audited verified PDF preview ->
 * one idempotent outbox row + audit event in the same committed transaction.
 * SMTP is owned by UC-058 and is NEVER invoked here.
 *
 * NOT a live-recipient authorization policy. Only a physically redirected
 * DEV SMTP transport is allowed to consume this notification template.
 */
final class Uc049DevQaSendService
{
    public function __construct(
        private Uc049PreviewAuditService $preview,
        private NotificationOutboxRepository $outbox,
        private SifAuditEventRepository $audit
    ) {
    }

    public function queue(\PDO $db, array $actor, array $command): array
    {
        if (getenv('SIF_ENV') !== 'development' || getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') {
            throw SifException::unavailable('UC049 QA sender only available with DEV redirect');
        }
        $testInbox = getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
        if (!is_string($testInbox) || !filter_var($testInbox, FILTER_VALIDATE_EMAIL)
            || strlen($testInbox) > 254 || preg_match('/[\x00-\x1F\x7F]/', $testInbox) === 1
        ) {
            throw SifException::unavailable('UC049 DEV destination is not privately configured');
        }
        Uc049InvoiceEmailPreflight::assertInternalFullReader($actor);
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($actor['request_id'] ?? null)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $actor['request_id']) !== 1
        ) {
            throw SifException::forbidden('UC049 manual QA send needs an authenticated HMAC request');
        }
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('UC049 QA command requires an independent confirmed transaction');
        }
        $documentId = $command['document_id'] ?? null;
        $commandId = $command['command_id'] ?? null;
        if (!is_int($documentId) || $documentId < 1
            || $documentId > 2147483647 || !is_string($commandId)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $commandId) !== 1
        ) {
            throw SifException::validation('UC049 invalid server-side QA command');
        }

        // The preview's durable REQUESTED event precedes custody bytes.
        // It never proves a real recipient's right to receive an invoice.
        $review = $this->preview->inspect($actor, $documentId);
        Uc049PreviewSummaryPolicy::assertSafe($review);
        $invoiceUuid = $review['invoice_uuid'];
        $documentHash = $review['document_sha256'];
        $recipientHash = $review['recipient_hash'];
        if (!is_string($invoiceUuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $invoiceUuid) !== 1
            || !is_string($documentHash)
            || preg_match('/^[a-f0-9]{64}$/D', $documentHash) !== 1
            || !is_string($recipientHash)
            || preg_match('/^[a-f0-9]{64}$/D', $recipientHash) !== 1
        ) {
            throw SifException::conflict('UC049 preview lacks an immutable queue identity');
        }
        $key = 'UC049|DEV_QA|' . $commandId;
        $message = [
            'idempotency_key' => $key,
            'template_code' => 'UC049_DEV_INVOICE_QA',
            'template_version' => 'v1',
            'recipient_type' => 'FISCAL_CONTACT_QA',
            'recipient_hash' => $recipientHash,
            'uuid_factura' => $invoiceUuid,
            'uuid_payment' => null,
            'correlation_id' => $key,
            'payload' => [
                'purpose' => 'DEV_QA_REDIRECT_ONLY',
                'command_id' => $commandId,
                'document_id' => $documentId,
                'invoice_uuid' => $invoiceUuid,
                'document_sha256' => $documentHash,
                'relation_scope' => $review['relation_scope'],
                'fiscal_contact_evidence' => $review['fiscal_contact_evidence'],
                'actor_sha256' => hash('sha256', $actor['actor_id']),
            ],
        ];
        // A driver can return false/throw from BEGIN while still leaving an
        // open transaction. Never let a subsequent HTTP request inherit it.
        // On uncertainty, discard the connection: no enqueue/SMTP attempted.
        try {
            if ($db->beginTransaction() !== true) {
                throw new \RuntimeException('UC049 QA BEGIN was not acknowledged');
            }
        } catch (\Throwable) {
            try {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (\Throwable) {
                // Unknown connection state remains a hard failure.
            }
            throw SifException::unavailable('UC049 QA outbox BEGIN uncertain');
        }
        try {
            $outcome = $this->outbox->enqueue($db, $message);
            $this->audit->append($db, [
                'request_id' => $actor['request_id'],
                'correlation_id' => $key,
                'action' => 'UC049_DEV_QA_ENQUEUE',
                'result' => ($outcome['idempotency_reused'] ?? false) ? 'REUSED' : 'SUCCEEDED',
                'resource_type' => 'FACTURA',
                'resource_id' => $invoiceUuid,
                'source_environment' => 'DEVELOPMENT',
                'source_channel' => 'INTERNAL_API',
                'actor_type' => 'INTERNAL_USER',
                'actor_id' => $actor['actor_id'],
                'actor_role' => $actor['invoice_scope_role'],
                'reason_code' => 'DEV_QA_REDIRECT_ONLY',
                'after_snapshot' => [
                    'idempotency_key' => $key,
                    'uuid_notification' => $outcome['uuid_notification'],
                    'document_id' => $documentId,
                    'document_sha256' => $documentHash,
                    'recipient_hash' => $recipientHash,
                ],
            ]);
            if ($db->commit() !== true) {
                throw SifException::unavailable('UC049 QA enqueue was not confirmed');
            }
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }

        return [
            'ok' => true,
            'status' => (string) $outcome['status'],
            'idempotency_reused' => (bool) $outcome['idempotency_reused'],
            'uuid_notification' => (string) $outcome['uuid_notification'],
            'delivery_scope' => 'DEV_QA_REDIRECT_ONLY',
            'recipient_authorization' => 'NOT_PROVEN_FOR_REAL_RECIPIENT',
        ];
    }
}
