<?php
declare(strict_types=1);
require_once __DIR__ . '/IntranetPendingNoticeOutboxPolicy.php';
require_once __DIR__ . '/IntranetPendingNoticeQaOutboxRepository.php';
require_once __DIR__ . '/IntranetPendingCourseNoticeDraftReader.php';

/**
 * One committed claim -> one QA SMTP attempt -> one committed acknowledgement.
 * A crash after claim never causes an automatic second send. Does NOT update
 * WEB or treat a QA delivery as an actual student/Secretary notification.
 */
final class IntranetPendingNoticeQaWorker
{
    public static function assertCurrentDraft(array $job, array $draft): void
    {
        $plan = IntranetPendingNoticeOutboxPolicy::plan($draft);
        if (($plan['student_status'] ?? null) !== 'QUEUED'
            || ($draft['mail_ready'] ?? null) !== true
            || ($draft['payment']['status'] ?? null) !== 'COVERED'
            || ($draft['payment']['append_payment_instructions'] ?? null) !== false
            || (int)($job['ID_INSC'] ?? 0) !== $plan['id_insc']
            || (int)($job['EDITION_YEAR'] ?? 0) !== $plan['edition_year']
            || (int)($job['EDITION_MONTH'] ?? 0) !== $plan['edition_month']
            || (string)($job['COURSE_CODE'] ?? '') !== $plan['course_code']
            || !is_string($job['IDEMPOTENCY_KEY'] ?? null)
            || !hash_equals($job['IDEMPOTENCY_KEY'],$plan['idempotency_key'])
            || !is_string($job['RECIPIENT_SHA256'] ?? null)
            || !hash_equals($job['RECIPIENT_SHA256'],$plan['recipient_sha256'])) {
            throw new RuntimeException('INTRA_QA_NOTICE_WEB_DRIFT_OR_PAYMENT_REVIEW',409);
        }
    }

    /**
     * $sendQa callback takes (draft, audience, idempotency_key, recipient_sha256)
     * and must return true only after explicit SMTP acceptance by the DEV-only
     * QA mailbox. The CLI entrypoint supplies the fixed adapter.
     */
    public static function runOnce(PDO $db, callable $sendQa): array
    {
        if (PHP_SAPI !== 'cli' || getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED') !== '1'
            || getenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED') !== '1') {
            throw new RuntimeException('INTRA_QA_NOTICE_WORKER_DISABLED',503);
        }
        $job = IntranetPendingNoticeQaOutboxRepository::claimOne($db);
        if ($job === null) {
            return ['status'=>'IDLE','smtp_attempted'=>false,
                'web_updated'=>false,'student_notified'=>false];
        }
        $audience = (string)$job['audience'];
        $accepted = false;
        $smtpAttempted = false;
        try {
            $draft = IntranetPendingCourseNoticeDraftReader::draft((int)$job['ID_INSC']);
            self::assertCurrentDraft($job,$draft);
            $smtpAttempted = true; // Any exception after this point may be ambiguous.
            $receipt = $sendQa($draft,$audience,(string)$job['IDEMPOTENCY_KEY'],
                (string)$job['RECIPIENT_SHA256']);
            if ($receipt !== true) {
                throw new RuntimeException('INTRA_QA_SMTP_ACCEPTANCE_NOT_CONFIRMED',503);
            }
            $accepted = true;
        } catch (Throwable $error) {
            // Never log the actual address, body, SMTP secrets or token.
            error_log('INTRA_QA_NOTICE_DELIVERY_REVIEW type=' . get_class($error)
                . ' audience=' . $audience);
        }
        // If this acknowledgement cannot commit, leave CLAIMED. Recovery is
        // manual; the worker never reclaims a CLAIMED/REVIEW row.
        $result = IntranetPendingNoticeQaOutboxRepository::settle(
            $db,(int)$job['ID'],$audience,$accepted
        );
        return [
            'status'=>$result['status'],
            'audience'=>$audience,
            'smtp_attempted'=>$smtpAttempted,
            'qa_accepted'=>$accepted,
            'web_updated'=>false,
            'student_notified'=>false,
        ];
    }
}
