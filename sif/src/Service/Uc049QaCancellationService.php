<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC049 scoped cancellation: cancel only an unsent, actor-owned notification.
 * Uses UC058's canonical outbox cancellation; no SMTP/retry or new queue.
 */
final class Uc049QaCancellationService
{
    public function __construct(
        private Uc049QaDeliveryStatusService $reader,
        private NotificationOutboxDeliveryService $delivery,
        private SifAuditEventRepository $audit,
        private string $scope = 'DEV_QA_REDIRECT_ONLY'
    ) {
    }

    public function cancel(\PDO $db, array $actor, string $commandId): array
    {
        $definition = Uc049InvoiceMailScope::definition($this->scope);
        Uc049InvoiceMailScope::assertEnvironment($this->scope);
        Uc049InvoiceMailScope::assertOperator($actor);
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('UC049 cancellation requires autocommit');
        }
        // This signed, actor-bound check reads the original outbox command and
        // requires the same actor hash, scoped template and frozen payload.
        $status = $this->reader->read($db, $actor, $commandId);
        if (($status['recipient_scope'] ?? null) !== $this->scope
            || ($status['real_recipient_authorized'] ?? null)
                !== ($this->scope === 'CONFIRMED_FISCAL_CONTACT')) {
            throw SifException::conflict('UC049 cancellation reader scope differs');
        }
        $current = $status['status'] ?? null;
        if ($current === 'AMBIGUOUS_REVIEW' || $current === 'SENT') {
            throw SifException::conflict('UC049 cannot cancel an attempted SMTP send');
        }
        if ($current === 'FAILED_REVIEW') {
            throw SifException::conflict('UC049 failed send requires separate reconciliation');
        }
        if (!in_array($current, ['PENDING', 'CANCELLED'], true)) {
            throw SifException::conflict('UC049 notification state cannot be cancelled');
        }
        $uuid = $status['uuid_notification'];
        $reason = $this->scope === 'CONFIRMED_FISCAL_CONTACT'
            ? 'UC049_FISCAL_OPERATOR_CANCEL' : 'UC049_QA_OPERATOR_CANCEL';
        $outcome = $this->delivery->cancelPending($db, $uuid, $reason);
        // A post-preview race may have started SMTP. Never call that cancelled.
        if (($outcome['status'] ?? null) !== 'CANCELLED'
            || ($outcome['cancelled'] ?? null) !== true) {
            throw SifException::conflict('UC049 notification became non-cancellable');
        }
        // Outbox cancellation is already durable. Audit it separately; a
        // failure to write this event is a 503, not a rollback claim. Recovery
        // is read-only via the matching scoped status route and cannot re-send.
        try {
            $this->audit->append($db, [
                'request_id' => $actor['request_id'],
                'correlation_id' => $definition['key_prefix'] . $commandId,
                'action' => $this->scope === 'CONFIRMED_FISCAL_CONTACT'
                    ? 'UC049_FISCAL_CONTACT_CANCEL' : 'UC049_DEV_QA_CANCEL',
                'result' => ($outcome['idempotency_reused'] ?? false) ? 'REUSED' : 'SUCCEEDED',
                'resource_type' => 'NOTIFICATION',
                'resource_id' => $uuid,
                'source_environment' => strtoupper(trim((string) getenv('SIF_ENV'))),
                'source_channel' => 'INTERNAL_API',
                'actor_type' => 'INTERNAL_USER',
                'actor_id' => $actor['actor_id'],
                'actor_role' => $actor['invoice_issue_role'],
                'reason_code' => $reason,
                'after_snapshot' => [
                    'uuid_notification' => $uuid,
                    'status' => 'CANCELLED',
                    'command_id' => $commandId,
                ],
            ]);
        } catch (\Throwable) {
            throw SifException::unavailable(
                'UC049 cancelled in outbox, but supplementary audit acknowledgement unavailable'
            );
        }
        return [
            'ok' => true,
            'status' => 'CANCELLED',
            'uuid_notification' => $uuid,
            'idempotency_reused' => (bool) ($outcome['idempotency_reused'] ?? false),
            'recipient_scope' => $this->scope,
            'real_recipient_authorized' => $this->scope === 'CONFIRMED_FISCAL_CONTACT',
        ];
    }
}
