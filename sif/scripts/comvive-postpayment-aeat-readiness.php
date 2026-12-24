<?php

declare(strict_types=1);

/**
 * PAY-DEV Comvive no-argument AEAT readiness check.
 * Completely read-only: no fiscal worker dispatch, SQL write or AEAT request,
 * PDF generation, notification claim or SMTP send. The canonical preflight
 * checks runtime, fiscal contract/chain, queue and F3 scope.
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
    $stage = 'REPORT_ARM';
    if (!$recorder::arm($root, 'AEAT_READINESS')) {
        throw new \RuntimeException('Private AEAT readiness recorder unavailable');
    }
    $armed = true;
    $stage = 'CANONICAL_PREFLIGHT';
    $argv = [$preflight];
    $argc = 1;
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $preflight; // exits with the preflight's read-only result
} catch (\Throwable) {
    // Comvive may not persist stdout or the private JSON if the runtime
    // path is wrong or the FTP/cron user cannot write there. Expose a
    // bounded, redacted code on BOTH output channels to distinguish the
    // bootstrap phase from a failed fiscal/AEAT preflight. No exception
    // messages, paths, credentials, database rows or SOAP data are leaked.
    $reason = match ($stage) {
        'CONFIG_BOOTSTRAP' => 'AEAT_READINESS_CONFIG_BOOTSTRAP_FAILED',
        'REPORT_ARM' => 'AEAT_READINESS_REPORT_ARM_FAILED',
        'CANONICAL_PREFLIGHT' => 'AEAT_READINESS_PREFLIGHT_BOOTSTRAP_FAILED',
        default => 'AEAT_READINESS_SETUP_FAILED',
    };
    if (!$armed && $recorder !== null) {
        $recorder::blocked($root, 'AEAT_READINESS', $reason);
    }
    echo json_encode([
        'ok' => false,
        'technical_ready' => false,
        'aeat_send_enabled' => null,
        'ready_to_send' => false,
        'status' => 'BLOCKED_OR_FAILED',
        'stage' => $stage,
        'reason' => $reason,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    fwrite(STDERR, $reason . "\n");
    exit(1);
}
