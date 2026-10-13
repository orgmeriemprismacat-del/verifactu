<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * All fiscal/payment mutations have ALREADY committed when this worker runs.
 * Never calls InvoiceService, PaymentService or Redsys. SMTP cannot roll back
 * or repeat the original CHARGE.
 *
 * A transport exception is AMBIGUOUS (possibly accepted before timeout).
 * Never automatically requeue SENDING, including after process death.
 */
final class PrivatePaymentNotificationWorker
{
    public function __construct(
        private NotificationOutboxDeliveryService $delivery,
        private NotificationMailComposer $composer,
        private ?NotificationMailTransportInterface $transport = null
    ) {
    }

    public function runBatch(
        \PDO $sif,
        \PDO $legacy,
        string $documentRoot,
        int $limit = 25,
        bool $sendReal = false
    ): array {
        if ($limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Notification batch limit must be 1..100');
        }
        $query = $sif->query(
            "SELECT UUID_NOTIFICATION FROM notification_outbox
             WHERE STATUS = 'PENDING'
               AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= CURRENT_TIMESTAMP(6))
             ORDER BY ID ASC LIMIT " . $limit
        );
        $results = [];
        foreach ($query->fetchAll(\PDO::FETCH_COLUMN) as $uuid) {
            $results[] = $this->processOne(
                $sif, $legacy, (string) $uuid, $documentRoot, $sendReal
            );
        }
        return $results;
    }

    public function processOne(
        \PDO $sif,
        \PDO $legacy,
        string $uuid,
        string $documentRoot,
        bool $sendReal = false
    ): array {
        if (!preg_match('/^[0-9a-f-]{36}$/iD', $uuid)) {
            throw new \InvalidArgumentException('Invalid notification UUID');
        }
        $statement = $sif->prepare(
            'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
        );
        $statement->execute([$uuid]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['uuid_notification' => $uuid, 'status' => 'NOT_FOUND'];
        }
        if ((string) $row['STATUS'] !== 'PENDING') {
            return ['uuid_notification' => $uuid, 'status' => (string) $row['STATUS'], 'sent' => false];
        }
        $next = (string) ($row['NEXT_ATTEMPT_AT'] ?? '');
        if ($next !== '' && $next > (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
                ->format('Y-m-d H:i:s.u')) {
            return ['uuid_notification' => $uuid, 'status' => 'NOT_DUE', 'sent' => false];
        }

        try {
            $prepared = $this->composer->prepare($sif, $legacy, $row, $documentRoot);
        } catch (\Throwable $error) {
            // No database effects; do not expose email, payload or credentials.
            return ['uuid_notification' => $uuid, 'status' => 'REVIEW_REQUIRED', 'sent' => false];
        }
        if ($prepared['ready'] !== true) {
            return ['uuid_notification' => $uuid, 'status' => (string) $prepared['reason'], 'sent' => false];
        }
        if (!$sendReal) {
            return ['uuid_notification' => $uuid, 'status' => 'SIMULATED_READY', 'sent' => false];
        }
        if ($this->transport === null) {
            throw new \LogicException('Real notification delivery has no configured transport');
        }

        // The SIF transaction commits BEFORE any network operation.
        $claim = $this->delivery->claim($sif, $uuid);
        if ($claim['should_send'] !== true) {
            return [
                'uuid_notification' => $uuid,
                'status' => (string) $claim['reason'],
                'sent' => false,
            ];
        }

        $attempt = (string) $claim['uuid_delivery_attempt'];
        // Pre-flight rendering was made on a read-only snapshot; a sender or
        // legacy email could have changed between preparation and claim.
        try {
            $latest = $this->composer->prepare($sif, $legacy, $row, $documentRoot);
            if ($latest['ready'] !== true
                || $latest['to'] !== $prepared['to']
                || $latest['subject'] !== $prepared['subject']
                || $latest['text'] !== $prepared['text']
            ) {
                throw new \RuntimeException('Notification changed after claim');
            }
        } catch (\Throwable $error) {
            // Definitive PRE-TRANSPORT error: no SMTP send occurred. It may be
            // manually reviewed and requeued, but is never retried on autopilot.
            $this->delivery->complete($sif, $uuid, $attempt, false, null, 'PRE_SEND_CONFLICT');
            return ['uuid_notification' => $uuid, 'status' => 'FAILED_PRE_SEND', 'sent' => false];
        }

        try {
            $providerRef = $this->transport->send(
                $prepared,
                (string) $row['IDEMPOTENCY_KEY']
            );
        } catch (\Throwable $error) {
            // Timeout or a crash following SMTP 250 is unknowable locally.
            // Keep SENDING for operator investigation: NEVER second send.
            return ['uuid_notification' => $uuid, 'status' => 'AMBIGUOUS_REVIEW', 'sent' => false];
        }

        try {
            $completed = $this->delivery->complete($sif, $uuid, $attempt, true, $providerRef);
            return [
                'uuid_notification' => $uuid,
                'status' => (string) $completed['status'],
                'sent' => true,
            ];
        } catch (\Throwable $error) {
            // SMTP may have accepted and DB acknowledgement failed.
            return ['uuid_notification' => $uuid, 'status' => 'ACCEPTED_UNRECORDED_REVIEW', 'sent' => true];
        }
    }
}
