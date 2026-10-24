<?php

declare(strict_types=1);

/**
 * UC-020/020a offline PHP smoke suite for a complete checkout of PR #1306.
 * Read-only synthetic fixtures: no MySQL, HTTP, Redsys, SMTP or AEAT.
 * Actions are not required. Missing tests and non-zero exits fail the suite.
 * php sif/tests/run-uc020-integration-offline-suite.php [--list|--only=NAME]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__, 2);
$tests = [
    'ap-policy' => ['sif/tests/run-uc020a-policy-sql-parity-offline.php', false],
    'ap-history-pdo' => ['sif/tests/run-uc020a-history-pdo-failclosed-offline.php', false],
    'ap-historical-price' => ['sif/tests/run-uc020a-historical-tariff-id-bounds-offline.php', false],
    'ap-pdo-modes' => ['sif/tests/run-uc020a-pdo-modes-offline.php', false],
    'commercial-pdo' => ['sif/tests/run-uc020-commercial-pdo-no-db.php', false],
    'commercial-balance' => ['sif/tests/run-uc020-course-balance-pdo-offline.php', false],
    'commercial-balance-property' => ['sif/tests/run-uc020-balance-conservation-property-offline.php', false],
    'discount-repository' => ['sif/tests/run-uc020-discount-repo-failclosed-offline.php', false],
    'discount-sqlstate' => ['sif/tests/run-uc020-discount-sqlstate-offline.php', false],
    'enrollment-lock' => ['sif/tests/run-uc020-enrollment-payment-lock-pdo-offline.php', false],
    'payment-source-block' => ['sif/tests/run-uc020-payment-source-block-pdo-offline.php', false],
    'pay-guards' => ['sif/tests/run-uc020-pay-guards-composed-pdo-offline.php', false],
    'payment-preflight' => ['sif/tests/run-uc020-payment-preflight-composed-pdo-offline.php', false],
    'school-payer' => ['sif/tests/run-uc020-school-payer-guard-pdo-offline.php', false],
    'web-history' => ['web/tests/uc020a_history_lookup_failclosed_offline_test.php', true],
    'web-preview' => ['web/tests/uc020_preview_error_http_503_offline.php', true],
];

$args = array_slice($argv, 1);
$only = null;
$list = false;
foreach ($args as $arg) {
    if ($arg === '--list' && !$list && $only === null) {
        $list = true;
    } elseif (str_starts_with($arg, '--only=') && !$list && $only === null) {
        $only = substr($arg, 7);
        if ($only === '' || !array_key_exists($only, $tests)) {
            fwrite(STDERR, "Unknown UC-020 runner. Use --list.\n");
            exit(64);
        }
    } else {
        fwrite(STDERR, "Invalid arguments. Use --list or --only=NAME.\n");
        exit(64);
    }
}
if ($list) {
    foreach ($tests as $name => [$file]) {
        echo $name, ' ', $file, PHP_EOL;
    }
    echo count($tests), " registered offline runners\n";
    exit(0);
}
if ($only !== null) {
    $tests = [$only => $tests[$only]];
}
if (!function_exists('proc_open')) {
    fwrite(STDERR, "proc_open unavailable; tests not executed.\n");
    exit(70);
}

$passed = 0;
$failed = 0;
foreach ($tests as $name => [$relative, $withoutIni]) {
    $file = realpath($root . DIRECTORY_SEPARATOR . $relative);
    if ($file === false || !is_file($file)
        || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
        fwrite(STDERR, "FAIL {$name}: missing or unsafe test file\n");
        ++$failed;
        continue;
    }
    $command = array_merge([PHP_BINARY], $withoutIni ? ['-n'] : [], [$file]);
    // Drain stdout while the child writes stderr to a private temp file.
    // Reading two blocking pipes sequentially can deadlock if the child
    // fills the stderr pipe before stdout closes (large failure suites).
    $errorLog = tempnam(sys_get_temp_dir(), 'uc020-offline-');
    if ($errorLog === false) {
        fwrite(STDERR, "FAIL {$name}: cannot allocate private error capture\n");
        ++$failed;
        continue;
    }
    @chmod($errorLog, 0600);
    $pipes = [];
    $proc = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['file', $errorLog, 'w'],
    ], $pipes, $root);
    if (!is_resource($proc)) {
        @unlink($errorLog);
        fwrite(STDERR, "FAIL {$name}: unable to start PHP child\n");
        ++$failed;
        continue;
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($proc);
    $stderr = file_get_contents($errorLog, false, null, 0, 1200);
    @unlink($errorLog);
    $lines = preg_split('/\R/', trim((string)$stdout));
    $last = is_array($lines) && $lines !== [] ? (string)end($lines) : '';
    // Bound diagnostic output; a faulty child may print an enormous line.
    if (strlen($last) > 240) $last = substr($last, -240);
    if ($exit === 0) {
        ++$passed;
        echo 'PASS ', $name, ': ', $last, PHP_EOL;
    } else {
        ++$failed;
        fwrite(STDERR, "FAIL {$name}: exit={$exit} {$last}\n");
        if ($stderr !== false && $stderr !== '') {
            fwrite(STDERR, substr($stderr, 0, 1200) . PHP_EOL);
        }
    }
}
printf("UC-020 integrated offline PHP suite: %d runners PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 && $passed === count($tests) ? 0 : 1);
