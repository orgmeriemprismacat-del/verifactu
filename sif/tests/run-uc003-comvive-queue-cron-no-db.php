<?php

declare(strict_types=1);

/**
 * Real private Comvive cron launcher, synthetic replacements for every
 * dependency. No MySQL, API, Redsys, payment, invoice, or SMTP.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI and proc_open are required for offline tests');
}
$source = file_get_contents(dirname(__DIR__) . '/scripts/comvive-redsys-queue-cron.php');
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Comvive cron launcher unavailable');
}
$root = sys_get_temp_dir() . '/uc003-cron-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Cannot create private fixture');
$recorderSource = file_get_contents(dirname(__DIR__) . '/src/Service/RedsysPreflightResultRecorder.php');
$workerRecorderSource = file_get_contents(dirname(__DIR__) . '/src/Service/RedsysQueueCronRunRecorder.php');
if (!is_string($recorderSource) || $recorderSource === '' || !is_string($workerRecorderSource) || $workerRecorderSource === '') throw new RuntimeException('Recorder unavailable');
$files = [
    'src/Service/RedsysPreflightResultRecorder.php' => $recorderSource,
    'src/Service/RedsysQueueCronRunRecorder.php' => $workerRecorderSource,
    'scripts/comvive-redsys-queue-cron.php' => $source,
    'config/sif.php' => <<<'FIXTURE'
<?php
if (getenv('UC003_CONFIG_FAILURE') === '1') {
    throw new RuntimeException('SENSITIVE_CONFIG_VALUE_NOT_FOR_OUTPUT');
}
return ['env' => getenv('UC003_ENV') ?: 'development'];
FIXTURE,
    'scripts/preflight-redsys-callback-queue.php' => <<<'FIXTURE'
<?php
echo json_encode(['ok' => true, 'mode' => 'PREFLIGHT', 'writes' => 0,
    'read_only' => true, 'environment' => 'development',
    'checks' => ['database_connectivity' => true]]), PHP_EOL;
exit(0);
FIXTURE,
    'scripts/process-redsys-callback-queue.php' => <<<'FIXTURE'
<?php
echo json_encode(['ok' => true, 'mode' => 'WORKER',
    'claimed' => 0, 'processed' => 0, 'retried' => 0, 'incidents' => 0,
    'jasom_not_staged' => 0,
    'argv' => $argv ?? null, 'argc' => $argc ?? null], JSON_THROW_ON_ERROR), PHP_EOL;
exit(0);
FIXTURE,
];
$cases = [
    ['default is read-only', [], 0, 'PREFLIGHT'],
    ['disabled RUN rejected', ['SIF_REDSYS_CRON_DEV_MODE' => 'RUN'], 1, 'REDSYS_CRON_DISABLED'],
    ['enabled RUN delegates whole queue', ['SIF_REDSYS_CRON_DEV_MODE' => 'RUN',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 0, 'WORKER'],
    ['unknown mode rejected', ['SIF_REDSYS_CRON_DEV_MODE' => 'OTHER',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 1, 'REDSYS_CRON_DISABLED'],
    ['TEST cannot activate', ['UC003_ENV' => 'test', 'SIF_REDSYS_CRON_DEV_MODE' => 'RUN',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 1, 'REDSYS_CRON_DEV_ONLY'],
    ['PROD cannot activate', ['UC003_ENV' => 'production', 'SIF_REDSYS_CRON_DEV_MODE' => 'RUN',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 1, 'REDSYS_CRON_DEV_ONLY'],
    ['private config error redacted', ['UC003_CONFIG_FAILURE' => '1'],
        1, 'REDSYS_CRON_CONFIG_UNAVAILABLE'],
];
$passed = 0;
$failed = 0;
try {
    foreach (['scripts', 'config', 'src', 'src/Service', 'private'] as $dir) {
        if (!mkdir($root . '/' . $dir, 0700)) throw new RuntimeException('Cannot create fixture directory');
    }
    foreach ($files as $path => $bytes) {
        if (file_put_contents($root . '/' . $path, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Cannot write private fixture');
        }
    }

    foreach ($cases as [$label, $overrides, $status, $expect]) {
        $reportPath = $root . '/private/logs/redsys-preflight-last.json';
        $workerReportPath = $root . '/private/logs/redsys-worker-last.json';
        if (is_file($reportPath)) unlink($reportPath);
        if (is_file($workerReportPath)) unlink($workerReportPath);
        $env = array_replace([
            'UC003_ENV' => 'development',
            'UC003_CONFIG_FAILURE' => '0',
            'SIF_REDSYS_CRON_DEV_ENABLED' => '0',
            'SIF_REDSYS_CRON_DEV_MODE' => 'PREFLIGHT',
        ], $overrides);
        $p = proc_open([PHP_BINARY, '-n', $root . '/scripts/comvive-redsys-queue-cron.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $root, $env);
        if (!is_resource($p)) throw new RuntimeException('Could not execute child process');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($p);
        $body = json_decode($stdout, true);
        $ok = $exitCode === $status
            && !str_contains($stdout . $stderr, 'SENSITIVE_CONFIG_VALUE_NOT_FOR_OUTPUT');
        if ($status === 0) {
            $ok = $ok && $stderr === '' && is_array($body)
                && ($body['ok'] ?? null) === true && ($body['mode'] ?? null) === $expect;
            if ($expect === 'PREFLIGHT') {
                $report = is_file($reportPath) ? json_decode((string) file_get_contents($reportPath), true) : null;
                $ok = $ok && is_array($report) && ($report['ok'] ?? null) === true
                    && ($report['read_only'] ?? null) === true
                    && ($report['checks']['database_connectivity'] ?? null) === true
                    && preg_match('/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}Z$/D', (string) ($report['checked_at_utc'] ?? '')) === 1
                    && (fileperms($reportPath) & 0777) === 0600;
            } else {
                $workerReport = is_file($workerReportPath)
                    ? json_decode((string) file_get_contents($workerReportPath), true) : null;
                $ok = $ok && !is_file($reportPath)
                    && is_array($workerReport)
                    && ($workerReport['mode'] ?? null) === 'RUN'
                    && ($workerReport['status'] ?? null) === 'SUCCEEDED'
                    && ($workerReport['ok'] ?? null) === true
                    && ($workerReport['counts']['claimed'] ?? null) === 0;
            }
            if ($expect === 'WORKER') {
                $argv = $body['argv'] ?? null;
                $ok = $ok && is_array($argv) && count($argv) === 3
                    && ($body['argc'] ?? null) === 3
                    && $argv[0] === $root . '/scripts/process-redsys-callback-queue.php'
                    && preg_match('/^--worker-id=pay-dev-comvive-[0-9a-f]{16}$/D', $argv[1]) === 1
                    && $argv[2] === '--limit=10';
            }
        } else {
            $ok = $ok && $stdout === '' && trim($stderr) === $expect
                && !is_file($reportPath);
            if ($name === 'disabled RUN rejected') {
                $blocked = is_file($workerReportPath)
                    ? json_decode((string) file_get_contents($workerReportPath), true) : null;
                $ok = $ok && is_array($blocked)
                    && ($blocked['status'] ?? null) === 'BLOCKED'
                    && ($blocked['error_code'] ?? null) === 'REDSYS_CRON_DISABLED';
            } else {
                $ok = $ok && !is_file($workerReportPath);
            }
        }
        echo ($ok ? 'PASS ' : 'FAIL '), $label, PHP_EOL;
        if ($ok) ++$passed; else ++$failed;
    }
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'),
        true, 512, JSON_THROW_ON_ERROR);
    $entryCount = count(array_filter($manifest['sifFiles'] ?? [],
        static fn(string $path): bool => $path === 'scripts/comvive-redsys-queue-cron.php'));
    $ok = $entryCount === 1;
    echo ($ok ? 'PASS ' : 'FAIL '), ' release manifest single private cron', PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
} finally {
    foreach ($files as $file => $_) if (is_file($root . '/' . $file)) unlink($root . '/' . $file);
    if (is_file($root . '/private/logs/redsys-preflight-last.json')) unlink($root . '/private/logs/redsys-preflight-last.json');
    if (is_file($root . '/private/logs/redsys-worker-last.json')) unlink($root . '/private/logs/redsys-worker-last.json');
    if (is_dir($root . '/private/logs')) rmdir($root . '/private/logs');
    foreach (['src/Service', 'src', 'scripts', 'config', 'private'] as $dir) if (is_dir($root . '/' . $dir)) rmdir($root . '/' . $dir);
    if (is_dir($root)) rmdir($root);
}
echo "UC-003 Comvive cron: {$passed} passed, {$failed} failed (synthetic, no DB).", PHP_EOL;
exit($failed === 0 ? 0 : 1);
