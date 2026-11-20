<?php
declare(strict_types=1);

/**
 * PRIVATE MANUAL QA TOOL. Never enable as an unreviewed cron.
 * Invoke from CLI only: php intranet/scripts/qa-pending-course-notice-worker.php --once
 * SMTP goes ONLY to the private QA mailbox; no real student or Secretariat.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (($argv ?? []) !== [($argv[0] ?? ''),'--once']) {
    fwrite(STDERR,"Uso: php intranet/scripts/qa-pending-course-notice-worker.php --once\n");
    exit(2);
}
try {
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaWorkerConnection.php';
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaMailTransport.php';
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaWorker.php';
    // Validate transport and DB configuration BEFORE claiming a row.
    IntranetPendingNoticeQaMailTransport::preflight();
    $db = IntranetPendingNoticeQaWorkerConnection::connect();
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
