<?php

declare(strict_types=1);

/**
 * One private Comvive cron for denied CURS, PACK and GRUP payments.
 *
 * Reads only signed, terminal Redsys refusals; stages outbox idempotently,
 * then dispatches ONLY denied templates via the shared UC-058 SMTP ledger.
 * No payment, invoice, AEAT, callback or WEB mutation is permitted.
 * DEV mail is always redirected to the configured QA inbox.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    exit(1);
}
$root = dirname(__DIR__);
$recorder = null;
$armed = false;
try {
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/autoload.php';
    $policy = \Prisma\Sif\Service\RedsysDeniedPaymentNoticePolicy::class;
    if (($config['env'] ?? null) !== getenv('SIF_ENV') || !$policy::environmentAllowed()) {
        throw new \RuntimeException('DENIED_MAIL_ENVIRONMENT_BLOCKED');
    }
    if (getenv('SIF_ENV')==='production' && $policy::productionCommercialReady()) {
        \Prisma\Sif\Service\TransitionalCronEnvironment::assertTransitional($config);
        \Prisma\Sif\Service\TransitionalCronEnvironment::assertCronDatabases($config,true);
    }
    $cutoff = trim((string) (getenv('SIF_COURSE_LEGACY_NOTICES_START_AT') ?: ''));
    if (!\Prisma\Sif\Service\CourseLegacyNoticePolicy::validCutoff($cutoff)) {
        $recorder::blocked($root, 'PAYMENT_DENIED_MAIL_QA', 'DENIED_CUTOFF_REQUIRED');
        exit(1);
    }
    if (!$recorder::arm($root, 'PAYMENT_DENIED_MAIL_QA')) {
        throw new \RuntimeException('Denied payment mail cron recorder unavailable');
    }
    $armed = true;
    $sif = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $apply = $policy::enqueueAllowed();
    $plan = (new \Prisma\Sif\Service\RedsysDeniedPaymentNoticePlanner())
        ->run($sif, $cutoff, $apply, 20);
    if (!$apply) {
        echo json_encode([
            'ok' => (bool) $plan['ok'], 'status' => 'INSPECT_ONLY',
            'scanned' => $plan['scanned'],
            'eligible_messages' => $plan['eligible_messages'],
            'sent' => 0,
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit($plan['ok'] === true ? 0 : 1);
    }
    // Staging still succeeds independently if SMTP has not been enabled.
    if (!$policy::smtpAllowed()) {
        $recorder::blocked($root, 'PAYMENT_DENIED_MAIL_QA', 'DENIED_SMTP_QA_DISABLED');
        exit(0);
    }
    $qa = trim((string) (getenv('SIF_DEV_SMTP_TEST_RECIPIENT') ?: ''));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
        || (getenv('SIF_ENV') === 'development' && strpbrk($qa, "\r\n\0") !== false)
        || (getenv('SIF_ENV') === 'development' && !\Prisma\Sif\Service\CourseLegacyNoticePolicy::webRuntimeQaCompatible(
            getenv('WEB_DEV_SMTP_MODE'),
            getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),
            $qa
        ))) {
        $recorder::blocked($root, 'PAYMENT_DENIED_MAIL_QA', 'DENIED_SMTP_QA_UNAVAILABLE');
        exit(1);
    }
    // Credentials are read from the existing, one-row active original WEB
    // payment profile. Never log or duplicate credentials in SIF settings.
    $web = \Prisma\Sif\Database\ConnectionFactory::makeCronWebReader($config);
    $commercialProduction = getenv('SIF_ENV') === 'production' && $policy::productionCommercialReady(true)
        && in_array('CURS',$policy::types(false,true),true);
    $smtp = (new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
        ->resolve($web, (string)getenv('SIF_ENV'), getenv('SIF_ENV') === 'production' && !$commercialProduction,
            false,false,$commercialProduction?'DENIED':null);
    $smtp['env'] = (string)getenv('SIF_ENV');
    $smtp['dev_test_recipient'] = $qa;
    $transport = new \Prisma\Sif\Service\NotificationPhpMailerTransport($smtp);
    $worker = new \Prisma\Sif\Service\PrivatePaymentNotificationWorker(
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        new \Prisma\Sif\Service\NotificationMailComposer(),
        $transport,
        \Prisma\Sif\Service\RedsysDeniedPaymentNoticePolicy::codes()
    );
    $results = $worker->runBatch($sif, $web, '', 20, true);
    $sent = 0;
    $review = (int) $plan['review'];
    $waiting = 0;
    foreach ($results as $result) {
        $status = (string) ($result['status'] ?? '');
        if ($status === 'SENT' && ($result['sent'] ?? null) === true) {
            ++$sent;
        } elseif (in_array($status, ['PENDING', 'NOT_DUE'], true)) {
            ++$waiting;
        } else {
            ++$review; // Includes FAILED and ambiguous SMTP acceptance.
        }
    }
    echo json_encode([
        'ok' => $review === 0,
        'status' => $review === 0 ? 'BATCH_COMPLETED' : 'BATCH_REVIEW',
        'scanned' => $plan['scanned'],
        'eligible_messages' => $plan['eligible_messages'],
        'enqueued' => $plan['enqueued'],
        'reused' => $plan['reused'],
        'selected' => count($results),
        'processed' => $sent,
        'not_sent' => $waiting,
        'review' => $review,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($review === 0 ? 0 : 1);
} catch (\Throwable) {
    if (!$armed && $recorder !== null) {
        $recorder::blocked($root, 'PAYMENT_DENIED_MAIL_QA', 'DENIED_MAIL_SETUP_FAILED');
    }
    fwrite(STDERR, "PAYMENT_DENIED_MAIL_WORKER_BLOCKED_OR_FAILED\n");
    exit(1);
}
