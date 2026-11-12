<?php

declare(strict_types=1);

/**
 * PAY-DEV AEAT readiness log diagnostic: synthetic subprocess tests.
 * No real config, credentials, database, network, SOAP or SMTP.
 * Only disposable local filesystem paths under sys_get_temp_dir().
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
$source = $root . '/scripts/comvive-aeat-readiness-log-diagnostic.php';
$wrapper = $root . '/scripts/comvive-postpayment-aeat-readiness.php';
$manifest = json_decode((string) file_get_contents(
    $root . '/config/pay-domain-deployment.json'
), true, 512, JSON_THROW_ON_ERROR);
$wrapperText = (string) file_get_contents($wrapper);

if (!is_file($source)
    || !in_array('scripts/comvive-aeat-readiness-log-diagnostic.php',
        $manifest['sifFiles'] ?? [], true)
    || !str_contains($wrapperText, 'AEAT_READINESS_REPORT_ARM_FAILED')
    || !str_contains($wrapperText, "'stage' => \$stage")) {
    throw new RuntimeException('AEAT diagnostic release wiring missing');
}

$passed = 0;
$run = static function (string $name, string $configEnvironment,
    string $aeatMode, bool $privateExists, bool $wrapperExists,
    string $expectedStatus, bool $expectedSaved, bool $expectedOk) use
    ($source, &$passed): void {
    $temp = sys_get_temp_dir() . '/aeat-readiness-probe-'
        . bin2hex(random_bytes(8));
    if (!mkdir($temp, 0700)) {
        throw new RuntimeException('Unable to build local fixture');
    }

    $dirs = ['scripts', 'config', 'src/Database'];
    if ($privateExists) {
        $dirs[] = 'private';
    }
    try {
        foreach ($dirs as $dir) {
            if (!mkdir($temp . '/' . $dir, 0700, true)) {
                throw new RuntimeException('Unable to build test directory');
            }
        }
        if (!copy($source, $temp . '/scripts/comvive-aeat-readiness-log-diagnostic.php')) {
            throw new RuntimeException('Unable to copy local probe');
        }
        if ($wrapperExists) {
            file_put_contents(
                $temp . '/scripts/comvive-postpayment-aeat-readiness.php',
                '<?php // fixture only'
            );
        }
        file_put_contents(
            $temp . '/scripts/preflight-aeat-worker.php',
            '<?php // fixture only'
        );
        file_put_contents(
            $temp . '/src/Database/AeatOperationalReadinessInspector.php',
            '<?php // fixture only'
        );
        file_put_contents($temp . '/config/sif.php',
            "<?php\nputenv('SIF_ENV=" . $configEnvironment . "');\n"
            . "return ['env'=>'" . $configEnvironment
            . "', 'aeat'=>['mode'=>'" . $aeatMode . "']];\n");

        $cmd = [PHP_BINARY, $temp . '/scripts/comvive-aeat-readiness-log-diagnostic.php'];
        $proc = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, $temp);
        if (!is_resource($proc)) {
            throw new RuntimeException('Unable to run synthetic probe');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        $data = json_decode((string) $stdout, true, 512, JSON_THROW_ON_ERROR);
        $reportFile = $temp . '/private/logs/aeat-readiness-log-probe-last.json';
        $saved = is_file($reportFile);
        $ok = ($data['ok'] ?? null) === true;
        if (($data['status'] ?? null) !== $expectedStatus
            || ($data['checks']['probe_saved'] ?? null) !== $expectedSaved
            || $saved !== $expectedSaved
            || $ok !== $expectedOk
            || $exit !== ($expectedOk ? 0 : 1)
            || ($expectedSaved && !is_array(json_decode(
                (string) file_get_contents($reportFile), true
            )))
            || (!$expectedSaved
                && !str_contains((string) $stderr, 'AEAT_READINESS_LOG_PROBE_'))
            || is_file($temp . '/private/logs/postpayment-aeat-readiness-last.json')
            || is_file($temp . '/private/logs/aeat-preflight-last.json')
        ) {
            throw new RuntimeException('AEAT probe failed: ' . $name);
        }
        $passed++;
        echo '[PASS] ' . $name . PHP_EOL;
    } finally {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($temp, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname())
                : unlink($entry->getPathname());
        }
        rmdir($temp);
    }
};

$run('DEV writes diagnostic only', 'development', 'test', true, true,
    'LOG_WRITE_PROBE_OK', true, true);
$run('missing private cannot be silently ignored', 'development', 'test', false, true,
    'PRIVATE_ROOT_UNAVAILABLE_OR_NONCANONICAL', false, false);
$run('production cannot write DEV diagnostic', 'production', 'production', true, true,
    'NOT_DEV_ENVIRONMENT', false, false);
$run('test mode required for OK', 'development', 'disabled', true, true,
    'AEAT_MODE_NOT_TEST', true, false);
$run('missing readiness wrapper is identified', 'development', 'test', true, false,
    'REQUIRED_AEAT_SCRIPT_MISSING', true, false);
echo "AEAT readiness log probe: {$passed} PASS / 0 FAIL; NO DATABASE OR NETWORK\n";
