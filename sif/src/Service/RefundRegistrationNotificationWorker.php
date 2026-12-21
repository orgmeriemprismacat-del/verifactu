<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Dedicated consumer: never claims another UC's template or writes money. */
final class RefundRegistrationNotificationWorker
{
    public function __construct(
        private NotificationOutboxDeliveryService $delivery,
        private RefundRegistrationNotificationComposer|PendingRefundIncidentNotice $composer,
        private ?NotificationMailTransportInterface $transport = null
    ) {
    }

    public function runBatch(\PDO $db, int $limit = 25, bool $sendReal = false): array
    {
        $this->assertBoundary($db, $sendReal);
        if ($limit < 1 || $limit > 100) throw new \InvalidArgumentException('Refund notice batch limit is invalid');
        $active = $this->composer instanceof PendingRefundIncidentNotice && !$this->composer->management
            ? " AND EXISTS (SELECT 1 FROM pending_refund_case c
                    WHERE c.case_id=notification_outbox.CORRELATION_ID AND c.state='REVIEW'
                    AND c.version=JSON_EXTRACT(notification_outbox.PAYLOAD_JSON,'$.version'))"
            : '';
        $rows = RefundRegistrationSql::rows($db,
            "SELECT UUID_NOTIFICATION FROM notification_outbox
             WHERE TEMPLATE_CODE = ? AND TEMPLATE_VERSION = ? AND STATUS = 'PENDING'
               AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= ?)
             $active ORDER BY ID ASC LIMIT " . $limit,
            [$this->template(), $this->version(), $this->nowMadrid()]);
        $result = [];
        foreach ($rows as $row) $result[] = $this->processOne($db, (string) ($row['UUID_NOTIFICATION'] ?? ''), $sendReal);
        return $result;
    }

    public function processOne(\PDO $db, string $uuid, bool $sendReal = false): array
    {
        $this->assertBoundary($db, $sendReal);
        $row = $this->row($db, $uuid);
        if ($row === null) return $this->result($uuid, 'NOT_FOUND');
        if (!$this->owns($row)) return $this->result($uuid, 'UNSUPPORTED_TEMPLATE_REVIEW');
        if (($row['STATUS'] ?? null) !== 'PENDING') return $this->result($uuid, (string) $row['STATUS']);
        if (($row['NEXT_ATTEMPT_AT'] ?? '') !== '' && $row['NEXT_ATTEMPT_AT'] !== null
            && $row['NEXT_ATTEMPT_AT'] > $this->nowMadrid()) return $this->result($uuid, 'NOT_DUE');

        try {
            $prepared = $this->composer->prepare($db, $row);
        } catch (\Throwable) {
            // No claim/no SMTP: fixing contact/evidence permits a later review.
            // Do not persist potentially sensitive exception messages.
            return $this->result($uuid, 'REVIEW_REQUIRED', 'PRE_SEND_SOURCE_UNAVAILABLE');
        }
        if (!$sendReal) return $this->result($uuid, 'READY', 'DRY_RUN_NO_CLAIM');

        // Canonical delivery owner commits SENDING before any network effect.
        $claim = $this->composer instanceof PendingRefundIncidentNotice
            ? $this->delivery->claim($db,$uuid,'SMTP',$row['RECIPIENT_HASH'],$this->template())
            : $this->delivery->claim($db, $uuid);
        if (($claim['should_send'] ?? null) !== true) return $this->result($uuid, (string) ($claim['reason'] ?? 'REVIEW_REQUIRED'));
        $attempt = (string) $claim['uuid_delivery_attempt'];
        try {
            $current = $this->row($db, $uuid);
            if ($current === null || ($current['STATUS'] ?? null) !== 'SENDING') {
                return $this->result($uuid, 'REVIEW_REQUIRED', 'POSTCLAIM_STATUS_CHANGED');
            }
            foreach (['IDEMPOTENCY_KEY', 'TEMPLATE_CODE', 'TEMPLATE_VERSION', 'RECIPIENT_TYPE',
                'RECIPIENT_HASH', 'UUID_FACTURA', 'UUID_PAYMENT', 'CORRELATION_ID'] as $field) {
                if (($row[$field] ?? null) !== ($current[$field] ?? null)) {
                    throw SifException::conflict('Claimed refund notification changed');
                }
            }
            if (!$this->sameJson((string) $row['PAYLOAD_JSON'], (string) $current['PAYLOAD_JSON'])) {
                throw SifException::conflict('Claimed refund notification payload changed');
            }
            $latest = $this->composer->prepare($db, $current);
            if ($latest !== $prepared) throw SifException::conflict('Refund notification source changed after claim');
        } catch (\Throwable) {
            $this->delivery->complete($db, $uuid, $attempt, false, null, 'PRE_SEND_CONFLICT');
            return $this->result($uuid, 'FAILED_PRE_SEND');
        }

        try {
            $providerRef = $this->transport->send($prepared, (string) $row['IDEMPOTENCY_KEY']);
            if (trim($providerRef)==='' || strlen($providerRef)>120 || preg_match('/[[:cntrl:]]/',$providerRef)) {
                return $this->result($uuid, 'AMBIGUOUS_REVIEW', 'SMTP_RECEIPT_INVALID');
            }
        } catch (\Throwable) {
            // Acceptance may have happened before timeout. Never auto-requeue.
            return $this->result($uuid, 'AMBIGUOUS_REVIEW', 'SMTP_OUTCOME_UNKNOWN');
        }
        try {
            $completed = $this->delivery->complete($db, $uuid, $attempt, true, $providerRef);
            return ['uuid_notification' => $uuid, 'status' => $completed['status'], 'sent' => true];
        } catch (\Throwable) {
            return $this->result($uuid, 'ACCEPTED_UNRECORDED_REVIEW', 'SMTP_ACCEPTED_PERSISTENCE_UNKNOWN');
        }
    }

    /** These recovery paths reuse the existing audited delivery services. */
    public function requeuePreSend(\PDO $db, string $uuid, string $operator, string $reason): array
    {
        $this->assertBoundary($db, false);
        $row = $this->ownedRow($db, $uuid);
        $this->composer->prepare($db, $row);
        return (new NotificationPreSendRetryService())->requeue($db, $uuid, $operator, $reason);
    }

    public function reconcileAccepted(\PDO $db, string $uuid, string $attempt, string $operator, string $providerRef, string $evidenceRef): array
    {
        $this->assertBoundary($db, false);
        $this->ownedRow($db, $uuid);
        return (new NotificationManualAcceptanceReconciliationService())
            ->markAccepted($db, $uuid, $attempt, $operator, $providerRef, $evidenceRef);
    }

    private function assertBoundary(\PDO $db, bool $sendReal): void
    {
        if ($db->inTransaction()) throw new \LogicException('Refund notification delivery requires committed business state');
        if ($sendReal && $this->transport === null) throw new \LogicException('Refund notification transport is not configured');
    }

    private function row(\PDO $db, string $uuid): ?array
    {
        if (!RefundRegistrationNotificationService::validUuid($uuid)) throw new \InvalidArgumentException('Invalid refund notification UUID');
        return RefundRegistrationSql::one($db, 'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?', [$uuid]);
    }

    private function ownedRow(\PDO $db, string $uuid): array
    {
        $row = $this->row($db, $uuid);
        if ($row === null || !$this->owns($row)) throw SifException::conflict('Refund notification scope required');
        return $row;
    }

    private function template(): string
    {
        return $this->composer instanceof PendingRefundIncidentNotice
            ? ($this->composer->management ? PendingRefundIncidentNotice::MANAGEMENT : PendingRefundIncidentNotice::TEMPLATE) : RefundRegistrationNotificationService::TEMPLATE;
    }

    private function version(): string
    {
        return $this->composer instanceof PendingRefundIncidentNotice
            ? PendingRefundIncidentNotice::VERSION : RefundRegistrationNotificationService::VERSION;
    }

    private function owns(array $row): bool
    {
        return ($row['TEMPLATE_CODE'] ?? null) === $this->template()
            && ($row['TEMPLATE_VERSION'] ?? null) === $this->version();
    }

    private function sameJson(string $a, string $b): bool
    {
        try {
            $a = json_decode($a, true, 32, JSON_THROW_ON_ERROR);
            $b = json_decode($b, true, 32, JSON_THROW_ON_ERROR);
            return is_array($a) && is_array($b) && hash_equals(
                (new PayloadIdempotencyValidator())->calculateHash($a),
                (new PayloadIdempotencyValidator())->calculateHash($b));
        } catch (\Throwable) {
            return false;
        }
    }

    private function result(string $uuid, string $status, ?string $reason = null): array
    {
        $result = ['uuid_notification' => $uuid, 'status' => $status, 'sent' => false];
        if ($reason !== null) $result['reason'] = $reason;
        return $result;
    }

    private function nowMadrid(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u');
    }
}

