<?php

declare(strict_types=1);

/**
 * UC-030 reuses the canonical UC-074 approval / UC-075 cancellation circuit.
 * Fixed offline allowlist: real services with PDO/transport doubles, local
 * codecs and file sessions. No database server, AEAT or SMTP is started.
 * --require-recovery also executes discovery, reviewed continuation and the
 * shared UC030/031 composition (real writers, FIFO, metrics and recovery)
 * with SQLite memory and a synthetic transport. It never activates live gates.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
if (!in_array(array_slice($argv, 1), [[], ['--require-recovery']], true)) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc030-offline.php [--require-recovery]\n");
    exit(2);
}

foreach (['dom', 'mbstring', 'pdo'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "NO EXECUTAT: missing PHP extension {$extension}\n");
        exit(2);
    }
}
if (!is_callable('proc_open')) {
    fwrite(STDERR, "NO EXECUTAT: proc_open is required for isolated offline runners\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
$requireRecovery = count($argv) === 2;
$runners = [
    'sif/tests/run-uc075-cancellation-no-db.php',
    'sif/tests/run-uc075-cancellation-origin-no-db.php',
    'sif/tests/run-uc075-approved-command-no-db.php',
    'sif/tests/run-uc075-execution-context-no-db.php',
    'sif/tests/run-uc075-recovery-status-no-db.php',
    'sif/tests/run-uc074-service-legacy-default-deny-no-db.php',
    'sif/tests/run-uc074-fiscal-record-http-contract-no-db.php',
    'intranet/tests/test-uc075-cancellation-access.php',
    'intranet/tests/test-uc075-cancellation-workspace.php',
    'intranet/tests/test-uc075-cancellation-readback.php',
    'intranet/tests/test-uc075-invoice-selection.php',
    'intranet/tests/test-uc075-session-durability.php',
    'sif/tests/run-uc030-rejected-cancellation-boundary-no-db.php',
    'sif/tests/run-uc075-common-case-no-db.php',
    'sif/tests/run-uc030-review-api-no-db.php',
];
if ($requireRecovery) {
    $runners[] = 'sif/tests/run-uc030-reviewed-continuation-no-db.php';
    $runners[] = 'sif/tests/run-uc030-discovery-no-db.php';
    $runners[] = 'sif/tests/run-uc030-031-composition-no-db.php';
}
foreach ($runners as $runner) {
    if (!is_file($root . '/' . $runner)) {
        fwrite(STDERR, "NO EXECUTAT: missing reviewed runner {$runner}\n");
        exit(2);
    }
}

$passed = $failed = $notExecuted = 0;
foreach ($runners as $runner) {
    $command = [PHP_BINARY];
    // Keep extensions when a local PHP runtime uses an explicit ini file.
    $ini = php_ini_loaded_file();
    if (is_string($ini) && $ini !== '') {
        array_push($command, '-c', $ini);
    }
    $command[] = $root . '/' . $runner;
    echo "\n[RUN] {$runner}\n";
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $root);
    if (!is_resource($process)) {
        echo "[NO EXECUTAT] Could not start {$runner}\n";
        ++$notExecuted;
        continue;
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $code = proc_close($process);
    echo is_string($output) ? $output : "[FAIL] Could not capture runner output\n";
    if ($code === 0 && is_string($output) && $output !== '') {
        ++$passed;
    } elseif ($code === 2) {
        ++$notExecuted;
    } else {
        ++$failed;
    }
    echo "[EXIT] {$code}\n";
}

echo "\nUC-030 offline runners: {$passed} PASS / {$failed} FAIL / {$notExecuted} NO EXECUTAT\n";
echo "Scope: local safety/contract checks; no MySQL locks, real HTTP, browser, AEAT or hosting qualification.\n";
echo $requireRecovery
    ? "Reviewed continuation exercised with an explicit synthetic policy; live defaults remain OFF.\n"
    : "Reviewed continuation not executed in this mode; use --require-recovery for the complete local circuit.\n";
exit($failed > 0 ? 1 : ($notExecuted > 0 ? 2 : 0));
