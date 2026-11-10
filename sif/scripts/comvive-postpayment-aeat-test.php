<?php

declare(strict_types=1);

/**
 * Comvive no-argument wrapper for the existing canonical TEST AEAT worker.
 * Handles all eligible SIF fiscal queue items (NOT hardcoded DS_ORDERs).
 * Default OFF; never sends to AEAT production.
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

    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new \RuntimeException('DEV_ONLY');
    }
    if (getenv('SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED') !== '1') {
        $recorder::blocked($root, 'AEAT_TEST', 'AEAT_TEST_DEV_DISABLED');
        exit(0);
    }
    // The existing release gate and preflight in run-aeat-worker.php must
    // validate the pin to the AEAT TEST endpoint before transport/SQL.
    if (($config['aeat']['mode'] ?? '') !== 'test') {
        $recorder::blocked($root, 'AEAT_TEST', 'AEAT_MODE_NOT_TEST');
        exit(1);
    }
    $worker = $root . '/scripts/run-aeat-worker.php';
    if (!is_file($worker) || !is_readable($worker)) {
        $recorder::blocked($root, 'AEAT_TEST', 'AEAT_WORKER_UNAVAILABLE');
        exit(1);
    }
    if (!$recorder::arm($root, 'AEAT_TEST')) {
        throw new \RuntimeException('Private AEAT recorder unavailable');
    }
    $argv = [$worker, '--send-test'];
    $argc = count($argv);
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $worker;
} catch (\Throwable) {
    fwrite(STDERR, "POSTPAYMENT_AEAT_TEST_WRAPPER_BLOCKED\n");
    exit(1);
}
