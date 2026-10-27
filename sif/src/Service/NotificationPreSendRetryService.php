<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Audited, operator-requested retry ONLY for a failure proven to have
 * happened before any SMTP invocation. SENDING / timeouts / unknown outcomes
 * are deliberately irreversible here; provider acceptance must be reconciled.
 */
final class NotificationPreSendRetryService
{
    public function requeue(\PDO $db, string $uuid, string $operator, string $reason): array
    {
        $operator = trim($operator);
        $reason = strtoupper(trim($reason));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $uuid) !== 1
            || preg_match('/^[A-Za-z0-9._@-]{3,80}$/D', $operator) !== 1
            || preg_match('/^[A-Z0-9._:-]{4,80}$/D', $reason) !== 1) {
            throw new \InvalidArgumentException('Invalid manual notification retry authorization');
        }
        if ($db->inTransaction()) {
            throw new \LogicException('Manual notification retry owns its transaction');
        }
        // A failed BEGIN may still have opened a transaction on a broken PDO.
        // Never run FOR UPDATE or mutate the outbox without an acknowledged BEGIN.
        try {
            if (!$db->beginTransaction()) {
                throw new \RuntimeException('Manual pre-SMTP retry BEGIN not acknowledged');
            }
        } catch (\Throwable $beginError) {
            try {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (\Throwable) {
                // Discard this connection; it may still contain an open transaction.
            }
            throw new \RuntimeException('Manual pre-SMTP retry BEGIN uncertain; inspect original outbox state', 0, $beginError);
        }
        $commitAttempted = false;
        try {
            $lock = $db->prepare(
                'SELECT STATUS FROM notification_outbox
                 WHERE UUID_NOTIFICATION = ? FOR UPDATE'
            );
            if (!$lock->execute([$uuid])) {
                throw new \RuntimeException('Notification retry status lookup failed');
            }
            $status = $lock->fetchColumn();
            if ($status !== 'FAILED') {
                throw new \RuntimeException('Only a definitively failed pre-SMTP notice may be requeued');
            }
            $attempt = $db->prepare(
                'SELECT UUID_DELIVERY_ATTEMPT, STATUS, ERROR_CODE FROM notification_delivery_attempt
                 WHERE UUID_NOTIFICATION = ? ORDER BY ATTEMPT_NO DESC LIMIT 1 FOR UPDATE'
            );
            if (!$attempt->execute([$uuid])) {
                throw new \RuntimeException('Notification retry latest-attempt lookup failed');
            }
            $latest = $attempt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($latest) || $latest['STATUS'] !== 'FAILED'
                || $latest['ERROR_CODE'] !== 'PRE_SEND_CONFLICT') {
                throw new \RuntimeException('Transport outcome was not proven pre-SMTP');
            }
            // Do not trust only the latest attempt if a prior provider
            // acceptance or an ambiguous SMTP attempt exists in history.
            $unsafe = $db->prepare(
                "SELECT COUNT(*) FROM notification_delivery_attempt
                 WHERE UUID_NOTIFICATION = ?
                   AND (STATUS <> 'FAILED'
                        OR ERROR_CODE <> 'PRE_SEND_CONFLICT'
                        OR ERROR_CODE IS NULL)"
            );
            if (!$unsafe->execute([$uuid])) {
                throw new \RuntimeException('Notification retry history query failed');
            }
            // PDO::fetchColumn() returns false on failure. Casting false to
            // int would turn an unverified history into a falsely safe zero.
            $unsafeCount = $unsafe->fetchColumn();
            if ($unsafeCount !== 0 && $unsafeCount !== '0') {
                throw new \RuntimeException(
                    'Notification history has prior sending or non-pre-SMTP outcomes'
                );
            }
            $audit = $db->prepare(
                "UPDATE notification_delivery_attempt
                 SET ERROR_DETAIL = CONCAT(
                    COALESCE(ERROR_DETAIL, ''),
                    '\\nMANUAL_PRE_SEND_RETRY:', ?, ':', ?, ':',
                    DATE_FORMAT(CURRENT_TIMESTAMP(6), '%Y%m%d%H%i%s')
                 ) WHERE UUID_DELIVERY_ATTEMPT = ?"
            );
            // A silent UPDATE failure must never reset FAILED to PENDING
            // without persisting the operator, reason and audit timestamp.
            if (!$audit->execute([$operator, $reason, $latest['UUID_DELIVERY_ATTEMPT']])
                || $audit->rowCount() !== 1) {
                throw new \RuntimeException('Notification retry audit was not persisted');
            }
            $reset = $db->prepare(
                "UPDATE notification_outbox
                 SET STATUS = 'PENDING', NEXT_ATTEMPT_AT = NULL
                 WHERE UUID_NOTIFICATION = ? AND STATUS = 'FAILED'"
            );
            if (!$reset->execute([$uuid]) || $reset->rowCount() !== 1) {
                throw new \RuntimeException('Notification retry lost its ownership');
            }
            // A false/throw COMMIT may already have committed in MySQL.
            // Do not return success without an acknowledged commit.
            $commitAttempted = true;
            if (!$db->commit()) {
                throw new \RuntimeException('Manual pre-SMTP retry COMMIT not acknowledged');
            }
            return ['uuid_notification' => $uuid, 'status' => 'PENDING', 'requeued' => true];
        } catch (\Throwable $error) {
            try {
                if ($db->inTransaction() && !$db->rollBack()) {
                    throw new \RuntimeException('Manual pre-SMTP retry rollback not acknowledged');
                }
            } catch (\Throwable) {
                throw new \RuntimeException('Manual pre-SMTP retry transaction uncertain; discard PDO and inspect original outbox', 0, $error);
            }
            if ($commitAttempted) {
                throw new \RuntimeException('Manual pre-SMTP retry COMMIT ambiguous; inspect original outbox before any new action', 0, $error);
            }
            throw $error;
        }
    }
}
