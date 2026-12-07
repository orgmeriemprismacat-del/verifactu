<?php

declare(strict_types=1);

// UC-054 CLI bootstrap regression: actual preflight subprocess, without
// database, SOAP, filesystem mutations, customer data or credentials.
$script = dirname(__DIR__) . '/scripts/preflight-aeat-worker.php';
$missingSecretsFile = __DIR__ . '/uc054-private-ini-must-not-exist.ini';
if (file_exists($missingSecretsFile)) {
    fwrite(STDERR, '[FAIL] UC054 intentionally missing fixture unexpectedly exists.' . PHP_EOL);
    exit(1);
}

$cases = [
    ['attempts_zero', ['SIF_AEAT_MAX_ATTEMPTS' => '0']],
    ['attempts_whitespace', ['SIF_AEAT_MAX_ATTEMPTS' => ' ']],
    ['attempts_text', ['SIF_AEAT_MAX_ATTEMPTS' => 'invalid']],
    ['attempts_overflow', ['SIF_AEAT_MAX_ATTEMPTS' => '99999999999999999999999999']],
    ['backoff_zero', ['SIF_AEAT_BASE_RETRY_SECONDS' => '0']],
    ['inverted_backoff', ['SIF_AEAT_BASE_RETRY_SECONDS' => '120', 'SIF_AEAT_MAX_RETRY_SECONDS' => '60']],
    ['stale_seconds_1', ['SIF_AEAT_STALE_LOCK_SECONDS' => '1']],
    ['stale_seconds_59', ['SIF_AEAT_STALE_LOCK_SECONDS' => '59']],
    ['stale_seconds_0', ['SIF_AEAT_STALE_LOCK_SECONDS' => '0']],
    ['stale_seconds_spaced', ['SIF_AEAT_STALE_LOCK_SECONDS' => ' 60 ']],
    ['stale_seconds_non_numeric', ['SIF_AEAT_STALE_LOCK_SECONDS' => 'invalid']],
    ['stale_seconds_overflow', ['SIF_AEAT_STALE_LOCK_SECONDS' => '99999999999999999999999999']],
    ['malformed_private_ini', ['SIF_RUNTIME_SECRETS_FILE' => __DIR__ . '/fixtures/uc054-malformed-runtime-secrets.ini']],
];
$failed = 0;
foreach ($cases as [$name, $changes]) {
    $env = getenv();
    if (!is_array($env)) {
        fwrite(STDERR, '[FAIL] UC054 cannot inspect test environment.' . PHP_EOL);
        exit(1);
    }
    foreach (['SIF_AEAT_MAX_ATTEMPTS', 'SIF_AEAT_BASE_RETRY_SECONDS', 'SIF_AEAT_MAX_RETRY_SECONDS', 'SIF_AEAT_STALE_LOCK_SECONDS'] as $key) {
        unset($env[$key]);
    }
    $env['SIF_ENV'] = 'local';
    $env['SIF_RUNTIME_SECRETS_FILE'] = $missingSecretsFile;
    $env['SIF_AEAT_CERT_PASSWORD'] = 'UC054_PRIVATE_CANARY_MUST_NOT_APPEAR';
    foreach ($changes as $key => $value) {
        $env[$key] = $value;
    }
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', $script], $spec, $pipes, dirname(__DIR__), $env);
    if (!is_resource($process)) {
        fwrite(STDERR, '[FAIL] UC054 could not start isolated CLI.' . PHP_EOL);
        exit(1);
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $payload = is_string($stdout) ? json_decode($stdout, true) : null;
    $ok = $exitCode === 1
        && is_array($payload)
        && ($payload['ok'] ?? null) === false
        && ($payload['ready_to_send'] ?? null) === false
        && ($payload['checks']['config_ready'] ?? null) === false
        && ($payload['checks']['schema_ready'] ?? null) === false
        && ($payload['alerts'] ?? null) === ['CONFIGURATION_INVALID']
        && ($payload['configuration_error'] ?? null) === 'AEAT_CONFIGURATION_CHECK_FAILED'
        && array_key_exists('queue', $payload)
        && $payload['queue'] === null
        && array_key_exists('invoice_type_scope', $payload)
        && $payload['invoice_type_scope'] === null
        && $stderr === ''
        && strpos($stdout, 'UC054_PRIVATE_CANARY_MUST_NOT_APPEAR') === false
        && strpos($stdout, $missingSecretsFile) === false;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . 'UC054 redacted bootstrap ' . $name . PHP_EOL;
    if (!$ok) {
        $failed++;
    }
}
exit($failed === 0 ? 0 : 1);
