<?php
declare(strict_types=1);

/**
 * Pure, fail-closed intent policy for one pending-course notification.
 *
 * No SMTP, no fiscal mutation, no WEB update and no untrusted recipient data.
 * The outbox stores only routing identity/hashes, never a checkout token or
 * a ready-to-send HTML body. A worker must re-read WEB before any send.
 */
final class IntranetPendingNoticeOutboxPolicy
{
    public static function plan(array $draft): array
    {
        $id = $draft['id_insc'] ?? null;
        $year = (string) ($draft['edition_year'] ?? '');
        $month = (string) ($draft['edition_month'] ?? '');
        $course = (string) ($draft['course'] ?? '');
        $recipient = trim((string) ($draft['recipient'] ?? ''));
        if (($draft['source'] ?? null) !== 'LEGACY_PENDING_COURSE_WEB'
            || ($draft['email_sent'] ?? null) !== false
            || !is_int($id) || $id <= 0 || $id > 2147483647
            || preg_match('/^20[0-9]{2}$/D', $year) !== 1
            || preg_match('/^(0?[1-9]|1[0-2])$/D', $month) !== 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D', $course) !== 1
            || str_contains($course, '0')
            || strlen($recipient) > 254
            || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || strpbrk($recipient, "\r\n\0") !== false) {
            throw new RuntimeException('INTRA_NOTICE_OUTBOX_DRAFT_INVALID', 422);
        }

        $payment = $draft['payment'] ?? null;
        if (!is_array($payment) || !is_bool($payment['requires_staff_review'] ?? null)
            || !is_bool($payment['append_payment_instructions'] ?? null)
            || !is_bool($draft['mail_ready'] ?? null)) {
            throw new RuntimeException('INTRA_NOTICE_OUTBOX_PAYMENT_CONTEXT_INVALID', 422);
        }

        $status = 'HOLD_REVIEW';
        $reason = 'PAYMENT_OR_RECIPIENT_REVIEW';
        if ($payment['requires_staff_review'] === false
            && ($payment['status'] ?? null) === 'COVERED'
            && $payment['append_payment_instructions'] === false
            && $draft['mail_ready'] === true) {
            $status = 'QUEUED';
            $reason = 'NO_PAYMENT_APPENDIX_REQUIRED';
        } elseif ($payment['requires_staff_review'] === false
            && ($payment['status'] ?? null) === 'PENDING'
            && $payment['append_payment_instructions'] === true
            && $draft['mail_ready'] === false) {
            // UC-106 only issues a 30-minute checkout token, unsuitable
            // for a reminder email. No durable, access-code-protected
            // recipient-bound email link has been approved here yet.
            $status = 'HOLD_PAYMENT_LINK';
            $reason = 'DURABLE_EMAIL_PAYMENT_ACCESS_NOT_APPROVED';
        }

        $key = hash('sha256', 'PRISMA_INTRA|PENDING_COURSE|INDIVIDUAL|'
            . $id . '|' . $year . '|' . str_pad($month, 2, '0', STR_PAD_LEFT)
            . '|' . strtoupper($course));
        return [
            'idempotency_key' => $key,
            'id_insc' => $id,
            'course_code' => strtoupper($course),
            'edition_year' => (int) $year,
            'edition_month' => (int) $month,
            'recipient_sha256' => hash('sha256', strtolower($recipient)),
            'student_status' => $status,
            'secretaria_status' => 'WAIT_STUDENT',
            'reason_code' => $reason,
            'has_payment_link' => false,
            'email_sent' => false,
        ];
    }

    /** An in-flight SMTP attempt cannot be automatically retried. */
    public static function mayAutoClaim(string $status, int $attempts): bool
    {
        return $status === 'QUEUED' && $attempts === 0;
    }

    public static function recoveryState(string $status, int $attempts): string
    {
        if (self::mayAutoClaim($status, $attempts)) return 'QUEUED';
        if ($status === 'QA_SENT' || $status === 'SENT') return $status;
        if ($status === 'CLAIMED' || $status === 'QA_CLAIMED' || $status === 'SENDING'
            || ($attempts > 0 && $status !== 'QA_SENT' && $status !== 'SENT')) return 'REVIEW';
        return $status;
    }
}
