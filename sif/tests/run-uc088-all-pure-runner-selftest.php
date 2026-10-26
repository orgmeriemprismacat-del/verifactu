<?php

declare(strict_types=1);

// Test the TEST RUNNER, not fiscal settlement. Disposable synthetic PHP children.
// Enforce a deadline so a blocked stdout/stderr pipe fails rather than hanging CI.
$names = [
    'run-uc088-multiconcept-contract-no-db.php',
    'run-uc088-worker-boundary-wiring-static.php',
    'run-uc088-routing-corners-no-db.php',
    'run-uc088-mixed-receipt-no-db.php',
    'run-uc088-multi-issued-invoice-projection-no-db.php',
    'run-uc088-fiscal-document-reader-no-db.php',
    'run-uc088-shared-fiscal-documents-no-db.php',
];
$root = sys_get_temp_dir() . '/uc088-runner-' . bin2hex(random_bytes(8));
$tests = $root . '/sif/tests';
if (!mkdir($tests, 0700, true) || !copy(__DIR__ . '/run-uc088-all-pure-no-db.php', $tests . '/run-uc088-all-pure-no-db.php')) {
    throw new RuntimeException('UC-088 runner self-test cannot create temporary fixture');
}
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('UC-088 runner self-test FAIL: ' . $name);
    ++$passed;
};
$run = static function (int $expected, string $label) use ($tests, $root, $check): array {
    $stdout = $root . '/stdout.log';
    $stderr = $root . '/stderr.log';
    $proc = proc_open(
        [PHP_BINARY, $tests . '/run-uc088-all-pure-no-db.php'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $stdout, 'w'], 2 => ['file', $stderr, 'w']],
        $pipes,
        $root
    );
    if (!is_resource($proc)) throw new RuntimeException('UC-088 self-test could not launch aggregate');
    $started = microtime(true);
    do {
        $state = proc_get_status($proc);
        if (!$state['running']) break;
        if (microtime(true) - $started >= 8) {
            proc_terminate($proc);
            proc_close($proc);
            throw new RuntimeException('UC-088 aggregate deadlocked on ' . $label);
        }
        usleep(10000);
    } while (true);
    $closed = proc_close($proc);
    $exit = $closed < 0 ? (int) $state['exitcode'] : $closed;
    $output = file_get_contents($stdout);
    $errors = file_get_contents($stderr);
    $check($exit === $expected, $label . ' exit code ' . $exit);
    return [(string) $output, (string) $errors];
};
try {
    foreach ($names as $name) file_put_contents($tests . '/' . $name, "<?php echo 'CHILD_PASS\\n';\n");
    // The old sequential stream_get_contents() hangs on 256KiB stderr.
    file_put_contents($tests . '/' . $names[0], "<?php fwrite(STDOUT, str_repeat('O', 262144)); fwrite(STDERR, str_repeat('E', 262144)); echo 'DONE';\n");
    [$out, $err] = $run(0, 'large stdout + stderr');
    $check(str_contains($out, '7 PASS, 0 FAIL'), 'seven synthetic children reported');
    $check(substr_count($out, 'PASS run-uc088-') === 7, 'all seven children reached');
    $check(str_contains($out, str_repeat('O', 262144)) && str_contains($err, str_repeat('E', 262144)), 'both output pipes fully drained');

    file_put_contents($tests . '/' . $names[2], "<?php fwrite(STDERR, 'synthetic failure'); exit(9);\n");
    [$out, $err] = $run(1, 'one child failure');
    $check(str_contains($out, '6 PASS, 1 FAIL'), 'one failure counted');
    $check(str_contains($out, 'PASS ' . $names[6]), 'continues past failed child');
    $check(str_contains($err, 'exit 9'), 'child exit retained in diagnostics');

    unlink($tests . '/' . $names[6]);
    [$out, $err] = $run(1, 'missing and failed children');
    $check(str_contains($out, '5 PASS, 2 FAIL'), 'missing child and failure counted');
    $check(str_contains($err, $names[6] . ': missing file'), 'missing path retained in diagnostics');
} finally {
    foreach (glob($tests . '/*') ?: [] as $path) unlink($path);
    foreach (['stdout.log', 'stderr.log'] as $name) if (is_file($root . '/' . $name)) unlink($root . '/' . $name);
    rmdir($tests);
    rmdir($root . '/sif');
    rmdir($root);
}
echo "UC-088 aggregate runner self-test: {$passed} PASS, 0 FAIL (synthetic children, no DB)\n";
