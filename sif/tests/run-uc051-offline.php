<?php
declare(strict_types=1);

// No test bootstrap/config/PDO connection. Every child is a driver-free runner.
if (PHP_SAPI !== 'cli' || !function_exists('proc_open') || !extension_loaded('pdo') || !extension_loaded('openssl')) {
    fwrite(STDERR, "UC-051 infrastructure unavailable: PHP CLI, proc_open, PDO and OpenSSL required. No tests executed.\n");
    exit(2);
}
$runners = [
    'run-uc051-signature-offline.php',
    'run-uc051-signed-json-shapes-no-db.php',
    'run-uc051-generic-intent-source-no-db.php',
    'run-uc051-generic-endpoint-no-db.php',
    'run-uc051-generic-error-boundary-no-db.php',
    'run-uc051-callback-recovery-no-db.php',
    'run-uc051-canonical-review-replay-no-db.php',
    'run-uc051-callback-boundary-no-db.php',
    'run-uc063-offline.php',
];
$failed = 0;
foreach ($runners as $runner) {
    $process = proc_open([PHP_BINARY, __DIR__ . '/' . $runner],
        [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot launch ' . $runner);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    echo $stdout;
    if ($stderr !== '') fwrite(STDERR, $stderr);
    if ($exit !== 0 || $stderr !== '') $failed++;
}
echo 'UC-051 offline runners: ', count($runners) - $failed, '/', count($runners), " PASS; no HTTP/MySQL/bank.\n";
exit($failed === 0 ? 0 : 1);
