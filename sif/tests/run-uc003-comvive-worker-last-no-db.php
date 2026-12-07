<?php

declare(strict_types=1);

/**
 * UC-003 Comvive RUN heartbeat. Test the real PHP entrypoint and recorder
 * with synthetic CLI workers. Never connects to a database or Redsys.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI and proc_open required');
}

$root = sys_get_temp_dir() . '/uc003-worker-heartbeat-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Fixture directory unavailable');

$paths = [
    'scripts/comvive-redsys-queue-cron.php' => dirname(__DIR__) . '/scripts/comvive-redsys-queue-cron.php',
    'src/Service/RedsysQueueCronRunRecorder.php' => dirname(__DIR__) . '/src/Service/RedsysQueueCronRunRecorder.php',
    'src/Service/RedsysPreflightResultRecorder.php' => dirname(__DIR__) . '/src/Service/RedsysPreflightResultRecorder.php',
];
$files = [
    'scripts/process-redsys-callback-queue.php' => <<<'FIXTURE'
<?php
$case = getenv('UC003_WORKER_CASE') ?: 'success';
$success = [
    'ok' => true, 'claimed' => 2, 'processed' => 1,
    'retried' => 1, 'incidents' => 0, 'jasom_not_staged' => 0,
];
switch ($case) {
    case 'failed':
        echo json_encode([
            'ok' => false,
            'error' => 'REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED',
            'stage' => 'WEB_DATABASE',
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(1);
    case 'setup':
        echo json_encode([
            'ok' => false,
            'error' => 'REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED',
            'stage' => 'WORKER_SETUP_HANDLERS',
            'setup_error_kind' => 'PARSE_ERROR',
            'setup_php_version' => '8.4.24',
            'setup_source_file' => 'RedsysGroupInvoiceService.php',
            'setup_source_line' => 502,
            'setup_source_blob_sha' => '28a03a3f33d00aaa3f76fd5466da0c57c50ed558',
            'private_message' => 'PRIVATE_MERCHANT_KEY_MUST_NOT_BE_SAVED',
        ], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(1);
    case 'garbage':
        echo 'PRIVATE_MERCHANT_KEY_MUST_NOT_BE_SAVED', PHP_EOL;
        exit(1);
    case 'empty':
        exit(1);
    case 'bad_counts':
        $success['claimed'] = 3;
        break;
    case 'zero':
        $success = [
            'ok' => true, 'claimed' => 0, 'processed' => 0,
            'retried' => 0, 'incidents' => 0, 'jasom_not_staged' => 0,
        ];
        break;
}
echo json_encode($success, JSON_THROW_ON_ERROR), PHP_EOL;
exit(0);
FIXTURE,
    'scripts/preflight-redsys-callback-queue.php' => <<<'FIXTURE'
<?php
echo json_encode(['ok' => true, 'read_only' => true,
    'environment' => 'development', 'checks' => ['database_connectivity' => true],
    'failed' => [], 'errors' => []], JSON_THROW_ON_ERROR), PHP_EOL;
exit(0);
FIXTURE,
    'config/sif.php' => <<<'FIXTURE'
<?php
return ['env' => getenv('UC003_CRON_ENV') ?: 'development'];
FIXTURE,
];

$checks = [
    ['RUN successful with mixed outcomes', 'success', 'RUN', '1', 0, 'SUCCEEDED', 2],
    ['RUN with zero eligible jobs', 'zero', 'RUN', '1', 0, 'SUCCEEDED', 0],
    ['RUN bootstrapping error', 'failed', 'RUN', '1', 1, 'FAILED', null],
    ['RUN setup class diagnostic redacted', 'setup', 'RUN', '1', 1, 'FAILED', null],
    ['RUN unstructured output', 'garbage', 'RUN', '1', 1, 'FAILED', null],
    ['RUN missing result', 'empty', 'RUN', '1', 1, 'FAILED', null],
    ['RUN inconsistent counters fail closed', 'bad_counts', 'RUN', '1', 0, 'FAILED', null],
    ['RUN disabled', 'success', 'RUN', '0', 1, null, null],
    ['PREFLIGHT does not update worker report', 'success', 'PREFLIGHT', '0', 0, null, null],
];
$passed = 0;
$failed = 0;
try {
    foreach (['config', 'scripts', 'src', 'src/Service', 'private'] as $dir) {
        if (!mkdir($root . '/' . $dir, 0700)) {
            throw new RuntimeException('Cannot create fixture subdirectory ' . $dir);
        }
    }
    foreach ($paths as $target => $original) {
        $data = file_get_contents($original);
        if (!is_string($data) || file_put_contents($root . '/' . $target, $data) !== strlen($data)) {
            throw new RuntimeException('Fixture class unavailable');
        }
    }
    foreach ($files as $target => $data) {
        if (file_put_contents($root . '/' . $target, $data) !== strlen($data)) {
            throw new RuntimeException('Fixture worker unavailable');
        }
    }
    $reportFile = $root . '/private/logs/redsys-worker-last.json';
    $preflightFile = $root . '/private/logs/redsys-preflight-last.json';

    foreach ($checks as [$label, $case, $mode, $enabled, $expectedExit, $expectedStatus, $expectedClaimed]) {
        // In this test, every invocation begins without a prior report.
        if (is_file($reportFile)) unlink($reportFile);
        if (is_file($preflightFile)) unlink($preflightFile);
        $env = [
            'SIF_REDSYS_CRON_DEV_MODE' => $mode,
            'SIF_REDSYS_CRON_DEV_ENABLED' => $enabled,
            'UC003_CRON_ENV' => 'development',
            'UC003_WORKER_CASE' => $case,
        ];
        $p = proc_open(
            [PHP_BINARY, '-n', $root . '/scripts/comvive-redsys-queue-cron.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $root, $env
        );
        if (!is_resource($p)) throw new RuntimeException('Cannot run fixture');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($p);
        $stored = is_file($reportFile)
            ? json_decode((string) file_get_contents($reportFile), true) : null;

        $ok = $exit === $expectedExit
            && !str_contains((string) json_encode($stored), 'PRIVATE_MERCHANT_KEY_MUST_NOT_BE_SAVED');
        if ($expectedStatus !== null) {
            $ok = $ok
                && is_array($stored)
                && ($stored['status'] ?? null) === $expectedStatus
                && ($stored['ok'] ?? null) === ($expectedStatus === 'SUCCEEDED')
                && ($stored['mode'] ?? null) === 'RUN'
                && ($stored['environment'] ?? null) === 'development'
                && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',
                    (string) ($stored['started_at_utc'] ?? '')) === 1
                && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',
                    (string) ($stored['finished_at_utc'] ?? '')) === 1
                && (fileperms($reportFile) & 0777) === 0600;
            if ($expectedStatus === 'SUCCEEDED') {
                $ok = $ok && ($stored['counts']['claimed'] ?? null) === $expectedClaimed
                    && ($stored['counts']['processed'] ?? null) >= 0
                    && !isset($stored['error_code']);
            } elseif ($case === 'failed') {
                $ok = $ok && ($stored['stage'] ?? null) === 'WEB_DATABASE';
            } elseif ($case === 'setup') {
                $ok = $ok && ($stored['stage'] ?? null) === 'WORKER_SETUP_HANDLERS'
                    && ($stored['setup_error_kind'] ?? null) === 'PARSE_ERROR'
                    && ($stored['setup_php_version'] ?? null) === '8.4.24'
                    && ($stored['setup_source_file'] ?? null) === 'RedsysGroupInvoiceService.php'
                    && ($stored['setup_source_line'] ?? null) === 502
                    && ($stored['setup_source_blob_sha'] ?? null) === '28a03a3f33d00aaa3f76fd5466da0c57c50ed558'
                    && !array_key_exists('private_message', $stored);
            } else {
                $ok = $ok && ($stored['error_code'] ?? null) === 'REDSYS_WORKER_NO_VALID_RESULT';
            }
            $ok = $ok && !is_file($preflightFile);
        } elseif ($mode === 'PREFLIGHT') {
            $ok = $ok && !is_file($reportFile)
                && is_file($preflightFile)
                && (json_decode((string) file_get_contents($preflightFile), true)['ok'] ?? null) === true;
        } else {
            $ok = $ok && is_array($stored)
                && ($stored['status'] ?? null) === 'BLOCKED'
                && ($stored['error_code'] ?? null) === 'REDSYS_CRON_DISABLED'
                && ($stored['mode'] ?? null) === 'RUN'
                && !is_file($preflightFile)
                && trim($stderr) === 'REDSYS_CRON_DISABLED';
        }
        echo ($ok ? 'PASS ' : 'FAIL '), $label, PHP_EOL;
        if ($ok) ++$passed; else ++$failed;
    }

    $manifest = json_decode(
        (string) file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'),
        true, 512, JSON_THROW_ON_ERROR
    );
    $presentOnce = count(array_filter($manifest['sifFiles'] ?? [],
        static fn(string $p): bool => $p === 'src/Service/RedsysQueueCronRunRecorder.php')) === 1;
    echo ($presentOnce ? 'PASS ' : 'FAIL '), 'private worker recorder in PAY release exactly once', PHP_EOL;
    if ($presentOnce) ++$passed; else ++$failed;
} finally {
    $tree = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($tree as $file) {
        if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($root);
}
echo "UC-003 Comvive RUN observability: {$passed} passed, {$failed} failed (no DB).\n";
exit($failed === 0 ? 0 : 1);
