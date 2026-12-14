<?php
declare(strict_types=1);
/**
 * Comvive Cron/FTP compatibility: one-time PHP CLI file, NO arguments.
 * This file cannot claim work, update any row, or invoke SMTP.
 * Use it before ever running the separately guarded --once QA worker.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
try {
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaPreflight.php';
    echo IntranetPendingNoticeQaPreflight::render(
        IntranetPendingNoticeQaPreflight::inspect()
    );
    exit(0);
} catch (Throwable $error) {
    // No secrets, IDs, personal data or server configuration in the output.
    error_log('INTRA_NOTICE_QA_PREFLIGHT_FAILED class=' . get_class($error));
    fwrite(STDERR,"INTRA_NOTICE_QA_PREFLIGHT_UNAVAILABLE\n");
    exit(1);
}
