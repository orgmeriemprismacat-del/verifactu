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
try {
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    if (!in_array(($config['env'] ?? null), ['development', 'preproduction'], true)
        || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)) {
        throw new \RuntimeException('DEV_ONLY');
    }
    if (getenv('SIF_POSTPAYMENT_PDF_DEV_ENABLED') !== '1') {
        $recorder::blocked($root, 'PDF', 'PDF_DEV_DISABLED');
        exit(0);
    }
    $worker = $root . '/scripts/run-document-worker-batch.php';
    if (!is_file($worker) || !is_readable($worker)) {
        $recorder::blocked($root, 'PDF', 'PDF_WORKER_UNAVAILABLE');
        exit(1);
    }
    if (!$recorder::arm($root, 'PDF')) {
        throw new \RuntimeException('Private PDF recorder unavailable');
    }
    $argv = [$worker];
    $argc = 1;
    $_SERVER['argv'] = $argv;
    $_SERVER['argc'] = $argc;
    require $worker;
} catch (\Throwable) {
    fwrite(STDERR, "POSTPAYMENT_PDF_WRAPPER_BLOCKED\n");
    exit(1);
}
