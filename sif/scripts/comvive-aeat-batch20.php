<?php

declare(strict_types=1);

/**
 * Comvive private no-argument DEV TEST entrypoint, separate from the original
 * AEAT cron. No implicit activation or production dispatch.
 *
 * Never schedule simultaneously with the legacy AEAT sender: both share the
 * issuer queue and the same global MySQL advisory lock.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    fwrite(STDERR, "AEAT_BATCH20_CRON_ARGUMENTS_DENIED\n");
    exit(64);
}
$root = dirname(__DIR__);
try {
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $role = 'AEAT_BATCH20_DEV';
    if (($config['aeat']['send_enabled'] ?? true) !== true) {
        $recorder::blocked($root, $role, 'AEAT_SEND_DISABLED');
        exit(0);
    }
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development'
        || getenv('SIF_AEAT_BATCH20_DEV_ENABLED') !== '1'
        || getenv('SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED') !== '1') {
        $recorder::blocked($root, $role, 'AEAT_BATCH20_DISABLED');
        exit(0);
    }
    if (!$recorder::arm($root, $role)) {
        throw new \RuntimeException('AEAT batch20 private report unavailable.');
    }
    $worker = $root . '/scripts/run-aeat-batch20.php';
    if (!is_file($worker) || !is_readable($worker)) {
        throw new \RuntimeException('AEAT batch20 canonical file missing.');
    }
    $argv = [$worker];
    $argc = 1;
    require $worker;
} catch (\Throwable) {
    fwrite(STDERR, "AEAT_BATCH20_COMVIVE_BLOCKED\n");
    exit(1);
}
