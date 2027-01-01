<?php

declare(strict_types=1);

/**
 * Private PAY Redsys queue launcher for Comvive's "execute a PHP file"
 * cron interface (no command-line argument field).
 *
 * One scheduled invocation drains BOTH QUEUED and due RETRY jobs, and invokes
 * the existing guarded recovery of stale PROCESSING claims. INCIDENT jobs are
 * NOT automatically replayed.
 *
 * Non-public location on flat PAY-DEV: htdocs/scripts/.
 * No HTTP access, no new fiscal handler, no new bank callback or payment.
 *
 * Default mode PREFLIGHT is read-only. RUN must be explicitly enabled using
 * private SIF_REDSYS_CRON_{DEV,PRE,PROD}_MODE and matching ENABLED flag.
 * PRE/PROD require explicit transitional fiscal flags; PROD also needs the canonical worker gate.
 * This is an integration adapter, not authorization to enable a live cron.
 */
if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        http_response_code(404);
    }
    exit(1);
}

$root = dirname(__DIR__);
$env = 'unknown';
$mode = 'UNKNOWN';
$recorderPath = $root . '/src/Service/RedsysQueueCronRunRecorder.php';
$boot = static function (string $code) use ($root, &$env, &$mode, $recorderPath): void {
    try {
        if (is_file($recorderPath)) {
            require_once $recorderPath;
            if (\Prisma\Sif\Service\RedsysQueueCronRunRecorder::bootstrap($root, $env, $mode, $code)) return;
        }
    } catch (\Throwable) {}
    fwrite(STDERR, "REDSYS_CRON_BOOTSTRAP_REPORT_UNAVAILABLE\n");
};
$fail = static function (string $code) use ($boot): never {
    $boot($code);
    fwrite(STDERR, $code . PHP_EOL);
    exit(1);
};

try {
    $configPath = $root . '/config/sif.php';
    if (!is_file($configPath)) {
        throw new \RuntimeException('Missing private SIF config');
    }
    $config = require $configPath;
    require_once $root . '/src/autoload.php';
    $policy = \Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env = $policy::environment($config);
    if ($env !== 'development') {
        $policy::assertTransitional($config);
    }
    $suffix = ['development' => 'DEV', 'preproduction' => 'PRE', 'production' => 'PROD'][$env];
} catch (\Throwable $error) {
    $reason = $error->getMessage();
    $fail(in_array($reason, ['CRON_ENVIRONMENT_MISMATCH', 'CRON_TRANSITIONAL_FLAGS_REQUIRED'], true)
        ? $reason : 'REDSYS_CRON_CONFIG_UNAVAILABLE');
}

$mode = strtoupper(trim((string) (getenv('SIF_REDSYS_CRON_' . $suffix . '_MODE') ?: 'PREFLIGHT')));
if ($mode === 'PREFLIGHT') {
    try {
        // PROD checks both database identities in makePrimary inside the recorded
        // preflight. Keep grant failures visible in the private JSON report.
        if ($env === 'preproduction') $policy::assertCronDatabases($config, true);
    } catch (\Throwable $error) {
        $reason = $error->getMessage();
        $fail(in_array($reason, ['CRON_WEB_READER_CONTEXT','CRON_WEB_READER_CONFIG','CRON_WEB_READER_CONNECTION','CRON_WEB_READER_READ_ONLY'], true) ? $reason : 'REDSYS_CRON_DATABASE_MISMATCH');
    }
    // The canonical preflight calls exit(0/1) itself. Register a shutdown
    // recorder BEFORE including it so both successful and failed results
    // are saved as sanitized JSON in htdocs/private/logs/ via atomic rename.
    // STDOUT and the preflight exit status are preserved.
    if (!is_file($root . '/src/Service/RedsysPreflightResultRecorder.php')
        || !is_file(__DIR__ . '/preflight-redsys-callback-queue.php')) {
        $fail('REDSYS_CRON_PREFLIGHT_UNAVAILABLE');
    }
    $boot('REDSYS_CRON_BOOTSTRAP_READY');
    require_once $root . '/src/Service/RedsysPreflightResultRecorder.php';
    \Prisma\Sif\Service\RedsysPreflightResultRecorder::captureOnShutdown($root, $env);
    require __DIR__ . '/preflight-redsys-callback-queue.php';
    exit(0);
}

if ($mode !== 'RUN' || getenv('SIF_REDSYS_CRON_' . $suffix . '_ENABLED') !== '1'
    || ($env === 'production' && getenv('SIF_REDSYS_WORKER_ALLOW_PRODUCTION') !== '1')) {
    // If RUN was requested but the enable flag is missing, leave a private
    // diagnostic without claiming a payment, even before loading the worker.
    $recorderPath = $root . '/src/Service/RedsysQueueCronRunRecorder.php';
    if ($mode === 'RUN' && is_file($recorderPath)) {
        require_once $recorderPath;
        \Prisma\Sif\Service\RedsysQueueCronRunRecorder::blocked($root, $env);
    }
    $fail($mode !== 'RUN' ? 'REDSYS_CRON_MODE_INVALID'
        : (getenv('SIF_REDSYS_CRON_' . $suffix . '_ENABLED') !== '1'
            ? 'REDSYS_CRON_ENABLE_FLAG_DISABLED' : 'REDSYS_CRON_PRODUCTION_WORKER_DISABLED'));
}

// Never filter by DS_ORDER for the permanent cron; the same queue handles
// all validated, eligible receipts and the retry/backoff of prior attempts.
// The production worker enforces its own job locks and fiscal idempotency.
try {
    if ($env !== 'development') $policy::assertCronDatabases($config, true);
} catch (\Throwable $error) {
    $reason = $error->getMessage();
    $fail(in_array($reason, ['CRON_WEB_READER_CONTEXT','CRON_WEB_READER_CONFIG','CRON_WEB_READER_CONNECTION','CRON_WEB_READER_READ_ONLY'], true) ? $reason : 'REDSYS_CRON_DATABASE_MISMATCH');
}
$workerPath = __DIR__ . '/process-redsys-callback-queue.php';
if (!is_file($workerPath)) {
    $fail('REDSYS_CRON_WORKER_UNAVAILABLE');
}

try {
    // Distinct worker identity per invocation even when scheduled runs overlap.
    $workerId = 'pay-' . strtolower($suffix) . '-comvive-' . bin2hex(random_bytes(8));
} catch (\Throwable) {
    $fail('REDSYS_CRON_WORKER_ID_UNAVAILABLE');
}

// Require an observable RUN before starting any economic operation.
$recorderPath = $root . '/src/Service/RedsysQueueCronRunRecorder.php';
if (!is_file($recorderPath)) {
    $fail('REDSYS_CRON_RUN_RECORDER_UNAVAILABLE');
}
require_once $recorderPath;
if (!\Prisma\Sif\Service\RedsysQueueCronRunRecorder::start($root, $env)) {
    $fail('REDSYS_CRON_RUN_RECORD_UNAVAILABLE');
}

$boot('REDSYS_CRON_BOOTSTRAP_READY');
$argv = [$workerPath, '--worker-id=' . $workerId, '--limit=10'];
$argc = count($argv);
$_SERVER['argv'] = $argv;
$_SERVER['argc'] = $argc;

// The already-reviewed worker owns QUEUED, due RETRY, stale recovery,
// PROCESSING/PROCESSED/INCIDENT transitions, audit and exit codes.
require $workerPath;
