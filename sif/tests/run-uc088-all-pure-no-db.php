<?php

declare(strict_types=1);

/**
 * One deterministic UC-088 entry point for all existing no-DB contracts.
 * Each runner is isolated: one early failure must not hide the next result.
 * This script never opens a fiscal database, calls Redsys or issues an F1.
 */
$cases = [
    'run-uc088-multiconcept-contract-no-db.php',
    'run-uc088-worker-boundary-wiring-static.php',
    'run-uc088-routing-corners-no-db.php',
    'run-uc088-mixed-receipt-no-db.php',
    'run-uc088-multi-issued-invoice-projection-no-db.php',
    'run-uc088-fiscal-document-reader-no-db.php',
    'run-uc088-shared-fiscal-documents-no-db.php',
];

$passed = 0;
$failed = [];
foreach ($cases as $case) {
    $path = __DIR__ . DIRECTORY_SEPARATOR . $case;
    if (!is_file($path)) {
        $failed[] = $case . ': missing test file';
        fwrite(STDERR, "FAIL {$case}: missing file\n");
        continue;
    }
    $pipes = [];
    try {
        $proc = proc_open(
            [PHP_BINARY, $path],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__)
        );
    } catch (\Throwable $e) {
        $failed[] = $case . ': cannot launch PHP child';
        fwrite(STDERR, "FAIL {$case}: cannot launch child\n");
        continue;
    }
    if (!is_resource($proc)) {
        $failed[] = $case . ': cannot launch PHP child';
        fwrite(STDERR, "FAIL {$case}: cannot launch child\n");
        continue;
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);
    if (is_string($stdout) && $stdout !== '') {
        fwrite(STDOUT, $stdout);
    }
    if (is_string($stderr) && $stderr !== '') {
        fwrite(STDERR, $stderr);
    }
    if ($exitCode !== 0) {
        $failed[] = $case . ': exit ' . $exitCode;
        fwrite(STDERR, "FAIL {$case} (exit {$exitCode})\n");
        continue;
    }
    ++$passed;
    fwrite(STDOUT, "PASS {$case}\n");
}

fwrite(STDOUT, sprintf(
    "UC-088 all pure runners: %d PASS, %d FAIL (no DB; no E2E)\n",
    $passed,
    count($failed)
));
exit($failed === [] ? 0 : 1);
