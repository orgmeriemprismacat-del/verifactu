<?php

declare(strict_types=1);

/**
 * Comvive no-argument wrapper for the existing immutable PDF worker.
 * Default OFF; processes up to 10 due PDF jobs, never creates invoices.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$root = dirname(__DIR__);
$recorder = null;
$armed = false;
$stage = 'PDF_BOOTSTRAP_FAILED';
try {
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $stage = 'PDF_RUNTIME_CONFIG_FAILED';
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/autoload.php';
    $policy = \Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $stage = 'PDF_ENVIRONMENT_MISMATCH';
    $env = $policy::environment($config);
    $flag = $env === 'production' ? 'SIF_POSTPAYMENT_PDF_PROD_ENABLED' : 'SIF_POSTPAYMENT_PDF_DEV_ENABLED';
    if (getenv($flag) !== '1') {
        $recorder::blocked($root, 'PDF', $env === 'production' ? 'PDF_PROD_DISABLED' : 'PDF_DEV_DISABLED');
        exit(0);
    }
    if ($env !== 'development') {
        if ($env === 'production') {
            $stage = 'PDF_TRANSITIONAL_REQUIRED';
            $policy::assertTransitional($config);
        }
        $stage = 'PDF_DATABASE_MISMATCH';
        $policy::assertDatabases($config);
    }
    $worker = $root . '/scripts/run-document-worker-batch.php';
    if (!is_file($worker) || !is_readable($worker)) {
        $recorder::blocked($root, 'PDF', 'PDF_WORKER_UNAVAILABLE');
        exit(1);
    }
    $stage = 'PDF_PRIVATE_REPORT_FAILED';
    if (!$recorder::arm($root, 'PDF')) {
        throw new \RuntimeException('Private PDF recorder unavailable');
    }
    $armed = true;
    $stage = 'PDF_WORKER_FAILED';
    $argv = [$worker];
    $argc = 1;
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $worker;
} catch (\Throwable) {
    if (!$armed && $recorder !== null) $recorder::blocked($root, 'PDF', $stage);
    if ($armed) echo json_encode(['ok' => false, 'status' => 'BLOCKED_OR_FAILED',
        'stage' => $stage, 'reason' => $stage], JSON_THROW_ON_ERROR), PHP_EOL;
    fwrite(STDERR, $stage . PHP_EOL);
    exit(1);
}
