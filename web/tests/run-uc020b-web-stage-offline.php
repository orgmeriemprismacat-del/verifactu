<?php

declare(strict_types=1);

/** Offline UC-020b WEB signed stage. No HTTP, database, SMTP or fiscal action. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    fwrite(STDERR, "CLI proc_open required.\n");
    exit(70);
}
$tests = [
    'hmac' => ['uc020b_web_stage_hmac_pure.php', false,
        'UC020b WEB stage HMAC: 32 PASS / 0 FAIL'],
    'curl-mock' => ['uc020b_web_stage_curl_failclosed_pure.php', true,
        'UC020b cURL failclosed mock: 15 PASS / 0 FAIL'],
];
$args = array_slice($argv, 1);
if ($args === ['--list']) {
    foreach ($tests as $name => [$script]) echo $name, ' ', $script, PHP_EOL;
    exit(0);
}
if (count($args) === 1 && str_starts_with($args[0], '--only=')) {
    $name = substr($args[0], 7);
    if (!array_key_exists($name, $tests)) {
        fwrite(STDERR, "Unknown UC020b stage test.\n");
        exit(64);
    }
    $tests = [$name => $tests[$name]];
} elseif ($args !== []) {
    fwrite(STDERR, "Use --list or --only=hmac|curl-mock.\n");
    exit(64);
}
$passed = 0;
$failed = 0;
foreach ($tests as $name => [$relative, $withoutIni, $expected]) {
    $test = realpath(__DIR__ . '/' . $relative);
    if ($test === false || !is_file($test) || dirname($test) !== __DIR__) {
        fwrite(STDERR, "FAIL {$name}: missing or unsafe test path\n");
        ++$failed;
        continue;
    }
    $stdoutFile = tempnam(sys_get_temp_dir(), 'uc020b-stage-out-');
    $stderrFile = tempnam(sys_get_temp_dir(), 'uc020b-stage-err-');
    if ($stdoutFile === false || $stderrFile === false) {
        if (is_string($stdoutFile)) @unlink($stdoutFile);
        if (is_string($stderrFile)) @unlink($stderrFile);
        fwrite(STDERR, "FAIL {$name}: cannot capture output\n");
        ++$failed;
        continue;
    }
    @chmod($stdoutFile, 0600);
    @chmod($stderrFile, 0600);
    try {
        $command = array_merge([PHP_BINARY], $withoutIni ? ['-n'] : [], [$test]);
        if ($name === 'curl-mock') {
            $command = [PHP_BINARY, '-n', '-d',
                'disable_functions=curl_init,curl_setopt_array,curl_exec,curl_getinfo,curl_close', $test];
        }
        $pipes = [];
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['file', $stdoutFile, 'w'],
            2 => ['file', $stderrFile, 'w'],
        ], $pipes, __DIR__);
        if (!is_resource($process)) {
            fwrite(STDERR, "FAIL {$name}: child unavailable\n");
            ++$failed;
            continue;
        }
        fclose($pipes[0]);
        $exitCode = proc_close($process);
        $stdout = file_get_contents($stdoutFile, false, null, 0, 131072);
        $stderr = file_get_contents($stderrFile, false, null, 0, 1024);
        $output = is_string($stdout) ? trim($stdout) : '';
        $lines = preg_split('/\R/', $output);
        $summary = is_array($lines) && $lines !== [] ? (string) end($lines) : '';
        $ok = $exitCode === 0 && $summary === $expected
            && filesize($stdoutFile) <= 131072 && filesize($stderrFile) === 0;
        if ($ok) {
            ++$passed;
            echo "PASS {$name}: {$summary}\n";
        } else {
            ++$failed;
            fwrite(STDERR, "FAIL {$name}: child exit={$exitCode}, summary=" . substr($summary, 0, 200) . "\n");
            if (is_string($stderr) && $stderr !== '') fwrite(STDERR, substr($stderr, 0, 1024) . "\n");
        }
    } finally {
        @unlink($stdoutFile);
        @unlink($stderrFile);
    }
}
printf("UC020b native offline WEB staging: %d runners PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 && $passed === count($tests) ? 0 : 1);
