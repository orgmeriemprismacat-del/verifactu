<?php

declare(strict_types=1);

/**
 * One Comvive filename in DEV, TEST, PRE and PROD. No CLI parameters.
 *
 * DEV -> existing QA/AEAT TEST wrapper and its proven private log.
 * TEST/PRE -> canonical run-aeat-worker.php --send-test, explicitly armed.
 * PROD -> canonical run-aeat-worker.php --send-production, only after a
 *         separately authorized production cron flag AND official release gate.
 *
 * An environment mismatch, missing DB scope, unapproved release, incorrect
 * AEAT endpoint or absent private logger NEVER initiates a remote send.
 */
// Comvive may run PHP CLI with register_argc_argv disabled. In that case
// missing $argv/$argc is not an extra argument. Reject observable options,
// but never require a script-name argv to make a parameterless cron work.
$cliArgv = $argv ?? ($_SERVER['argv'] ?? null);
$cliArgc = $argc ?? ($_SERVER['argc'] ?? null);
if (PHP_SAPI !== 'cli'
    || ($cliArgv !== null && (!is_array($cliArgv) || count($cliArgv) > 1))
    || ($cliArgc !== null && (!is_int($cliArgc) || $cliArgc > 1))) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
    } else {
        fwrite(STDERR, "AEAT_COMVIVE_LAUNCHER_NO_ARGUMENTS_ONLY\n");
    }
    exit(1);
}

$root = dirname(__DIR__);
$environment = '';
$mode = '';
$armed = false;
$recorder = null;
try {
    // Resolve environment exactly once from private runtime before routing.
    // The original DEV wrapper loads config/sif.php itself; do NOT pre-load
    // the entire configuration a second time in the shared Comvive launcher.
    // This also preserves its ability to report private bootstrap failures.
    require_once $root . '/config/load-runtime-secrets.php';
    $bootstrapEnv = getenv('SIF_ENV');

    // DEV remains the previously verified path, with no new mode or
    // database policy involved. The existing wrapper validates the runtime
    // and selects --send-test internally before touching fiscal state.
    if ($bootstrapEnv === 'development') {
        $environment = 'development';
        $mode = 'test';
        $worker = $root . '/scripts/comvive-postpayment-aeat-test.php';
        if (!is_file($worker) || is_link($worker) || !is_readable($worker)) {
            throw new \RuntimeException('AEAT_DEV_TEST_WRAPPER_UNAVAILABLE');
        }
        $argv = [$worker];
        $argc = 1;
        $_SERVER['argv'] = $argv;
        $_SERVER['argc'] = 1;
        require $worker; // Existing wrapper handles disabled/armed + exit().
        exit(0);
    }

    if (!in_array($bootstrapEnv, ['test', 'preproduction', 'production'], true)) {
        throw new \RuntimeException('AEAT_COMVIVE_ENVIRONMENT_UNAVAILABLE');
    }

    // TEST/PRE/PROD use their strict, independent policy and production gate.
    // Requiring sif.php here is intentionally after DEV delegation.
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/autoload.php';

    if (($config['aeat']['send_enabled'] ?? true) !== true) {
        require_once $root . '/src/Service/AeatComviveWorkerResultRecorder.php';
        $recorder = \Prisma\Sif\Service\AeatComviveWorkerResultRecorder::class;
        $environment = $bootstrapEnv;
        $mode = $environment === 'production' ? 'production' : 'test';
        if (!$recorder::blocked($root, $environment, $mode, 'AEAT_SEND_DISABLED')) {
            throw new \RuntimeException('AEAT_CRON_REPORT_UNAVAILABLE');
        }
        exit(0);
    }

    $settings = [];
    foreach ([
        'SIF_ENV', 'SIF_DB_DSN', 'SIF_DB_USER', 'SIF_DB_PASSWORD',
        'SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED',
        'SIF_POSTPAYMENT_AEAT_TEST_TEST_ENABLED',
        'SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED',
        'SIF_POSTPAYMENT_AEAT_PRODUCTION_CRON_ENABLED',
        'SIF_AEAT_PRODUCTION_ENABLED',
    ] as $key) {
        $settings[$key] = getenv($key);
    }

    $selection = \Prisma\Sif\Service\AeatComviveEnvironmentPolicy::resolve(
        $config, $settings
    );
    $environment = $selection['environment'];
    $mode = $selection['mode'];

    require_once $root . '/src/Service/AeatComviveWorkerResultRecorder.php';
    $recorder = \Prisma\Sif\Service\AeatComviveWorkerResultRecorder::class;

    if ($selection['enabled'] !== true) {
        if (!$recorder::blocked($root, $environment, $mode, 'AEAT_CRON_DISABLED')) {
            throw new \RuntimeException('AEAT_CRON_REPORT_UNAVAILABLE');
        }
        exit(0);
    }

    if ($environment === 'production') {
        // A prod cron flag is only a scheduling authorization. The official
        // release-gate file is independently verified here and again by the
        // canonical worker and SoapTransport before any fiscal operation.
        $releaseGate = \Prisma\Sif\Aeat\AeatReleaseGate::fromConfig(
            $config['aeat'], $environment
        );
        $releaseGate->assertProductionAllowed(
            \Prisma\Sif\Aeat\SoapTransport::PRODUCTION_ENDPOINT
        );
    }

    $worker = $root . '/scripts/run-aeat-worker.php';
    if (!is_file($worker) || is_link($worker) || !is_readable($worker)) {
        throw new \RuntimeException('AEAT_CANONICAL_WORKER_UNAVAILABLE');
    }

    // Register the private report BEFORE a transport, claim or SOAP call.
    if (!$recorder::arm($root, $environment, $mode)) {
        throw new \RuntimeException('AEAT_PRIVATE_REPORT_UNAVAILABLE');
    }
    $armed = true;
    $argv = [$worker, $selection['target']];
    $argc = count($argv);
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $worker; // Canonical worker enforces ALL target and fiscal gates.
} catch (\Throwable) {
    // Do not expose raw exception text, env values, credentials, URLs,
    // certificate paths, SOAP payloads or database connection details.
    if (!$armed) {
        $fallback = $environment !== '' ? $environment : (string) getenv('SIF_ENV');
        $fallbackMode = $fallback === 'production' ? 'production' : 'test';
        if ($fallback === 'development') {
            require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
            \Prisma\Sif\Service\PostPaymentCronResultRecorder::blocked(
                $root, 'AEAT_TEST', 'AEAT_COMVIVE_DISPATCH_DENIED'
            );
        } elseif (in_array($fallback, ['test', 'preproduction', 'production'], true)) {
            require_once $root . '/src/Service/AeatComviveWorkerResultRecorder.php';
            \Prisma\Sif\Service\AeatComviveWorkerResultRecorder::blocked(
                $root, $fallback, $fallbackMode, 'AEAT_COMVIVE_DISPATCH_DENIED'
            );
        }
    } else {
        // The shutdown recorder sees only the bounded machine result below.
        echo json_encode([
            'ok' => false,
            'processed' => false,
            'status' => 'BLOCKED_OR_FAILED',
            'reason' => 'AEAT_COMVIVE_DISPATCH_FAILED',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    }
    fwrite(STDERR, "AEAT_COMVIVE_WORKER_BLOCKED\n");
    exit(1);
}
