<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * Conservative outbox delivery gate.
 *
 * A PENDING notification can be claimed once. If the process disappears while
 * the row is SENDING, the state is treated as ambiguous and is NOT retried
 * automatically. This deliberately prefers a manual reconciliation over a
 * duplicated external side effect.
 */
final class NotificationOutboxDeliveryService
{
    public function __construct(private UuidGenerator $uuids)
    {
    }

    public function claim(
        \PDO $db,
        string $uuidNotification,
        string $channel = 'SMTP',
        ?string $expectedRecipientHash = null,
        ?string $expectedTemplateCode = null,
        ?\Closure $courseCancellationGuard = null
    ): array {
        $uuidNotification = trim($uuidNotification);
        $channel = strtoupper(trim($channel));

        if ($uuidNotification === ''
            || strlen($uuidNotification) > 36
            || $channel === ''
            || strlen($channel) > 30
        ) {
            throw SifException::validation('Invalid notification delivery claim');
        }

        if ($db->inTransaction()) {
            throw new \LogicException('Notification delivery claim owns its transaction');
        }

        self::beginConfirmed($db);
        try {
            // UC-111: journal lock FIRST, followed by outbox row lock.
            // Lock ordering matches NoviceSecretaryDecisionJournalRepository.
            $preflight = $this->one(
                $db,
                'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, RECIPIENT_TYPE,
                        RECIPIENT_HASH, TEMPLATE_CODE, TEMPLATE_VERSION,
                        CORRELATION_ID, PAYLOAD_JSON
                 FROM notification_outbox
                 WHERE UUID_NOTIFICATION = ?',
                [$uuidNotification]
            );
            $uc111Gate = new NoviceSecretaryOutboxDeliveryGate();
            $requiresJournal = $preflight !== null && $uc111Gate->applies($preflight);
            // A previously journal-bound UC-111 notice cannot turn into an
            // unguarded generic email by modifying all visible markers.
            // This lookup is read-only and performed before outbox row locks.
            if ($preflight !== null && !$requiresJournal
                && $uc111Gate->hasJournalBinding($db, $uuidNotification)
            ) {
                throw SifException::conflict(
                    'UC-111 journal-owned notice has lost its guarded outbox markers.'
                );
            }
            if ($requiresJournal) {
                $uc111Gate->lockReady($db, $preflight);
            }

            $row = $this->one(
                $db,
                'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, RECIPIENT_TYPE,
                        RECIPIENT_HASH, STATUS, TEMPLATE_CODE, TEMPLATE_VERSION,
                        CORRELATION_ID, PAYLOAD_JSON, NEXT_ATTEMPT_AT
                 FROM notification_outbox
                 WHERE UUID_NOTIFICATION = ? FOR UPDATE',
                [$uuidNotification]
            );
            if ($row === null) {
                throw SifException::notFound('Notification outbox row not found');
            }
            // A row changed after the unlocked preflight cannot be claimed
            // with stale journal evidence or by changing its template/key.
            if ($requiresJournal || $uc111Gate->applies($row)) {
                if (!$requiresJournal) {
                    throw SifException::conflict('UC-111 delivery changed before journal preflight.');
                }
                foreach ([
                    'UUID_NOTIFICATION', 'IDEMPOTENCY_KEY', 'RECIPIENT_TYPE',
                    'RECIPIENT_HASH', 'TEMPLATE_CODE', 'TEMPLATE_VERSION',
                    'CORRELATION_ID', 'PAYLOAD_JSON',
                ] as $field) {
                    if ((string) ($preflight[$field] ?? '') !== (string) ($row[$field] ?? '')) {
                        throw SifException::conflict('UC-111 outbox mutated during delivery preflight.');
                    }
                }
            }

            if (CourseCancellationNoticeOutbox::guarded($row)
                && ($courseCancellationGuard===null || !($channel==='SMTP' || ($channel==='QA' && getenv('SIF_ENV')==='development')) || $expectedRecipientHash===null
                    || $expectedTemplateCode===null || $courseCancellationGuard($db,$row)!==true)) {
                throw SifException::conflict('CUR010 notice requires private edition delivery owner');
            }

            if ($expectedTemplateCode !== null
                && !hash_equals($expectedTemplateCode, (string) $row['TEMPLATE_CODE'])) {
                throw SifException::conflict('Notification template does not match delivery request');
            }
            $status = strtoupper((string) $row['STATUS']);
            if ($status === 'SENT') {
                self::commitConfirmed($db);

                return [
                    'should_send' => false,
                    'status' => 'SENT',
                    'reason' => 'ALREADY_SENT',
                    'uuid_notification' => $uuidNotification,
                ];
            }

            if ($status === 'SENDING') {
                self::commitConfirmed($db);

                return [
                    'should_send' => false,
                    'status' => 'SENDING',
                    'reason' => 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
                    'uuid_notification' => $uuidNotification,
                ];
            }

            if ($status === 'FAILED') {
                self::commitConfirmed($db);

                return [
                    'should_send' => false,
                    'status' => 'FAILED',
                    'reason' => 'FAILED_REQUIRES_REVIEW',
                    'uuid_notification' => $uuidNotification,
                ];
            }

            if ($status === 'CANCELLED') {
                self::commitConfirmed($db);

                return [
                    'should_send' => false,
                    'status' => 'CANCELLED',
                    'reason' => 'CANCELLED_OBSOLETE',
                    'uuid_notification' => $uuidNotification,
                ];
            }

            if ($status !== 'PENDING') {
                throw SifException::conflict(
                    'Notification cannot be claimed from current status'
                );
            }
            if ($expectedRecipientHash !== null
                && !hash_equals($expectedRecipientHash, (string) $row['RECIPIENT_HASH'])) {
                self::commitConfirmed($db);
                return [
                    'should_send' => false,
                    'status' => 'PENDING',
                    'reason' => 'RECIPIENT_MISMATCH_REQUIRES_REVIEW',
                    'uuid_notification' => $uuidNotification,
                ];
            }

            // The four historical UC-018 internal addresses are no longer
            // authorized, even when a caller presents their exact old hash.
            $giftAddresses = GiftHistoricalNotificationRecoveryService::addresses((string) $row['TEMPLATE_CODE']);
            if ($giftAddresses !== null) {
                $currentHash = hash('sha256', $giftAddresses[1]);
                if ($expectedRecipientHash === null || $expectedTemplateCode === null
                    || !hash_equals($currentHash, (string) $row['RECIPIENT_HASH'])
                    || !hash_equals($currentHash, $expectedRecipientHash)
                    || $row['RECIPIENT_TYPE'] !== 'EMAIL' || $channel !== 'SMTP') {
                    self::commitConfirmed($db);
                    return [
                        'should_send' => false,
                        'status' => 'PENDING',
                        'reason' => 'RECIPIENT_MISMATCH_REQUIRES_REVIEW',
                        'uuid_notification' => $uuidNotification,
                    ];
                }
                if (str_ends_with((string) $row['IDEMPOTENCY_KEY'], '|RCPT2')) {
                    $repository = new \Prisma\Sif\Repository\NotificationOutboxRepository($this->uuids);
                    $original = $repository->findByIdempotencyKey(
                        $db, substr((string) $row['IDEMPOTENCY_KEY'], 0, -6)
                    );
                    if ($original === null) {
                        throw SifException::conflict('Historical replacement original missing');
                    }
                    $resolved = (new GiftHistoricalNotificationRecoveryService(
                        $repository, new \Prisma\Sif\Repository\SifAuditEventRepository()
                    ))->replacementForReplay($db, $original);
                    if ($resolved['uuid_notification'] !== $uuidNotification
                        || $resolved['status'] !== 'PENDING') {
                        throw SifException::conflict('Historical replacement delivery identity mismatch');
                    }
                }
            }

            $nextAttemptAt = trim((string) ($row['NEXT_ATTEMPT_AT'] ?? ''));
            if ($nextAttemptAt !== ''
                && $nextAttemptAt > (new \DateTimeImmutable(
                    'now',
                    new \DateTimeZone('Europe/Madrid')
                ))->format('Y-m-d H:i:s.u')
            ) {
                self::commitConfirmed($db);

                return [
                    'should_send' => false,
                    'status' => 'PENDING',
                    'reason' => 'NOT_DUE_YET',
                    'uuid_notification' => $uuidNotification,
                ];
            }

            $attemptNo = (int) $this->scalar(
                $db,
                'SELECT COALESCE(MAX(ATTEMPT_NO), 0) + 1
                 FROM notification_delivery_attempt
                 WHERE UUID_NOTIFICATION = ?',
                [$uuidNotification]
            );
            $uuidAttempt = $this->uuids->generate();

            $this->execute(
                $db,
                'INSERT INTO notification_delivery_attempt
                 (UUID_DELIVERY_ATTEMPT, UUID_NOTIFICATION, ATTEMPT_NO, CHANNEL,
                  STATUS, STARTED_AT)
                 VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP(6))',
                [
                    $uuidAttempt,
                    $uuidNotification,
                    $attemptNo,
                    $channel,
                    'SENDING',
                ]
            );
            $this->execute(
                $db,
                "UPDATE notification_outbox
                 SET STATUS = 'SENDING'
                 WHERE UUID_NOTIFICATION = ? AND STATUS = 'PENDING'",
                [$uuidNotification]
            );

            self::commitConfirmed($db);

            return [
                'should_send' => true,
                'status' => 'SENDING',
                'reason' => 'CLAIMED',
                'uuid_notification' => $uuidNotification,
                'uuid_delivery_attempt' => $uuidAttempt,
                'attempt_no' => $attemptNo,
                'template_code' => (string) $row['TEMPLATE_CODE'],
                'template_version' => (string) $row['TEMPLATE_VERSION'],
            ];
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    public function cancelPending(
        \PDO $db,
        string $uuidNotification,
        string $reason
    ): array {
        $uuidNotification = trim($uuidNotification);
        $reason = strtoupper(trim($reason));

        if ($uuidNotification === ''
            || strlen($uuidNotification) > 36
            || $reason === ''
            || strlen($reason) > 120
            || preg_match('/^[A-Z0-9._:-]+$/D', $reason) !== 1
        ) {
            throw SifException::validation(
                'Invalid notification cancellation'
            );
        }

        if ($db->inTransaction()) {
            throw new \LogicException(
                'Notification cancellation owns its transaction'
            );
        }

        self::beginConfirmed($db);
        try {
            $row = $this->one(
                $db,
                'SELECT STATUS, CANCEL_REASON
                 FROM notification_outbox
                 WHERE UUID_NOTIFICATION = ? FOR UPDATE',
                [$uuidNotification]
            );
            if ($row === null) {
                throw SifException::notFound(
                    'Notification outbox row not found'
                );
            }

            $status = strtoupper((string) $row['STATUS']);

            if ($status === 'CANCELLED') {
                $storedReason = strtoupper(trim((string) (
                    $row['CANCEL_REASON'] ?? ''
                )));
                if ($storedReason !== '' && $storedReason !== $reason) {
                    throw SifException::conflict(
                        'Notification was cancelled for a different reason'
                    );
                }

                self::commitConfirmed($db);

                return [
                    'cancelled' => true,
                    'status' => 'CANCELLED',
                    'reason' => $storedReason !== ''
                        ? $storedReason
                        : $reason,
                    'idempotency_reused' => true,
                    'uuid_notification' => $uuidNotification,
                ];
            }

            if ($status === 'SENT') {
                self::commitConfirmed($db);

                return [
                    'cancelled' => false,
                    'status' => 'SENT',
                    'reason' => 'ALREADY_SENT',
                    'idempotency_reused' => true,
                    'uuid_notification' => $uuidNotification,
                ];
            }

            if ($status === 'SENDING') {
                self::commitConfirmed($db);

                return [
                    'cancelled' => false,
                    'status' => 'SENDING',
                    'reason' => 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
                    'idempotency_reused' => true,
                    'uuid_notification' => $uuidNotification,
                ];
            }

            if ($status !== 'PENDING') {
                self::commitConfirmed($db);

                return [
                    'cancelled' => false,
                    'status' => $status,
                    'reason' => 'NOT_PENDING',
                    'idempotency_reused' => true,
                    'uuid_notification' => $uuidNotification,
                ];
            }

            $this->execute(
                $db,
                "UPDATE notification_outbox
                 SET STATUS = 'CANCELLED',
                     CANCELLED_AT = CURRENT_TIMESTAMP(6),
                     CANCEL_REASON = ?,
                     NEXT_ATTEMPT_AT = NULL
                 WHERE UUID_NOTIFICATION = ?
                   AND STATUS = 'PENDING'",
                [$reason, $uuidNotification]
            );

            self::commitConfirmed($db);

            return [
                'cancelled' => true,
                'status' => 'CANCELLED',
                'reason' => $reason,
                'idempotency_reused' => false,
                'uuid_notification' => $uuidNotification,
            ];
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    public function complete(
        \PDO $db,
        string $uuidNotification,
        string $uuidAttempt,
        bool $accepted,
        ?string $providerRef = null,
        ?string $errorCode = null,
        ?\Closure $courseCancellationGuard = null
    ): array {
        $uuidNotification = trim($uuidNotification);
        $uuidAttempt = trim($uuidAttempt);
        $providerRef = $this->optional($providerRef, 120);
        $errorCode = $this->optional($errorCode, 80);

        if ($uuidNotification === '' || $uuidAttempt === '') {
            throw SifException::validation('Invalid notification delivery completion');
        }

        if ($db->inTransaction()) {
            throw new \LogicException('Notification delivery completion owns its transaction');
        }

        self::beginConfirmed($db);
        try {
            $outbox = $this->one(
                $db,
                'SELECT STATUS, UUID_NOTIFICATION, IDEMPOTENCY_KEY, TEMPLATE_CODE, TEMPLATE_VERSION, RECIPIENT_HASH, CORRELATION_ID, PAYLOAD_JSON FROM notification_outbox
                 WHERE UUID_NOTIFICATION = ? FOR UPDATE',
                [$uuidNotification]
            );
            $attempt = $this->one(
                $db,
                'SELECT STATUS, CHANNEL FROM notification_delivery_attempt
                 WHERE UUID_DELIVERY_ATTEMPT = ?
                   AND UUID_NOTIFICATION = ?
                 FOR UPDATE',
                [$uuidAttempt, $uuidNotification]
            );

            if ($outbox === null || $attempt === null) {
                throw SifException::notFound('Notification delivery claim not found');
            }

            if (CourseCancellationNoticeOutbox::guarded($outbox)
                && ($courseCancellationGuard===null || !(($attempt['CHANNEL']??null)==='SMTP' && (!$accepted || $providerRef!==null)
                    || ($attempt['CHANNEL']??null)==='QA' && getenv('SIF_ENV')==='development' && $providerRef===null) || $courseCancellationGuard($db,$outbox)!==true)) {
                throw SifException::conflict('CUR010 notice completion requires private edition delivery owner');
            }

            $outboxStatus = strtoupper((string) $outbox['STATUS']);
            $attemptStatus = strtoupper((string) $attempt['STATUS']);

            if ($outboxStatus === 'SENT' && $attemptStatus === 'SENT') {
                self::commitConfirmed($db);

                return [
                    'uuid_notification' => $uuidNotification,
                    'status' => 'SENT',
                    'idempotency_reused' => true,
                ];
            }

            if ($outboxStatus !== 'SENDING' || $attemptStatus !== 'SENDING') {
                throw SifException::conflict(
                    'Notification delivery completion does not match active claim'
                );
            }

            $finalStatus = $accepted ? 'SENT' : 'FAILED';
            $finalErrorCode = $accepted
                ? null
                : ($errorCode ?? 'SMTP_SEND_FAILED');

            $this->execute(
                $db,
                'UPDATE notification_delivery_attempt
                 SET STATUS = ?, PROVIDER_REF = ?, ERROR_CODE = ?,
                     FINISHED_AT = CURRENT_TIMESTAMP(6)
                 WHERE UUID_DELIVERY_ATTEMPT = ?
                   AND UUID_NOTIFICATION = ?',
                [
                    $finalStatus,
                    $providerRef,
                    $finalErrorCode,
                    $uuidAttempt,
                    $uuidNotification,
                ]
            );

            if ($accepted) {
                $this->execute(
                    $db,
                    "UPDATE notification_outbox
                     SET STATUS = 'SENT', SENT_AT = CURRENT_TIMESTAMP(6),
                         NEXT_ATTEMPT_AT = NULL
                     WHERE UUID_NOTIFICATION = ?",
                    [$uuidNotification]
                );
            } else {
                $this->execute(
                    $db,
                    "UPDATE notification_outbox
                     SET STATUS = 'FAILED', NEXT_ATTEMPT_AT = NULL
                     WHERE UUID_NOTIFICATION = ?",
                    [$uuidNotification]
                );
            }

            self::commitConfirmed($db);

            return [
                'uuid_notification' => $uuidNotification,
                'status' => $finalStatus,
                'idempotency_reused' => false,
            ];
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Every delivery stage owns a distinct transaction. A failed BEGIN
     * cannot be treated as an open transaction or a deliverable claim.
     */
    private static function beginConfirmed(\PDO $db): void
    {
        try {
            if (!$db->beginTransaction()) {
                throw new \RuntimeException('Notification transaction BEGIN not acknowledged');
            }
        } catch (\Throwable) {
            // A failed BEGIN may still leave an open transaction on this PDO.
            // Close it best-effort; never let a later request COMMIT it.
            try {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (\Throwable) {
                // Treat as unsafe connection; the caller must discard it.
            }
            // No SMTP has been attempted by this transaction owner.
            throw SifException::unavailable(
                'Notification outbox BEGIN uncertain; do not dispatch delivery'
            );
        }
    }

    /**
     * A false/throw COMMIT may already have committed in MySQL. Never
     * return should_send=true or SENT from an unacknowledged transaction.
     * The existing catch may roll back a still-open transaction, but that
     * is not evidence that the prior COMMIT was unsuccessful.
     */
    private static function commitConfirmed(\PDO $db): void
    {
        try {
            if (!$db->commit()) {
                throw new \RuntimeException('Notification outbox COMMIT not acknowledged');
            }
        } catch (\Throwable) {
            throw SifException::unavailable(
                'Notification outbox COMMIT ambiguous; inspect original notification and attempt, no automatic SMTP retry'
            );
        }
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        if (!$statement instanceof \PDOStatement || !$statement->execute($params)) {
            // PDO::ERRMODE_SILENT must not turn a failed locking/read query
            // into a missing outbox row or a successful delivery state.
            throw new \RuntimeException('Notification outbox row query failed');
        }
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        if ($row === false
            && !in_array($statement->errorCode(), ['00000', '02000'], true)) {
            // An exhausted SELECT is legitimate; a silent fetch failure
            // is not permission to claim/cancel/complete a missing row.
            throw new \RuntimeException('Notification outbox row fetch failed');
        }

        return is_array($row) ? $row : null;
    }

    private function scalar(\PDO $db, string $sql, array $params): mixed
    {
        $statement = $db->prepare($sql);
        if (!$statement instanceof \PDOStatement || !$statement->execute($params)) {
            throw new \RuntimeException('Notification outbox scalar query failed');
        }

        // The only caller is COALESCE(MAX(ATTEMPT_NO), 0) + 1.
        // False/null are query failures, never a valid next attempt number.
        $result = $statement->fetchColumn();
        if ($result === false || $result === null
            || !(is_int($result) || (is_string($result)
                && preg_match('/^[1-9][0-9]*$/D', $result) === 1))
            || (int) $result < 1 || (int) $result > 2147483647
        ) {
            throw new \RuntimeException('Notification next delivery attempt is unavailable');
        }

        return $result;
    }

    private function execute(\PDO $db, string $sql, array $params): void
    {
        $statement = $db->prepare($sql);
        // All current callers INSERT one attempt or UPDATE one locked
        // notification/attempt. A zero-row race or silent SQL failure must
        // roll back, never return CLAIMED, CANCELLED, SENT or FAILED.
        if (!$statement instanceof \PDOStatement || !$statement->execute($params)
            || $statement->rowCount() !== 1) {
            throw new \RuntimeException('Notification outbox mutation not acknowledged');
        }
    }

    private function optional(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (strlen($value) > $maxLength) {
            throw SifException::validation('Notification delivery metadata too long');
        }

        return $value;
    }
}
