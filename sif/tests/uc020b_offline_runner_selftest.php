<?php

declare(strict_types=1);

/**
 * UC-020b CLI runner fault-injection test. Synthetic child processes only.
 * No database, network, checkout, invoice or user files are touched.
 * Run: php sif/tests/uc020b_offline_runner_selftest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if (!function_exists('proc_open')) { fwrite(STDERR, "proc_open unavailable\n"); exit(70); }

$source = __DIR__ . '/run-uc020b-offline-suite.php';
$root = sys_get_temp_dir() . '/uc020b-runner-selftest-' . bin2hex(random_bytes(8));
$testDir = $root . '/sif/tests';
if (!mkdir($testDir, 0700, true) || !copy($source, $testDir . '/run-uc020b-offline-suite.php')) {
    throw new RuntimeException('Could not prepare runner test fixture');
}
$runner = $testDir . '/run-uc020b-offline-suite.php';
$policy = $testDir . '/run-uc020b-sensitive-invoice-projection-pure.php';
$failure = $testDir . '/run-uc020b-case-registration-fakepdo.php';
file_put_contents($policy, '<?php echo "SYNTHETIC_SUCCESS" . PHP_EOL;');
file_put_contents($failure, '<?php fwrite(STDERR, str_repeat("E", 150000)); echo str_repeat("O", 150000), PHP_EOL; exit(7);');

/** @return array{int,string,string} */
function runRunner(string $runner, array $args): array
{
    $p = proc_open(array_merge([PHP_BINARY, $runner], $args), [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($p)) throw new RuntimeException('Could not launch synthetic runner');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($p), (string)$out, (string)$err];
}

$passed = 0;
$failed = 0;
function verifyRunner(bool $ok, string $label): void
{
    global $passed, $failed;
    if ($ok) { ++$passed; echo "PASS {$label}\n"; }
    else { ++$failed; fwrite(STDERR, "FAIL {$label}\n"); }
}
try {
    [$exit, $out, $err] = runRunner($runner, ['--only=run-uc020b-sensitive-invoice-projection-pure.php']);
    verifyRunner($exit === 0 && str_contains($out, 'SYNTHETIC_SUCCESS')
        && str_contains($out, '1 runners PASS / 0 FAIL'), 'single success reported');

    [$exit, $out, $err] = runRunner($runner, ['--only=run-uc020b-case-registration-fakepdo.php']);
    verifyRunner($exit === 1 && str_contains($err, 'exit=7')
        && str_contains($out, '0 runners PASS / 1 FAIL')
        && !str_contains($err, 'Fatal error'), 'huge stderr and stdout fail without deadlock or fatal');
    verifyRunner(strlen($err) <= 3500 && strlen($out) <= 120,
        'child diagnostics are capped and do not flood logs');

    [$exit, $out, $err] = runRunner($runner, ['--only=run-uc020b-approved-amount-fakepdo.php']);
    verifyRunner($exit === 1 && str_contains($err, 'Missing UC020b runner'),
        'missing runner fails closed');

    [$exit, $out, $err] = runRunner($runner, ['--only=../../etc/passwd']);
    verifyRunner($exit === 2 && str_contains($err, 'unknown test name'),
        'cannot execute caller-supplied file path');

    [$exit, $out, $err] = runRunner($runner, ['--list', '--only=run-uc020b-sensitive-invoice-projection-pure.php']);
    verifyRunner($exit === 2 && str_contains($err, 'Usage:'),
        'conflicting arguments are rejected');

    [$exit, $out, $err] = runRunner($runner, ['--list']);
    verifyRunner($exit === 0 && str_contains($out, 'run-uc020b-web-commercial-stager-fakepdo.php'),
        'fixed offline suite inventory retained');
} finally {
    foreach ([$policy, $failure, $runner] as $file) if (is_file($file)) unlink($file);
    rmdir($testDir);
    rmdir(dirname($testDir));
    rmdir($root);
}
printf("UC-020b offline runner selftest: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
