<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC049 DEV QA: cancel only an unsent, actor-owned QA notification.
 * Uses UC058's canonical outbox cancellation; no SMTP/retry or new queue.
 */
final class Uc049QaCancellationService
{
    public function __construct(
        private Uc049QaDeliveryStatusService $reader,
        private NotificationOutboxDeliveryService $delivery,
        private SifAuditEventRepository $audit
    ) {
    }

    public function cancel(\PDO $db, array $actor, string $commandId): array
    {
        if (getenv('SIF_ENV') !== 'development') {
            throw SifException::unavailable('UC049 QA cancellation is DEV only');
        }
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('UC049 QA cancellation requires autocommit');
        }
        // This signed, actor-bound check reads the original outbox command and
        // requires the same actor hash, fixed QA template and frozen payload.
        $status = $this->reader->read($db, $actor, $commandId);
        $current = $status['status'] ?? null;
        if ($current === 'AMBIGUOUS_REVIEW' || $current === 'SENT') {
            throw SifException::conflict('UC049 cannot cancel an attempted SMTP send');
        }
        if ($current === 'FAILED_REVIEW') {
            throw SifException::conflict('UC049 failed send requires separate reconciliation');
        }
        if (!in_array($current, ['PENDING', 'CANCELLED'], true)) {
            throw SifException::conflict('UC049 QA notification state cannot be cancelled');
        }
        $uuid = $status['uuid_notification'];
        $outcome = $this->delivery->cancelPending($db, $uuid, 'UC049_QA_OPERATOR_CANCEL');
        // A post-preview race may have started SMTP. Never call that cancelled.
        if (($outcome['status'] ?? null) !== 'CANCELLED'
            || ($outcome['cancelled'] ?? null) !== true) {
            throw SifException::conflict('UC049 notification became non-cancellable');
        }
        // Outbox cancellation is already durable. Audit it separately; a
        // failure to write this event is a 503, not a rollback claim. Recovery
        // is read-only via uc049-status-dev.php and can never re-send it.
        try {
            $this->audit->append($db, [
                'request_id' => $actor['request_id'],
                'correlation_id' => 'UC049|DEV_QA|' . $commandId,
                'action' => 'UC049_DEV_QA_CANCEL',
                'result' => ($outcome['idempotency_reused'] ?? false) ? 'REUSED' : 'SUCCEEDED',
                'resource_type' => 'NOTIFICATION',
                'resource_id' => $uuid,
                'source_environment' => 'DEVELOPMENT',
                'source_channel' => 'INTERNAL_API',
                'actor_type' => 'INTERNAL_USER',
                'actor_id' => $actor['actor_id'],
                'actor_role' => $actor['invoice_scope_role'],
                'reason_code' => 'UC049_QA_OPERATOR_CANCEL',
                'after_snapshot' => [
                    'uuid_notification' => $uuid,
                    'status' => 'CANCELLED',
                    'command_id' => $commandId,
                ],
            ]);
        } catch (\Throwable) {
            throw SifException::unavailable(
                'UC049 QA cancelled in outbox, but supplementary audit acknowledgement unavailable'
            );
        }
        return [
            'ok' => true,
            'status' => 'CANCELLED',
            'uuid_notification' => $uuid,
            'idempotency_reused' => (bool) ($outcome['idempotency_reused'] ?? false),
            'recipient_scope' => 'DEV_QA_REDIRECT_ONLY',
            'real_recipient_authorized' => false,
        ];
    }
}
