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
        if (!preg_match('/^[0-9a-f-]{36}$/iD', $uuid)
            || preg_match('/^[A-Za-z0-9._@-]{3,80}$/D', $operator) !== 1
            || preg_match('/^[A-Z0-9._:-]{4,80}$/D', $reason) !== 1) {
            throw new \InvalidArgumentException('Invalid manual notification retry authorization');
        }
        if ($db->inTransaction()) {
            throw new \LogicException('Manual notification retry owns its transaction');
        }
        $db->beginTransaction();
        try {
            $lock = $db->prepare(
                'SELECT STATUS FROM notification_outbox
                 WHERE UUID_NOTIFICATION = ? FOR UPDATE'
            );
            $lock->execute([$uuid]);
            $status = $lock->fetchColumn();
            if ($status !== 'FAILED') {
                throw new \RuntimeException('Only a definitively failed pre-SMTP notice may be requeued');
            }
            $attempt = $db->prepare(
                'SELECT UUID_DELIVERY_ATTEMPT, STATUS, ERROR_CODE FROM notification_delivery_attempt
                 WHERE UUID_NOTIFICATION = ? ORDER BY ATTEMPT_NO DESC LIMIT 1 FOR UPDATE'
            );
            $attempt->execute([$uuid]);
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
            $unsafe->execute([$uuid]);
            if ((int) $unsafe->fetchColumn() !== 0) {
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
            $audit->execute([$operator, $reason, $latest['UUID_DELIVERY_ATTEMPT']]);
            $reset = $db->prepare(
                "UPDATE notification_outbox
                 SET STATUS = 'PENDING', NEXT_ATTEMPT_AT = NULL
                 WHERE UUID_NOTIFICATION = ? AND STATUS = 'FAILED'"
            );
            $reset->execute([$uuid]);
            if ($reset->rowCount() !== 1) {
                throw new \RuntimeException('Notification retry lost its ownership');
            }
            $db->commit();
            return ['uuid_notification' => $uuid, 'status' => 'PENDING', 'requeued' => true];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }
}
