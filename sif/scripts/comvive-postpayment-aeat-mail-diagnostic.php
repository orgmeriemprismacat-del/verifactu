<?php

declare(strict_types=1);

/**
 * One-off, NO-ARGUMENT, READ-ONLY diagnostic for PAY-DEV AEAT 2004 and mail.
 * Does not call SOAP, Redsys, issueInvoice, document worker or SMTP.
 *
 * The JSON contains only queue IDs, ages, statuses and aggregate mail counts.
 * No NIF, recipient email, DS_ORDER, UUID, XML, credential or fiscal content.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? ($_SERVER['argv'] ?? [])) > 1) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__);
$report = [
    'diagnostic_version' => 'POSTPAYMENT_AEAT_MAIL_CLOCK_V1',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'mode' => 'READ_ONLY',
    'ok' => false,
];
try {
    require_once $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development'
        || ($config['aeat']['mode'] ?? null) !== 'test') {
        throw new RuntimeException('DIAGNOSTIC_DEV_TEST_ONLY');
    }

    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $clock = $db->query('SELECT UNIX_TIMESTAMP() AS EPOCH_NOW,
        NOW() AS SERVER_NOW, UTC_TIMESTAMP() AS SERVER_UTC')
        ->fetch(\PDO::FETCH_ASSOC);
    $dbEpoch = (int) ($clock['EPOCH_NOW'] ?? 0);
    if ($dbEpoch <= 0) {
        throw new RuntimeException('DATABASE_CLOCK_UNAVAILABLE');
    }
    $report['clock'] = [
        'php_vs_database_seconds' => time() - $dbEpoch,
        'php_database_skew_over_60_seconds' => abs(time() - $dbEpoch) > 60,
        'database_utc_time' => (string) ($clock['SERVER_UTC'] ?? ''),
    ];

    $stmt = $db->query(
        "SELECT q.ID AS QUEUE_ID, q.STATUS AS QUEUE_STATUS,
                q.ATTEMPTS AS ATTEMPTS, q.PAYLOAD_JSON AS FROZEN_PAYLOAD,
                q.AEAT_ERROR_CODE AS ERROR_CODE,
                (SELECT UNIX_TIMESTAMP(a.STARTED_AT)
                 FROM aeat_submission_attempt a
                 WHERE a.FISCAL_QUEUE_ID = q.ID
                 ORDER BY a.ATTEMPT_NO DESC, a.ID DESC LIMIT 1)
                    AS LAST_ATTEMPT_EPOCH
         FROM fiscal_queue q
         ORDER BY q.ID DESC LIMIT 30"
    );
    $queueRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    $queue = [];
    foreach (array_reverse($queueRows) as $row) {
        $payload = json_decode((string) ($row['FROZEN_PAYLOAD'] ?? ''), true);
        $timestamp = is_array($payload) ? (
            $payload['aeat']['record']['FechaHoraHusoGenRegistro'] ?? null
        ) : null;
        $epoch = false;
        if (is_string($timestamp)) {
            try {
                $when = new \DateTimeImmutable($timestamp);
                // Reject loose/ambiguous timestamps and those without a zone.
                if (preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/D', $timestamp) === 1) {
                    $epoch = $when->getTimestamp();
                }
            } catch (\Throwable) {
                $epoch = false;
            }
        }
        $attemptEpoch = $row['LAST_ATTEMPT_EPOCH'] ?? null;
        $attemptAge = $epoch !== false
            && is_numeric($attemptEpoch) && (int) $attemptEpoch > 0
            ? (int) $attemptEpoch - $epoch : null;
        $queue[] = [
            'queue_id' => (int) $row['QUEUE_ID'],
            'status' => (string) $row['QUEUE_STATUS'],
            'attempts' => (int) $row['ATTEMPTS'],
            'generation_timestamp_valid' => $epoch !== false,
            'age_at_diagnostic_seconds' => $epoch === false ? null : $dbEpoch - $epoch,
            'age_at_attempt_start_seconds' => $attemptAge,
            'exceeds_240_seconds_at_attempt' => is_int($attemptAge)
                ? $attemptAge > 240 : null,
            'aeat_error_code' => in_array((string) ($row['ERROR_CODE'] ?? ''),
                ['2004', '1239'], true)
                ? (string) $row['ERROR_CODE'] : null,
        ];
    }
    $report['queue'] = $queue;

    $stmt = $db->query(
        "SELECT TEMPLATE_CODE, STATUS, COUNT(*) AS TOTAL
         FROM notification_outbox
         WHERE TEMPLATE_CODE IN (
           'COURSE_PAYMENT_CONFIRMED', 'PACK_PAYMENT_CONFIRMED',
           'PACK_RECEIPT_CONFIRMED', 'GROUP_RECEIPT_CONFIRMED',
           'RECIPIENT_SCOPED_RECEIPT_CONFIRMED'
         )
         GROUP BY TEMPLATE_CODE, STATUS
         ORDER BY TEMPLATE_CODE, STATUS"
    );
    $outboxRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    $mailCounts = [];
    foreach ($outboxRows as $row) {
        $mailCounts[] = [
            'template' => (string) $row['TEMPLATE_CODE'],
            'status' => (string) $row['STATUS'],
            'count' => (int) $row['TOTAL'],
        ];
    }
    $report['mail'] = [
        'course_worker_enabled' =>
            getenv('SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED') === '1',
        'receipt_worker_enabled' =>
            getenv('SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED') === '1',
        'smtp_enabled' => getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1',
        'qa_recipient_valid' => filter_var(
            getenv('SIF_DEV_SMTP_TEST_RECIPIENT'), FILTER_VALIDATE_EMAIL
        ) !== false,
        'aeat_2004_course_mail_enabled' =>
            getenv('SIF_UC058_AEAT_2004_COURSE_MAIL_ENABLED') === '1',
        'outbox_counts' => $mailCounts,
    ];
    // Only report a safe, fixed code for the WEB params source. No password,
    // username, sender email or SQL source content may escape this check.
    try {
        $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        $inspect = (new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
            ->inspect($web, 'development');
        $report['mail']['smtp_profile_status'] = $inspect['status_code'];
    } catch (\Throwable) {
        $report['mail']['smtp_profile_status'] = 'WEB_CONNECTION_UNAVAILABLE';
    }
    $report['ok'] = true;
    $report['status'] = 'INSPECTED';
} catch (\Throwable) {
    $report['status'] = 'REVIEW_REQUIRED';
    $report['error_code'] = 'AEAT_MAIL_DIAGNOSTIC_READ_FAILED';
}

$private = $root . '/private';
$directory = $private . '/logs';
$target = $directory . '/postpayment-aeat-mail-diagnostic-last.json';
$stored = false;
if (is_dir($private) && !is_link($private) && realpath($private) === $private
    && (is_dir($directory) || @mkdir($directory, 0700))
    && !is_link($directory) && realpath($directory) === $directory
    && !is_link($target)) {
    $tmp = $directory . '/.aeat-mail-diagnostic-' . bin2hex(random_bytes(8));
    try {
        $handle = @fopen($tmp, 'x');
        if ($handle !== false) {
            try {
                @chmod($tmp, 0600);
                $raw = json_encode($report, JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
                $stored = fwrite($handle, $raw) === strlen($raw)
                    && fflush($handle);
            } finally {
                fclose($handle);
            }
            if ($stored) $stored = @rename($tmp, $target);
        }
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}
echo json_encode([
    'ok' => $report['ok'] === true && $stored,
    'status' => $report['status'],
    'private_report_written' => $stored,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($report['ok'] === true && $stored ? 0 : 1);
