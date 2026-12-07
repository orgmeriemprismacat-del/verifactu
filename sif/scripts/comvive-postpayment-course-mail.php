<?php

declare(strict_types=1);

/**
 * Comvive no-argument wrapper for redirected DEV course SMTP notifications.
 * Default OFF; never sends to the fiscal recipient in DEV. The canonical
 * worker must also wait for AEAT ACCEPTED + private verified invoice PDF.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$root = dirname(__DIR__);
try {
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    if (!in_array(($config['env'] ?? null), ['development', 'preproduction'], true)
        || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)) {
        throw new \RuntimeException('DEV_ONLY');
    }
    if (getenv('SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED') !== '1') {
        $recorder::blocked($root, 'COURSE_SMTP_QA', 'SMTP_QA_DEV_DISABLED');
        exit(0);
    }
    // The QA recipient policy is a SIF class: register its autoloader first.
    require_once $root . '/src/autoload.php';
    $testInbox = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
        || !\Prisma\Sif\Service\CourseLegacyNoticePolicy::smtpRecipientPolicyReady()) {
        $recorder::blocked($root, 'COURSE_SMTP_QA', 'SMTP_QA_RECIPIENT_NOT_READY');
        exit(1);
    }
    $worker = $root . '/scripts/process-course-notification-outbox.php';
    if (!is_file($worker) || !is_readable($worker)) {
        $recorder::blocked($root, 'COURSE_SMTP_QA', 'SMTP_QA_WORKER_UNAVAILABLE');
        exit(1);
    }
    if (!$recorder::arm($root, 'COURSE_SMTP_QA')) {
        throw new \RuntimeException('Private SMTP recorder unavailable');
    }
    $argv = [$worker];
    $argc = 1;
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $worker;
} catch (\Throwable) {
    fwrite(STDERR, "POSTPAYMENT_SMTP_WRAPPER_BLOCKED\n");
    exit(1);
}
