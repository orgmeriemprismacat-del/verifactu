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
// Load the writer before private configuration: a broken or missing runtime
// must still produce a safe local diagnostic instead of no log at all.
$recorder = null;
$armed = false;
$stage = 'RECORDER_BOOTSTRAP';
try {
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $stage = 'CONFIG_BOOTSTRAP';
    $config = require $root . '/config/sif.php';

    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new \RuntimeException('DEV_ONLY');
    }
    if (($config['aeat']['send_enabled'] ?? true) !== true) {
        $recorder::blocked($root, 'AEAT_TEST', 'AEAT_SEND_DISABLED');
        exit(0);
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
    $armed = true;
    $stage = 'CANONICAL_WORKER';
    $argv = [$worker, '--send-test'];
    $argc = count($argv);
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $worker;
} catch (\Throwable) {
    if (!$armed && $recorder !== null) {
        $reason = match ($stage) {
            'CONFIG_BOOTSTRAP' => 'AEAT_CONFIG_BOOTSTRAP_FAILED',
            'RECORDER_BOOTSTRAP' => 'AEAT_RECORDER_BOOTSTRAP_FAILED',
            default => 'AEAT_WRAPPER_SETUP_FAILED',
        };
        $recorder::blocked($root, 'AEAT_TEST', $reason);
    }
    // If even the private report cannot be written, this stable error is
    // retained by Comvive's own task stderr without leaking any secrets.
    fwrite(STDERR, "POSTPAYMENT_AEAT_TEST_WRAPPER_BLOCKED\n");
    exit(1);
}
