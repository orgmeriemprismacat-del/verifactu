<?php

declare(strict_types=1);

/**
 * PAY-DEV Comvive no-argument AEAT readiness check.
 * Completely read-only: no fiscal worker dispatch, SQL write or AEAT request,
 * PDF generation, notification claim or SMTP send. The canonical preflight
 * checks runtime, all migration hashes/columns, queue and F3 scope.
 * Private sanitized result: private/logs/postpayment-aeat-readiness-last.json.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__);
$armed = false;
$recorder = null;
$stage = 'RECORDER_BOOTSTRAP';
try {
    // This file is isolated from configuration and the AEAT network, so a
    // missing/broken runtime INI can still be recorded before SIF loads it.
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $stage = 'CONFIG_BOOTSTRAP';
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new \RuntimeException('DEV_ONLY');
    }
    if (($config['aeat']['mode'] ?? null) !== 'test') {
        $recorder::blocked($root, 'AEAT_READINESS', 'AEAT_MODE_NOT_TEST');
        exit(1);
    }
    $preflight = $root . '/scripts/preflight-aeat-worker.php';
    if (!is_file($preflight) || is_link($preflight) || !is_readable($preflight)) {
        $recorder::blocked($root, 'AEAT_READINESS', 'AEAT_PREFLIGHT_UNAVAILABLE');
        exit(1);
    }
    if (!$recorder::arm($root, 'AEAT_READINESS')) {
        throw new \RuntimeException('Private AEAT readiness recorder unavailable');
    }
    $armed = true;
    $argv = [$preflight];
    $argc = 1;
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $preflight; // exits with the preflight's read-only result
} catch (\Throwable) {
    if (!$armed && $recorder !== null) {
        $reason = $stage === 'CONFIG_BOOTSTRAP'
            ? 'AEAT_READINESS_CONFIG_BOOTSTRAP_FAILED'
            : 'AEAT_READINESS_SETUP_FAILED';
        $recorder::blocked($root, 'AEAT_READINESS', $reason);
    }
    fwrite(STDERR, "POSTPAYMENT_AEAT_READINESS_BLOCKED\n");
    exit(1);
}
