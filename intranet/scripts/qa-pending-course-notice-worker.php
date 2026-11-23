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
    if ($mode === '--check') {
        // Identical safe inspection to qa-pending-course-notice-check.php,
        // with no SMTP worker class loaded and both send flags allowed OFF.
        require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaPreflight.php';
        echo IntranetPendingNoticeQaPreflight::render(
            IntranetPendingNoticeQaPreflight::inspect()
        );
        exit(0);
    }
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaWorkerConnection.php';
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaMailTransport.php';
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaWorker.php';
    // Only --once can reach a claim and SMTP. Do not pass a bypass value.
    IntranetPendingNoticeQaMailTransport::preflight();
    if (!extension_loaded('pdo_mysql') || !extension_loaded('mysqli')) {
        throw new RuntimeException('INTRA_QA_REQUIRED_PHP_DRIVERS_MISSING',503);
    }
    $db = IntranetPendingNoticeQaWorkerConnection::connect();
    $result = IntranetPendingNoticeQaWorker::runOnce(
        $db,
        static function (
            array $draft,string $audience,string $key,string $recipientSha256
        ): bool {
            IntranetPendingNoticeQaMailTransport::send(
                $draft,$audience,$key,$recipientSha256
            );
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
