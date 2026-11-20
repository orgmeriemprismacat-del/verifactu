<?php
declare(strict_types=1);

/**
 * QA receipts are NOT real student/Secretary deliveries and must NEVER
 * qualify for the WEB correu_pendent_inici=1 projection.
 */
final class IntranetPendingNoticeQaDeliveryPolicy
{
    public static function claim(array $row, string $audience): array
    {
        self::audience($audience);
        $status = $audience === 'STUDENT' ? 'student_status' : 'secretaria_status';
        $attempts = $audience === 'STUDENT' ? 'student_attempts' : 'secretaria_attempts';
        $expected = $audience === 'STUDENT' ? 'QUEUED' : 'QA_QUEUED';
        if (($row[$status] ?? null) !== $expected
            || ($row[$attempts] ?? null) !== 0
            || ($audience === 'SECRETARIA' && ($row['student_status'] ?? null) !== 'QA_SENT')) {
            throw new RuntimeException('INTRA_QA_NOTICE_NOT_CLAIMABLE', 409);
        }
        $row[$status] = $audience === 'STUDENT' ? 'CLAIMED' : 'QA_CLAIMED';
        $row[$attempts] = 1;
        return $row;
    }

    public static function complete(array $row, string $audience, bool $accepted): array
    {
        self::audience($audience);
        $status = $audience === 'STUDENT' ? 'student_status' : 'secretaria_status';
        $attempts = $audience === 'STUDENT' ? 'student_attempts' : 'secretaria_attempts';
        $claimed = $audience === 'STUDENT' ? 'CLAIMED' : 'QA_CLAIMED';
        if (($row[$status] ?? null) !== $claimed || ($row[$attempts] ?? null) !== 1) {
            throw new RuntimeException('INTRA_QA_NOTICE_COMPLETION_NOT_CLAIMED', 409);
        }
        $row[$status] = $accepted ? 'QA_SENT' : 'REVIEW';
        if ($audience === 'STUDENT' && $accepted
            && ($row['secretaria_status'] ?? null) === 'WAIT_STUDENT') {
            $row['secretaria_status'] = 'QA_QUEUED';
        }
        return $row;
    }

    public static function mayMarkWebNotified(array $row): bool
    {
        // No DEV QA acceptance can prove delivery to the actual student.
        return false;
    }

    private static function audience(string $value): void
    {
        if (!in_array($value, ['STUDENT','SECRETARIA'], true)) {
            throw new RuntimeException('INTRA_QA_NOTICE_AUDIENCE_INVALID', 422);
        }
    }
}
