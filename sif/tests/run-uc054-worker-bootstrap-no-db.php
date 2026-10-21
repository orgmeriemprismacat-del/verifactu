<?php

declare(strict_types=1);

// UC-054/UC-009 dependency. Test the actual worker CLI's config failure path,
// before SOAP/DB; a synthetic INI fixture contains no credentials.
$script = dirname(__DIR__) . '/scripts/run-aeat-worker.php';
$missing = __DIR__ . '/uc054-worker-private-ini-must-not-exist.ini';
if (is_file($missing)) {
    fwrite(STDERR, '[FAIL] Unexpected private fixture exists.' . PHP_EOL);
    exit(1);
}
$cases = [
    ['attempts_zero', ['SIF_AEAT_MAX_ATTEMPTS' => '0']],
    ['attempts_whitespace', ['SIF_AEAT_MAX_ATTEMPTS' => ' ']],
    ['attempts_decimal', ['SIF_AEAT_MAX_ATTEMPTS' => '1.5']],
    ['attempts_overflow', ['SIF_AEAT_MAX_ATTEMPTS' => '999999999999999999999999999']],
    ['base_retry_zero', ['SIF_AEAT_BASE_RETRY_SECONDS' => '0']],
    ['inverted_retry', ['SIF_AEAT_BASE_RETRY_SECONDS' => '90', 'SIF_AEAT_MAX_RETRY_SECONDS' => '60']],
    ['malformed_private_ini', ['SIF_RUNTIME_SECRETS_FILE' => __DIR__ . '/fixtures/uc054-malformed-runtime-secrets.ini']],
];
$failures = 0;
foreach ($cases as [$name, $override]) {
    $environment = getenv();
    if (!is_array($environment)) {
        fwrite(STDERR, '[FAIL] Unable to inspect test environment.' . PHP_EOL);
        exit(1);
    }
    foreach (['SIF_AEAT_MAX_ATTEMPTS', 'SIF_AEAT_BASE_RETRY_SECONDS', 'SIF_AEAT_MAX_RETRY_SECONDS'] as $variable) {
        unset($environment[$variable]);
    }
    $environment['SIF_ENV'] = 'local';
    $environment['SIF_RUNTIME_SECRETS_FILE'] = $missing;
    $environment['SIF_AEAT_CERT_PASSWORD'] = 'UC054_WORKER_SECRET_MUST_NOT_APPEAR';
    foreach ($override as $key => $value) {
        $environment[$key] = $value;
    }
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=stderr', $script, '--send-test'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
        $environment
    );
    if (!is_resource($process)) {
        fwrite(STDERR, '[FAIL] Unable to start isolated worker CLI.' . PHP_EOL);
        exit(1);
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $ok = $status === 1
        && $stdout === ''
        && $stderr === "AEAT worker configuration invalid; no record was sent.\n"
        && !str_contains($stderr, $missing)
        && !str_contains($stderr, 'uc054-malformed-runtime-secrets.ini')
        && !str_contains($stderr, 'UC054_WORKER_SECRET_MUST_NOT_APPEAR');
    echo ($ok ? '[PASS] ' : '[FAIL] ') . 'UC054 worker bootstrap ' . $name . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}
exit($failures === 0 ? 0 : 1);
