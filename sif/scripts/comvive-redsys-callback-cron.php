<?php

declare(strict_types=1);

/**
 * PAY-DEV / Furanet-Comvive PHP-file scheduled task (no CLI arguments in UI).
 *
 * Install only outside public/ (flat hosting: htdocs/scripts/).
 * Modes are private runtime settings, never HTTP query parameters:
 *   PREFLIGHT (default): read-only UC-052 preflight, no economic effects.
 *   TARGET: one existing, literal DS_ORDER, limit=1.
 *   ALL: normal queue worker, limit=25.
 *
 * TARGET/ALL require explicit private SIF_REDSYS_CRON_DEV_ENABLED=1 and
 * SIF_ENV=development. This file never creates an intent or calls Redsys.
 * It only delegates to the existing signed-callback fiscal worker.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__);
if (!is_file($root . '/config/sif.php')) {
    fwrite(STDERR, "REDSYS_COMVIVE_CRON_CONFIG_UNAVAILABLE\n");
    exit(1);
}

try {
    $config = require $root . '/config/sif.php';
} catch (\Throwable) {
    fwrite(STDERR, "REDSYS_COMVIVE_CRON_CONFIG_UNAVAILABLE\n");
    exit(1);
}

// Do not silently turn a production host into DEV by setting SIF_ENV here.
if (!is_array($config) || ($config['env'] ?? null) !== 'development') {
    fwrite(STDERR, "REDSYS_COMVIVE_CRON_DEV_ONLY\n");
    exit(1);
}

$mode = strtoupper(trim((string) (getenv('SIF_REDSYS_CRON_DEV_MODE') ?: 'PREFLIGHT')));
if ($mode === 'PREFLIGHT') {
    // This stock CLI verifies schemas, constraints and SIF/WEB connectors;
    // it does not send invoices, create charges or modify the callback queue.
    require __DIR__ . '/preflight-redsys-callback-queue.php';
    exit(0);
}

if (!in_array($mode, ['TARGET', 'ALL'], true)
    || getenv('SIF_REDSYS_CRON_DEV_ENABLED') !== '1') {
    fwrite(STDERR, "REDSYS_COMVIVE_CRON_MODE_DISABLED\n");
    exit(1);
}

$targetOrder = trim((string) (getenv('SIF_REDSYS_CRON_DEV_DS_ORDER') ?: ''));
if ($mode === 'TARGET') {
    if (preg_match('/^[A-Za-z0-9]{4,40}$/D', $targetOrder) !== 1) {
        fwrite(STDERR, "REDSYS_COMVIVE_CRON_TARGET_INVALID\n");
        exit(1);
    }
} elseif ($targetOrder !== '') {
    // A leftover target must never be silently treated as an all-orders run.
    fwrite(STDERR, "REDSYS_COMVIVE_CRON_TARGET_CONFLICT\n");
    exit(1);
}

$workerPath = __DIR__ . '/process-redsys-callback-queue.php';
if (!is_file($workerPath)) {
    fwrite(STDERR, "REDSYS_COMVIVE_CRON_WORKER_MISSING\n");
    exit(1);
}

$argv = [
    $workerPath,
    '--worker-id=pay-dev-comvive-cron',
    '--limit=' . ($mode === 'TARGET' ? '1' : '25'),
];
if ($mode === 'TARGET') {
    $argv[] = '--ds-order=' . $targetOrder;
}
$argc = count($argv);
$_SERVER['argv'] = $argv;
$_SERVER['argc'] = $argc;

require $workerPath; // Delegated worker owns the terminal process exit.
