<?php
declare(strict_types=1);

/**
 * Pure state transitions for the future private mail worker. Not connected to
 * SMTP yet. A claimed/ambiguous message is never automatically retried.
 */
final class IntranetPendingNoticeDeliveryPolicy
{
    public static function claim(array $row, string $audience): array
    {
        self::validateAudience($audience);
        $statusField = $audience === 'STUDENT' ? 'student_status' : 'secretaria_status';
        $attemptField = $audience === 'STUDENT' ? 'student_attempts' : 'secretaria_attempts';
        $status = $row[$statusField] ?? null;
        $attempts = $row[$attemptField] ?? null;
        if (!is_int($attempts) || $attempts < 0 || $attempts > 1
            || $status !== 'QUEUED' || $attempts !== 0
            || ($audience === 'SECRETARIA' && ($row['student_status'] ?? null) !== 'SENT')) {
            throw new RuntimeException('NOTICE_DELIVERY_NOT_CLAIMABLE', 409);
        }
        $row[$statusField] = 'CLAIMED';
        $row[$attemptField] = 1;
        return $row;
    }

    /**
     * Only a positive SMTP acceptance is SENT. A rejected, timed-out or
     * unknown attempt is REVIEW, even when a later retry might succeed.
     */
    public static function settle(array $row, string $audience, bool $accepted): array
    {
        self::validateAudience($audience);
        $statusField = $audience === 'STUDENT' ? 'student_status' : 'secretaria_status';
        $attemptField = $audience === 'STUDENT' ? 'student_attempts' : 'secretaria_attempts';
        if (($row[$statusField] ?? null) !== 'CLAIMED'
            || ($row[$attemptField] ?? null) !== 1) {
            throw new RuntimeException('NOTICE_DELIVERY_ACK_UNMATCHED', 409);
        }
        $row[$statusField] = $accepted ? 'SENT' : 'REVIEW';
        if ($audience === 'STUDENT' && $accepted
            && ($row['secretaria_status'] ?? null) === 'WAIT_STUDENT') {
            $row['secretaria_status'] = 'QUEUED';
        }
        return $row;
    }

    public static function mayMarkWebNotified(array $row): bool
    {
        // WEB marker is a postcommit projection only; a Secretariat-copy
        // failure must not make us resend an accepted student message.
        return ($row['student_status'] ?? null) === 'SENT'
            && ($row['student_attempts'] ?? null) === 1;
    }

    private static function validateAudience(string $audience): void
    {
        if (!in_array($audience, ['STUDENT','SECRETARIA'], true)) {
            throw new RuntimeException('NOTICE_DELIVERY_AUDIENCE_UNKNOWN', 422);
        }
    }
}
