<?php

declare(strict_types=1);

/**
 * Comvive no-argument wrapper for redirected DEV course SMTP notifications.
 * Default OFF; never sends to the fiscal recipient in DEV. The canonical
 * worker owns the frozen transitional/AEAT readiness and verified private PDF checks.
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
    require_once $root . '/src/autoload.php';
    $policy = \Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env = $policy::environment($config);
    $flag = $env === 'production' ? 'SIF_POSTPAYMENT_COURSE_SMTP_PROD_ENABLED' : 'SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED';
    if (getenv($flag) !== '1') {
        $recorder::blocked($root, 'COURSE_SMTP_QA', $env === 'production' ? 'SMTP_COURSE_PROD_DISABLED' : 'SMTP_QA_DEV_DISABLED');
        exit(0);
    }
    // The QA recipient policy is a SIF class: register its autoloader first.
    require_once $root . '/src/autoload.php';
    if ($env !== 'development') {
        if ($env === 'production') $policy::assertTransitional($config);
        $policy::assertCronDatabases($config, true);
    }
    $recipientReady = $env === 'production'
        ? getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') === '1'
        : \Prisma\Sif\Service\CourseLegacyNoticePolicy::smtpRecipientPolicyReady();
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
        || !$recipientReady) {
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
