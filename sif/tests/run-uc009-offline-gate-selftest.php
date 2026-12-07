<?php

declare(strict_types=1);

/**
 * Offline self-test for the UC-009 25-command orchestrator.
 *
 * Copies the actual runner and invokes it against throwaway PHP/Node stubs.
 * NEVER executes a fiscal service, database query or AEAT request.
 * Usage: php sif/tests/run-uc009-offline-gate-selftest.php
 */
$root = dirname(__DIR__, 2);
$runnerPath = $root . '/sif/scripts/run-uc009-offline.php';
$runner = @file_get_contents($runnerPath);
if (!is_string($runner)) {
    fwrite(STDERR, "[FAIL] UC009 offline runner unavailable\n");
    exit(1);
}
if (!function_exists('proc_open')) {
    fwrite(STDERR, "[INFRASTRUCTURE FAIL] PHP proc_open unavailable\n");
    exit(2);
}
if (preg_match_all(
    '~^\s*\[\'[^\']+\',\s*(?:PHP_BINARY|\'node\'),\s*(?:\'(?:-l|--check)\',\s*)?\'([^\']+)\'~m',
    $runner,
    $matches
) !== 25 || count(array_unique($matches[1])) !== 25) {
    fwrite(STDERR, "[FAIL] UC009 runner command list changed; review self-test fixtures\n");
    exit(1);
}

$tmp = sys_get_temp_dir() . '/uc009-offline-gate-' . bin2hex(random_bytes(8));
$passed = 0;
$failed = 0;

$remove = static function (string $directory) use (&$remove): void {
    if (is_link($directory) || is_file($directory)) {
        unlink($directory);
        return;
    }
    if (is_dir($directory)) {
        foreach (new FilesystemIterator($directory) as $child) {
            $remove($child->getPathname());
        }
        rmdir($directory);
    }
};
$write = static function (string $relative, string $content) use ($tmp): void {
    $path = $tmp . '/' . $relative;
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true) && !is_dir(dirname($path))) {
        throw new RuntimeException('Cannot create self-test fixture directory');
    }
    if (file_put_contents($path, $content) !== strlen($content)) {
        throw new RuntimeException('Could not write fixture');
    }
};
$run = static function (array $args) use ($tmp): array {
    $process = proc_open([PHP_BINARY, 'sif/scripts/run-uc009-offline.php', ...$args], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes, $tmp);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start test runner');
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    return [$status, $out, $err];
};
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    if ($ok) {
        echo "[PASS] {$name}\n";
        ++$passed;
    } else {
        fwrite(STDERR, "[FAIL] {$name}\n");
        ++$failed;
    }
};

try {
    $write('sif/scripts/run-uc009-offline.php', $runner);
    foreach ($matches[1] as $path) {
        $stub = str_ends_with($path, '.php')
            ? "<?php echo 'UC009_STUB_PASS\\n';\n"
            : "console.log('UC009_STUB_PASS');\n";
        $write($path, $stub);
    }

    [$exit, $out, $err] = $run(['--list']);
    $check('--list enumerates exactly 25 checks', $exit === 0 && $err === ''
        && count(preg_grep('/^\d+\. /', explode("\n", $out))) === 25);

    [$exit, $out, $err] = $run([]);
    $check('25 child processes succeed in isolated fixture', $exit === 0 && $err === ''
        && str_contains($out, '25/25 checks passed, 0 failed'));

    $write('documentacio/05-proves-i-evidencies/UC-009/check-integrated-manifest.php',
        '<?php if (($argv[1] ?? null) !== "--uc077-candidate") { exit(43); } echo "CANDIDATE_FLAG_FORWARDED";');
    [$exit, $out, $err] = $run(['--uc077-candidate']);
    $check('explicit candidate flag reaches only the provenance child', $exit === 0 && $err === ''
        && str_contains($out, 'CANDIDATE_FLAG_FORWARDED'));
    [$exit, $out, $err] = $run([]);
    $check('default runner keeps historical mode', $exit === 1
        && str_contains($err, 'Provenance and 503/PROD-OFF gate: exit=43'));
    $write('documentacio/05-proves-i-evidencies/UC-009/check-integrated-manifest.php', "<?php echo 'UC009_STUB_PASS\\n';\n");

    $write('sif/tests/run-uc009-evidence-pure.php', "<?php fwrite(STDERR, 'SYNTHETIC_FAILURE\\n'); exit(42);\n");
    [$exit, $out, $err] = $run([]);
    $check('child exit 42 propagates as gate exit 1', $exit === 1
        && str_contains($out, '24/25 checks passed, 1 failed')
        && str_contains($err, 'SYNTHETIC_FAILURE')
        && str_contains($err, '[FAIL] Evidence XML integrity pure: exit=42'));
    $write('sif/tests/run-uc009-evidence-pure.php', "<?php echo 'UC009_STUB_PASS\\n';\n");

    unlink($tmp . '/intranet/tests/test-uc009-menu-discovery.php');
    [$exit, $out, $err] = $run([]);
    $check('missing checkout file fails closed', $exit === 1
        && str_contains($out, '24/25 checks passed, 1 failed')
        && str_contains($err, 'checkout file missing'));
    $write('intranet/tests/test-uc009-menu-discovery.php', "<?php echo 'UC009_STUB_PASS\\n';\n");

    [$exit, $out, $err] = $run(['--unsafe-option']);
    $check('unknown arguments are rejected', $exit === 2
        && str_contains($err, 'Usage:'));

    $write('sif/src/Service/AeatLatestSubmissionAttemptGuard.php', "<?php syntax error\n");
    [$exit, $out, $err] = $run([]);
    $check('PHP lint failure propagates', $exit === 1
        && str_contains($out, '24/25 checks passed, 1 failed')
        && str_contains($err, '[FAIL] Latest attempt guard PHP syntax: exit='));
} catch (Throwable $error) {
    ++$failed;
    fwrite(STDERR, '[FAIL] UC009 self-test infrastructure: ' . $error->getMessage() . "\n");
} finally {
    $remove($tmp);
}

echo "UC-009 offline gate SELF-TEST (stubs only): {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 && $passed === 8 ? 0 : 1);
