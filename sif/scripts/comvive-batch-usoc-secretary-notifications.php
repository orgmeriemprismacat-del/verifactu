<?php

declare(strict_types=1);

/**
 * Private no-argument Comvive entry point. Processes up to 20 due discount notice
 * through the canonical worker. DEV always redirects to the configured QA
 * mailbox; no enrollment, case, price, invoice or payment is created here.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
if (count($argv ?? []) !== 1) {
    fwrite(STDERR, "DISCOUNT_NOTICE_CRON_ARGUMENTS_NOT_ALLOWED\n");
    exit(64);
}
$root = dirname(__DIR__);
$armed = false;
try {
    // Hosting cron does not inherit PHP-FPM environment variables.
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/autoload.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $role = 'USOC_SECRETARY_SMTP_QA';
    $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env=$policy::environment($config);
    if ($env==='production' && !$policy::productionMailReady('USOC')) {
        $recorder::blocked($root,$role,'USOC_PROD_DISABLED'); exit(0);
    }
    if ($env==='production') { $policy::assertTransitional($config); $policy::assertCronDatabases($config,true); }
    if ($env!=='production') foreach (['SIF_UC019_SECRETARIA_DEV_ENABLED','SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED'] as $flag) {
        if (getenv($flag) !== '1') {
            $recorder::blocked($root, $role, 'DISCOUNT_NOTICE_SMTP_DISABLED');
            exit(0);
        }
    }
    $qa = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
        || !$policy::mailReady('USOC') || (getenv('SIF_ENV') === 'development' && strpbrk($qa, "\r\n") !== false)
        || (getenv('SIF_ENV') === 'development' && !\Prisma\Sif\Service\CourseLegacyNoticePolicy::webRuntimeQaCompatible(
            getenv('WEB_DEV_SMTP_MODE'), getenv('WEB_DEV_SMTP_TEST_RECIPIENT'), $qa
        ))) {
        $recorder::blocked($root, $role, 'DISCOUNT_NOTICE_QA_POLICY_UNAVAILABLE');
        exit(1);
    }
    // The shutdown recorder captures only safe status codes even when the
    // canonical worker exits or SMTP acceptance is ambiguous.
    if (!$recorder::arm($root, $role)) {
        throw new \RuntimeException('PRIVATE_REPORT_UNAVAILABLE');
    }
    $armed = true;
    $argv = [$root . '/scripts/process-usoc-secretary-notifications-batch.php', '--send'];
    $argc = count($argv);
    require $root . '/scripts/process-usoc-secretary-notifications-batch.php';
} catch (\Throwable) {
    if (!$armed && isset($recorder, $role)) {
        $recorder::blocked($root, $role, 'DISCOUNT_NOTICE_SMTP_SETUP_FAILED');
    }
    fwrite(STDERR, "DISCOUNT_NOTICE_SMTP_BLOCKED_OR_FAILED\n");
    exit(1);
}
