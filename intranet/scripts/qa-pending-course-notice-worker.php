<?php
declare(strict_types=1);

/**
 * PRIVATE MANUAL QA TOOL. Never enable as an unreviewed cron.
 * Invoke from Comvive's PHP CLI task (FTP-only operator):
 *   php intranet/scripts/qa-pending-course-notice-worker.php --check
 *   php intranet/scripts/qa-pending-course-notice-worker.php --once
 * Always run --check first. This script is NOT exposed through HTTP.
 * SMTP goes ONLY to the private QA mailbox; no real student or Secretariat.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$args = $argv ?? [];
if (!is_array($args) || count($args) !== 2
    || !in_array($args[1] ?? null, ['--check','--once'], true)) {
    fwrite(STDERR,"Ús: php intranet/scripts/qa-pending-course-notice-worker.php --check|--once\n");
    exit(2);
}
$mode = $args[1];
try {
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaWorkerConnection.php';
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaMailTransport.php';
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaWorker.php';
    // --check never needs to enable either send flag. It only validates the
    // private configuration and opens a read-only inspection of the outbox.
    // --once still requires both flags and performs a claimed SMTP attempt.
    $dryRun = $mode === '--check';
    IntranetPendingNoticeQaMailTransport::preflight($dryRun);
    if (!extension_loaded('pdo_mysql') || !extension_loaded('mysqli')) {
        throw new RuntimeException('INTRA_QA_REQUIRED_PHP_DRIVERS_MISSING',503);
    }
    $db = IntranetPendingNoticeQaWorkerConnection::connect($dryRun);
    if ($mode === '--check') {
        // Read-only: no SELECT FOR UPDATE, SMTP, UPDATE or claim; safe first
        // step from a one-time Comvive CLI cron task without shell access.
        $queued = (int)$db->query(
            "SELECT COUNT(*) FROM intra_pending_course_notice_outbox
             WHERE STUDENT_STATUS='QUEUED' AND STUDENT_ATTEMPTS=0"
        )->fetchColumn();
        $copies = (int)$db->query(
            "SELECT COUNT(*) FROM intra_pending_course_notice_outbox
             WHERE STUDENT_STATUS='QA_SENT'
               AND SECRETARIA_STATUS='QA_QUEUED' AND SECRETARIA_ATTEMPTS=0"
        )->fetchColumn();
        echo "INTRA_NOTICE_QA_PREFLIGHT_OK\n";
        echo "QUEUED_STUDENT_NOTICES " . $queued . "\n";
        echo "QUEUED_QA_SECRETARIA_COPIES " . $copies . "\n";
        echo "SMTP_NOT_CALLED\nDB_NOT_MUTATED\nWEB_FLAG_UPDATED NO\n";
        echo "DELIVERY_FLAGS_CAN_REMAIN_DISABLED YES\n";
        exit(0);
    }
    $result = IntranetPendingNoticeQaWorker::runOnce(
        $db,
        static function (array $draft,string $audience,string $key): bool {
            IntranetPendingNoticeQaMailTransport::send($draft,$audience,$key);
            return true;
        }
    );
    // Minimal operator output: no names, addresses, IDs or invoice details.
    echo 'INTRA_NOTICE_QA_WORKER ' . $result['status'] . "\n";
    echo 'AUDIENCE ' . ($result['audience'] ?? 'NONE') . "\n";
    echo 'SMTP_QA_ATTEMPTED ' . (($result['smtp_attempted'] ?? false) ? 'YES' : 'NO') . "\n";
    echo "REAL_STUDENT_NOTIFIED NO\nWEB_FLAG_UPDATED NO\n";
    exit(in_array($result['status'],['IDLE','QA_SENT'],true) ? 0 : 1);
} catch (Throwable $error) {
    // If SMTP succeeded and acknowledgement failed, the DB stays CLAIMED.
    // Never tell the operator to blindly rerun the same SMTP attempt.
    error_log('INTRA_NOTICE_QA_WORKER_FAILED type=' . get_class($error));
    fwrite(STDERR,"INTRA_NOTICE_QA_WORKER_UNAVAILABLE; REVIEW CLAIMED ROWS BEFORE ANY RETRY\n");
    exit(1);
}
