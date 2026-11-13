<?php

declare(strict_types=1);

/**
 * Comvive no-argument, DEV-only SMTP worker for PACK/GRUP payment receipts.
 *
 * - Credentials: original WEB_DEV.params/autentificacioPagament through the
 *   same CoursePaymentLegacySmtpProfile already used by CURS.
 * - Recipients: always redirected to the private DEV QA mailbox.
 * - Scope: only committed PACK/GRUP receipts, not CURS, gifts or UC049.
 * - Delivery: canonical idempotent private notification outbox worker.
 * - This script never mutates payment, invoice, AEAT or PDF queues.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
    } else {
        fwrite(STDERR, "RECEIPT_MAIL_CLI_NO_ARGUMENTS_ONLY\n");
    }
    exit(1);
}

$root = dirname(__DIR__);
$recorder = null;
$armed = false;
try {
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new \RuntimeException('DEV_ONLY');
    }
    if (getenv('SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED') !== '1') {
        $recorder::blocked($root, 'RECEIPT_SMTP_QA', 'RECEIPT_SMTP_DEV_DISABLED');
        exit(0);
    }
    $qa = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
        || filter_var($qa, FILTER_VALIDATE_EMAIL) === false
        || strpbrk($qa, "\r\n\0") !== false) {
        $recorder::blocked($root, 'RECEIPT_SMTP_QA', 'RECEIPT_SMTP_QA_NOT_READY');
        exit(1);
    }

    require_once $root . '/src/autoload.php';
    $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
    // DB name, date range and uniqueness of original WEB params are verified
    // inside this server-owned resolver. No fallback to SIF_SMTP_* or PROD.
    $smtp = (new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
        ->resolve($web, 'development');
    $smtp['env'] = 'development';
    $smtp['dev_test_recipient'] = $qa;
    $transport = new \Prisma\Sif\Service\NotificationPhpMailerTransport($smtp);

    // Required private heartbeat BEFORE outbox enumeration, claim or SMTP.
    if (!$recorder::arm($root, 'RECEIPT_SMTP_QA')) {
        throw new \RuntimeException('Private receipt SMTP recorder unavailable');
    }
    $armed = true;

    $sif = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $worker = new \Prisma\Sif\Service\PrivatePaymentNotificationWorker(
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        new \Prisma\Sif\Service\NotificationMailComposer(),
        $transport,
        \Prisma\Sif\Service\PrivatePaymentNotificationWorker::PAYMENT_RECEIPT_CODES
    );
    $results = $worker->runBatch(
        $sif, $web, (string) ($config['documents']['root'] ?? ''), 20, true
    );

    $sent = 0;
    $archiveCopies = 0;
    $waiting = 0;
    $review = 0;
    foreach ($results as $result) {
        $status = is_array($result) ? ($result['status'] ?? null) : null;
        if ($status === 'SENT' && ($result['sent'] ?? null) === true) {
            $sent++;
            if (($result['archive_copy_with_smtp'] ?? null) === true) {
                $archiveCopies++;
            }
        } elseif (in_array($status, ['WAIT_DOCUMENT', 'NOT_DUE', 'WAIT_AEAT'], true)
            && ($result['sent'] ?? null) === false) {
            $waiting++;
        } else {
            // Unexpected, pre-SMTP and ambiguous outcomes MUST be visible as
            // review, never silently counted as an accepted SMTP message.
            $review++;
        }
    }
    echo json_encode([
        'ok' => $review === 0,
        'status' => $review === 0 ? 'BATCH_COMPLETED' : 'BATCH_REVIEW',
        'selected' => count($results),
        'processed' => $sent,
        'archive_copies' => $archiveCopies,
        'failed' => $review,
        'not_sent' => $waiting,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($review === 0 ? 0 : 1);
} catch (\Throwable) {
    if (!$armed && $recorder !== null) {
        $recorder::blocked($root, 'RECEIPT_SMTP_QA', 'RECEIPT_SMTP_SETUP_FAILED');
    }
    if ($armed) {
        echo json_encode([
            'ok' => false,
            'status' => 'BATCH_REVIEW',
            'error_stage' => 'RECEIPT_SMTP_WORKER',
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    }
    fwrite(STDERR, "POSTPAYMENT_RECEIPT_SMTP_BLOCKED_OR_FAILED\n");
    exit(1);
}
