<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * DEV-only recovery for denied-payment notifications with DEFINITIVE pre-SMTP
 * failures. No transport was invoked for PRE_SEND_CONFLICT, so these are not
 * ambiguous SMTP sends. Never retry SENDING, SENT, generic FAILED or mixed
 * delivery-attempt histories.
 *
 * A failed message is requeued only AFTER a successful read-only render of
 * the original signed bank refusal and its current recipient/link guards.
 * The normal notification worker still owns SMTP and the final pre/post-claim
 * consistency checks. Two automatic recoveries maximum (three attempts total).
 */
final class RedsysDeniedPaymentPreSendRecovery
{
    private const MAX_ATTEMPTS = 3;

    /** @return array{recovered:int,blocked:int,reason:string} */
    public function run(\PDO $sif, \PDO $web, int $limit = 20): array
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED') !== '1'
            || getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
            || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || !CourseLegacyNoticePolicy::validCutoff(
                (string) (getenv('SIF_COURSE_LEGACY_NOTICES_START_AT') ?: '')
            )
            || $limit < 1 || $limit > 20) {
            throw new \LogicException('Denied pre-send recovery requires approved DEV SMTP worker');
        }
        $name = $sif->query('SELECT DATABASE()');
        if (!$name instanceof \PDOStatement || $name->fetchColumn() !== 'sif_dev') {
            throw new \LogicException('Denied pre-send recovery requires sif_dev');
        }

        $codes = implode(', ', array_map(
            static fn (string $code): string => "'" . $code . "'",
            RedsysDeniedPaymentNoticePolicy::codes()
        ));
        $sql = "SELECT o.* FROM notification_outbox o
                WHERE o.STATUS = 'FAILED' AND o.TEMPLATE_CODE IN ($codes)
                  AND o.CREATED_AT >= ?
                  AND (SELECT COUNT(*) FROM notification_delivery_attempt a
                       WHERE a.UUID_NOTIFICATION = o.UUID_NOTIFICATION)
                       BETWEEN 1 AND " . (self::MAX_ATTEMPTS - 1) . "
                  AND NOT EXISTS (
                       SELECT 1 FROM notification_delivery_attempt a
                       WHERE a.UUID_NOTIFICATION = o.UUID_NOTIFICATION
                         AND (a.STATUS <> 'FAILED'
                              OR a.ERROR_CODE <> 'PRE_SEND_CONFLICT'
                              OR a.ERROR_CODE IS NULL))
                ORDER BY o.ID ASC LIMIT " . $limit;
        $query = $sif->prepare($sql);
        $cutoff = (string) getenv('SIF_COURSE_LEGACY_NOTICES_START_AT');
        if (!$query instanceof \PDOStatement || !$query->execute([$cutoff])) {
            throw new \RuntimeException('Denied pre-send recovery scan failed');
        }
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($query->errorCode(), [null, '00000', '02000'], true)) {
            throw new \RuntimeException('Denied pre-send recovery scan unavailable');
        }
        $result = ['recovered' => 0, 'blocked' => 0, 'reason' => 'NONE'];
        $composer = new NotificationMailComposer();
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $uuid = (string) ($row['UUID_NOTIFICATION'] ?? '');
            if (!PrivatePaymentNotificationWorker::validNotificationUuid($uuid)) {
                ++$result['blocked'];
                $result['reason'] = 'NOTIFICATION_IDENTITY_INVALID';
                continue;
            }

            // Source is validated anew before any requeue. Never "repair"
            // mismatched signatures, recipients, revoked links or paid orders.
            $draft = $row;
            $draft['STATUS'] = 'PENDING';
            try {
                $prepared = $composer->prepare($sif, $web, $draft, '');
                if (($prepared['ready'] ?? null) !== true) {
                    throw new \RuntimeException('Denied notice is not ready');
                }
            } catch (\Throwable $error) {
                ++$result['blocked'];
                $result['reason'] = self::failureCode($error);
                continue;
            }

            try {
                if (!$sif->beginTransaction()) {
                    throw new \RuntimeException('Denied recovery transaction unavailable');
                }
                $locked = $sif->prepare(
                    'SELECT * FROM notification_outbox
                     WHERE UUID_NOTIFICATION = ? FOR UPDATE'
                );
                if (!$locked instanceof \PDOStatement || !$locked->execute([$uuid])) {
                    throw new \RuntimeException('Denied recovery row lock failed');
                }
                $current = $locked->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($current) || ($current['STATUS'] ?? null) !== 'FAILED'
                    || !self::sameIdentity($row, $current)) {
                    throw new \RuntimeException('Denied recovery row changed');
                }
                $attemptQuery = $sif->prepare(
                    'SELECT ATTEMPT_NO, STATUS, ERROR_CODE
                     FROM notification_delivery_attempt
                     WHERE UUID_NOTIFICATION = ?
                     ORDER BY ATTEMPT_NO ASC LIMIT 3 FOR UPDATE'
                );
                if (!$attemptQuery instanceof \PDOStatement || !$attemptQuery->execute([$uuid])) {
                    throw new \RuntimeException('Denied recovery attempt lock failed');
                }
                $attempts = $attemptQuery->fetchAll(\PDO::FETCH_ASSOC);
                if (!is_array($attempts) || !self::safePreSendHistory($attempts)) {
                    throw new \RuntimeException('Denied recovery has ambiguous delivery evidence');
                }
                $update = $sif->prepare(
                    "UPDATE notification_outbox
                     SET STATUS = 'PENDING', NEXT_ATTEMPT_AT = NULL
                     WHERE UUID_NOTIFICATION = ? AND STATUS = 'FAILED'"
                );
                if (!$update instanceof \PDOStatement || !$update->execute([$uuid])
                    || $update->rowCount() !== 1 || !$sif->commit()) {
                    throw new \RuntimeException('Denied recovery requeue not committed');
                }
                ++$result['recovered'];
            } catch (\Throwable) {
                if ($sif->inTransaction()) $sif->rollBack();
                ++$result['blocked'];
                $result['reason'] = 'RECOVERY_CONCURRENCY_REVIEW';
            }
        }
        // Exhausted, mixed-history or still-invalid FAILED notices remain
        // visible in the cron heartbeat; an idle cron is not proof of delivery.
        $stuck = $sif->prepare(
            "SELECT COUNT(*) FROM notification_outbox o
             WHERE o.STATUS = 'FAILED' AND o.TEMPLATE_CODE IN ($codes)
               AND o.CREATED_AT >= ?"
        );
        if (!$stuck instanceof \PDOStatement || !$stuck->execute([$cutoff])) {
            throw new \RuntimeException('Denied failed-notification count unavailable');
        }
        $count = $stuck->fetchColumn();
        if ($count === false || !ctype_digit((string) $count)) {
            throw new \RuntimeException('Denied failed-notification count invalid');
        }
        $result['blocked'] = (int) $count;
        if ($result['blocked'] > 0 && $result['reason'] === 'NONE') {
            $result['reason'] = 'DENIED_FAILED_REQUIRES_REVIEW';
        }
        return $result;
    }

    /** Safe only when every attempt ended before ANY transport call. */
    public static function safePreSendHistory(array $attempts): bool
    {
        if ($attempts === [] || count($attempts) >= self::MAX_ATTEMPTS) return false;
        foreach ($attempts as $index => $attempt) {
            if (!is_array($attempt)
                || (int) ($attempt['ATTEMPT_NO'] ?? 0) !== $index + 1
                || ($attempt['STATUS'] ?? null) !== 'FAILED'
                || ($attempt['ERROR_CODE'] ?? null) !== 'PRE_SEND_CONFLICT') {
                return false;
            }
        }
        return true;
    }

    private static function sameIdentity(array $before, array $after): bool
    {
        foreach ([
            'UUID_NOTIFICATION', 'IDEMPOTENCY_KEY', 'TEMPLATE_CODE',
            'TEMPLATE_VERSION', 'RECIPIENT_TYPE', 'RECIPIENT_HASH',
            'UUID_FACTURA', 'UUID_PAYMENT', 'CORRELATION_ID', 'PAYLOAD_JSON',
        ] as $field) {
            if ((string) ($before[$field] ?? '') !== (string) ($after[$field] ?? '')) {
                return false;
            }
        }
        return true;
    }

    /** Never log raw exception messages, tokens, recipients or SQL. */
    public static function failureCode(\Throwable $error): string
    {
        $message = $error->getMessage();
        if (str_contains($message, 'Original checkout payment instructions unavailable')) {
            return 'PAY_PRIVATE_MAIL_TEMPLATE_MISSING';
        }
        if (str_contains($message, 'Original PAY transfer template lacks')) {
            return 'PAY_PRIVATE_MAIL_TEMPLATE_STALE';
        }
        if (str_contains($message, 'PAY gp2 access codec missing')
            || str_contains($message, 'PAY grouped token policy missing')
            || str_contains($message, 'PAY legacy grouped token encoder missing')) {
            return 'PAY_PRIVATE_ACCESS_CODEC_MISSING';
        }
        if (str_contains($message, 'WEB payment key missing or ambiguous')) {
            return 'WEB_PAYMENT_KEY_MISSING_OR_MULTIPLE';
        }
        if (str_contains($message, 'WEB payment key')) {
            return 'WEB_PAYMENT_KEY_UNAVAILABLE';
        }
        if (str_contains($message, 'requires verified web_dev')) {
            return 'WEB_RUNTIME_DATABASE_MISMATCH';
        }
        if (str_contains($message, 'WEB payer enrollment unavailable')) {
            return 'WEB_ENROLLMENT_LOOKUP_FAILED';
        }
        if (str_contains($message, 'Original course email cutoff not configured')) {
            return 'DENIED_MAIL_CUTOFF_INVALID';
        }
        if (str_contains($message, 'Notification changed after claim')
            || str_contains($message, 'Claimed notification changed before SMTP')) {
            return 'POSTCLAIM_CONTENT_MISMATCH';
        }
        if (str_contains($message, 'payment source-block lookup unavailable')) {
            return 'SOURCE_GUARD_UNAVAILABLE';
        }
        if (str_contains($message, 'no longer payable')
            || str_contains($message, 'Refused order no longer payable')
            || str_contains($message, 'payment link has been revoked')) {
            return 'RETRY_SOURCE_NOT_PAYABLE';
        }
        if (str_contains($message, 'Call to undefined method')
            || str_contains($message, 'Class "') || str_contains($message, 'Class \'')) {
            return 'PHP_RELEASE_MISMATCH';
        }
        if (str_contains($message, 'Denied-payment original bank evidence changed')
            || str_contains($message, 'Original signed course refusal has changed')
            || str_contains($message, 'Denied-payment') || str_contains($message, 'denial')) {
            return 'DENIED_BANK_OR_IDENTITY_REVIEW';
        }
        return 'PRE_SEND_CONFLICT_REVIEW';
    }
}
