<?php

declare(strict_types=1);

/**
 * Stable Comvive no-argument launcher for PAY-DEV AEAT TEST.
 *
 * The canonical implementation remains run-aeat-worker.php. This launcher
 * delegates to the existing DEV-only Comvive wrapper that injects --send-test,
 * validates the environment and explicit send authorization, and stores its
 * sanitized result in private/logs/postpayment-aeat-test-last.json.
 *
 * Not a production shortcut. Production needs an independently reviewed
 * CLI wrapper, certificate, endpoint and fiscal release gate.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
    } else {
        fwrite(STDERR, "AEAT_COMVIVE_LAUNCHER_NO_ARGUMENTS_ONLY\n");
    }
    exit(1);
}

$worker = __DIR__ . '/comvive-postpayment-aeat-test.php';
if (!is_file($worker) || is_link($worker) || !is_readable($worker)) {
    fwrite(STDERR, "AEAT_COMVIVE_WRAPPER_UNAVAILABLE\n");
    exit(1);
}
$argv = [$worker];
$argc = 1;
$_SERVER['argv'] = $argv;
$_SERVER['argc'] = 1;
require $worker;
