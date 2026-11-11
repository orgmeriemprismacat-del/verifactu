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
try {
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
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
    if (!$armed && isset($recorder)) {
        $recorder::blocked($root, 'AEAT_READINESS', 'AEAT_READINESS_SETUP_FAILED');
    }
    fwrite(STDERR, "POSTPAYMENT_AEAT_READINESS_BLOCKED\n");
    exit(1);
}
