<?php

declare(strict_types=1);

/**
 * UC-009 offline gate for a complete local checkout.
 *
 * Usage: php sif/scripts/run-uc009-offline.php [--list|--uc077-candidate]
 * Only an explicit allowlist of read-only / no-database checks is executed.
 * This is NOT a MySQL, mTLS, AEAT, preproduction or production acceptance test.
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "[FAIL] CLI only\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
$checks = [
    ['Provenance and 503/PROD-OFF gate', PHP_BINARY, 'documentacio/05-proves-i-evidencies/UC-009/check-integrated-manifest.php'],
    ['Latest attempt guard PHP syntax', PHP_BINARY, '-l', 'sif/src/Service/AeatLatestSubmissionAttemptGuard.php'],
    ['Reconciliation record guard PHP syntax', PHP_BINARY, '-l', 'sif/src/Service/AeatReconciliationRecordGuard.php'],
    ['Terminal response guard PHP syntax', PHP_BINARY, '-l', 'sif/src/Service/AeatTerminalResponseConsistency.php'],
    ['Latest attempt pure and FakePDO', PHP_BINARY, 'sif/tests/run-uc009-latest-attempt-pure.php'],
    ['Frozen record linkage pure', PHP_BINARY, 'sif/tests/run-uc009-record-binding-pure.php'],
    ['Real repository frozen linkage FakePDO', PHP_BINARY, 'sif/tests/run-uc009-record-binding-pdo-no-db.php'],
    ['Terminal AEAT response pure', PHP_BINARY, 'sif/tests/run-uc009-terminal-response-pure.php'],
    ['Strict AEAT queue ID input', PHP_BINARY, 'sif/tests/run-uc009-queue-id-pure.php'],
    ['AEAT queue head exact JSON ID', PHP_BINARY, 'sif/tests/run-uc009-head-json-pure.php'],
    ['Evidence XML integrity pure', PHP_BINARY, 'sif/tests/run-uc009-evidence-pure.php'],
    ['Ledger and environment context pure', PHP_BINARY, 'sif/tests/run-uc009-ledger-pure.php'],
    ['Production release gate isolated fixture', PHP_BINARY, 'sif/tests/run-uc009-release-gate-pure.php'],
    ['Release and transport controls no database', PHP_BINARY, 'sif/tests/run-uc009-release-controls-no-db.php'],
    ['Disabled intranet entry points', PHP_BINARY, 'intranet/tests/run-uc009-panel-disabled.php'],
    ['Intranet panel static contract', PHP_BINARY, 'intranet/tests/test-uc009-panel-static.php'],
    ['Intranet access context', PHP_BINARY, 'intranet/tests/test-uc009-access-context.php'],
    ['Intranet AEAT signed client boundary pure', PHP_BINARY, 'intranet/tests/run-uc009-client-boundary-pure.php'],
    ['Intranet menu discovery', PHP_BINARY, 'intranet/tests/test-uc009-menu-discovery.php'],
    ['Prepared intranet page', PHP_BINARY, 'intranet/tests/test-uc009-prepared-page.php'],
    ['Prepared browser contract', 'node', 'intranet/tests/run-uc009-prepared-browser-contract-no-db.cjs'],
    ['Prepared browser JavaScript syntax', 'node', '--check', 'intranet/js/sif-registres-aeat.js'],
    ['PAY manifest current closure', 'node', 'sif/tests/run-uc054-release-manifest-no-db.cjs', '--check-current'],
    ['UC087 WEB/PAY declared sources', 'node', 'sif/tests/run-uc087-webpay-manifest-contract-no-db.cjs', '--require-sources'],
    ['PAY manifest self-test', 'node', 'sif/tests/run-pay-main-manifest-parity-no-db.cjs', '--self-test'],
];
if (count($argv) > 2 || (isset($argv[1]) && !in_array($argv[1], ['--list', '--uc077-candidate'], true))) {
    fwrite(STDERR, "Usage: php sif/scripts/run-uc009-offline.php [--list|--uc077-candidate]\n");
    exit(2);
}
if (($argv[1] ?? null) === '--list') {
    foreach ($checks as $index => $check) {
        echo ($index + 1) . '. ' . $check[0] . PHP_EOL;
    }
    exit(0);
}

if (($argv[1] ?? null) === '--uc077-candidate') {
    $checks[0][] = '--uc077-candidate';
}

$failed = 0;
foreach ($checks as $index => $check) {
    [$label, $binary] = $check;
    $arguments = array_slice($check, 2);
    $file = $arguments[0];
    if ($file === '-l' || $file === '--check') {
        $file = $arguments[1] ?? '';
    }
    if (!is_file($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file))) {
        fwrite(STDERR, "[FAIL] {$label}: checkout file missing: {$file}\n");
        ++$failed;
        continue;
    }

    $command = array_merge([$binary], $arguments);
    echo sprintf("[%d/%d] %s\n", $index + 1, count($checks), $label);
    $pipes = [];
    $process = @proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, $root);
    if (!is_resource($process)) {
        fwrite(STDERR, "[FAIL] {$label}: executable unavailable or proc_open disabled\n");
        ++$failed;
        continue;
    }
    fclose($pipes[0]);
    $open = [$pipes[1], $pipes[2]];
    foreach ($open as $stream) {
        stream_set_blocking($stream, false);
    }
    while ($open !== []) {
        $read = $open;
        $write = null;
        $except = null;
        $ready = @stream_select($read, $write, $except, 1);
        if ($ready === false) {
            break;
        }
        foreach ($open as $key => $stream) {
            if (in_array($stream, $read, true)) {
                $chunk = fread($stream, 8192);
                if (is_string($chunk) && $chunk !== '') {
                    fwrite($stream === $pipes[2] ? STDERR : STDOUT, $chunk);
                }
            }
            if (feof($stream)) {
                fclose($stream);
                unset($open[$key]);
            }
        }
        $open = array_values($open);
    }
    foreach ($open as $stream) {
        fclose($stream);
    }
    $status = proc_close($process);
    if ($status !== 0) {
        fwrite(STDERR, "[FAIL] {$label}: exit={$status}\n");
        ++$failed;
    }
}
echo sprintf(
    "UC-009 offline checkout gate: %d/%d checks passed, %d failed. No MySQL/AEAT/HTTP/deployment executed.\n",
    count($checks) - $failed, count($checks), $failed
);
exit($failed === 0 ? 0 : 1);
