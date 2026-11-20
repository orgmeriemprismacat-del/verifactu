<?php
declare(strict_types=1);

/**
 * Manual/cron read-only outbox preflight for Comvive CLI, NEVER a mail worker.
 * Does not disclose recipients, subjects, secrets, database identities or
 * enrollment IDs. Needs the same explicitly enabled dedicated DB account.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
try {
    require_once dirname(__DIR__) . '/app/IntranetPendingNoticeOutboxConnection.php';
    $db = IntranetPendingNoticeOutboxConnection::connect();
    $rows = $db->query(
        'SELECT STUDENT_STATUS,SECRETARIA_STATUS,COUNT(*) AS N '
        . 'FROM intra_pending_course_notice_outbox '
        . 'GROUP BY STUDENT_STATUS,SECRETARIA_STATUS '
        . 'ORDER BY STUDENT_STATUS,SECRETARIA_STATUS'
    )->fetchAll(PDO::FETCH_ASSOC);
    echo "INTRA_PENDING_NOTICE_OUTBOX_PREVIEW_ONLY\n";
    $total = 0;
    foreach ($rows as $row) {
        $student = (string)$row['STUDENT_STATUS'];
        $secretaria = (string)$row['SECRETARIA_STATUS'];
        $n = (int)$row['N'];
        $total += $n;
        if ($n < 0 || !in_array($student, [
            'QUEUED','HOLD_PAYMENT_LINK','HOLD_REVIEW','CLAIMED','QA_SENT','SENT','REVIEW','CANCELLED'
        ], true) || !in_array($secretaria, [
            'WAIT_STUDENT','QUEUED','CLAIMED','QA_QUEUED','QA_CLAIMED','QA_SENT','SENT','REVIEW','CANCELLED'
        ], true)) {
            throw new RuntimeException('NOTICE_QUEUE_SCHEMA_OR_STATUS_INCONSISTENT', 503);
        }
        echo $student . '/' . $secretaria . ': ' . $n . "\n";
    }
    echo 'TOTAL: ' . $total . "\n";
    echo "SMTP_NOT_CALLED\n";
} catch (Throwable $error) {
    error_log('NOTICE_QUEUE_PREFLIGHT_FAILED: ' . get_class($error));
    fwrite(STDERR, "NOTICE_QUEUE_PREFLIGHT_UNAVAILABLE\n");
    exit(1);
}
