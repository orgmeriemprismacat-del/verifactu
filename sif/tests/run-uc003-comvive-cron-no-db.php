<?php

declare(strict_types=1);

/**
 * Verify the exact private Comvive PHP-file adapter with synthetic scripts.
 * No real SIF config, MySQL, Redsys, payment, invoice, SMTP or HTTP endpoint.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI with proc_open required');
}

$source = file_get_contents(dirname(__DIR__) . '/scripts/comvive-redsys-callback-cron.php');
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Missing Comvive cron adapter');
}
$root = sys_get_temp_dir() . '/uc003-comvive-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Cannot create fixture');
$passed = 0;
$failed = 0;
$files = [
    'scripts/comvive-redsys-callback-cron.php' => $source,
    'scripts/preflight-redsys-callback-queue.php' => <<<'PHP'
<?php
echo json_encode(['ok' => true, 'mode' => 'PREFLIGHT', 'mutation' => false]), "\n";
exit(0);
PHP,
    'scripts/process-redsys-callback-queue.php' => <<<'PHP'
<?php
echo json_encode(['ok' => true, 'mode' => 'WORKER',
    'argv' => $argv, 'server_argv' => $_SERVER['argv'] ?? null, 'argc' => $argc]), "\n";
exit(0);
PHP,
    'config/sif.php' => <<<'PHP'
<?php
if (getenv('UC003_THROW_CONFIG') === '1') throw new RuntimeException('SECRET_MUST_NOT_LEAK');
return ['env' => getenv('UC003_CONFIG_ENV') ?: 'development'];
PHP,
];

$cases = [
    ['default preflight', ['UC003_CONFIG_ENV' => 'development'], 0, 'PREFLIGHT', null],
    ['target without enabled flag', ['SIF_REDSYS_CRON_DEV_MODE' => 'TARGET'], 1, 'REDSYS_COMVIVE_CRON_MODE_DISABLED', null],
    ['target without order', ['SIF_REDSYS_CRON_DEV_MODE' => 'TARGET',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 1, 'REDSYS_COMVIVE_CRON_TARGET_INVALID', null],
    ['target exact', ['SIF_REDSYS_CRON_DEV_MODE' => 'TARGET',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1',
        'SIF_REDSYS_CRON_DEV_DS_ORDER' => '373172386332'], 0, 'WORKER',
        ['--worker-id=pay-dev-comvive-cron', '--limit=1', '--ds-order=373172386332']],
    ['target injection rejected', ['SIF_REDSYS_CRON_DEV_MODE' => 'TARGET',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1',
        'SIF_REDSYS_CRON_DEV_DS_ORDER' => '1234;rm -rf /'], 1, 'REDSYS_COMVIVE_CRON_TARGET_INVALID', null],
    ['all explicit', ['SIF_REDSYS_CRON_DEV_MODE' => 'ALL',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 0, 'WORKER',
        ['--worker-id=pay-dev-comvive-cron', '--limit=25']],
    ['all with stale target blocked', ['SIF_REDSYS_CRON_DEV_MODE' => 'ALL',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1',
        'SIF_REDSYS_CRON_DEV_DS_ORDER' => '373172386332'], 1, 'REDSYS_COMVIVE_CRON_TARGET_CONFLICT', null],
    ['all disabled', ['SIF_REDSYS_CRON_DEV_MODE' => 'ALL'], 1, 'REDSYS_COMVIVE_CRON_MODE_DISABLED', null],
    ['unknown mode', ['SIF_REDSYS_CRON_DEV_MODE' => 'ABC',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 1, 'REDSYS_COMVIVE_CRON_MODE_DISABLED', null],
    ['test environment denied', ['UC003_CONFIG_ENV' => 'test',
        'SIF_REDSYS_CRON_DEV_MODE' => 'ALL',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 1, 'REDSYS_COMVIVE_CRON_DEV_ONLY', null],
    ['production environment denied', ['UC003_CONFIG_ENV' => 'production',
        'SIF_REDSYS_CRON_DEV_MODE' => 'ALL',
        'SIF_REDSYS_CRON_DEV_ENABLED' => '1'], 1, 'REDSYS_COMVIVE_CRON_DEV_ONLY', null],
    ['config error sanitized', ['UC003_THROW_CONFIG' => '1'], 1, 'REDSYS_COMVIVE_CRON_CONFIG_UNAVAILABLE', null],
];

try {
    foreach (['scripts', 'config'] as $dir) {
        if (!mkdir($root . '/' . $dir, 0700)) throw new RuntimeException('Cannot create fixture directory');
    }
    foreach ($files as $name => $body) {
        if (file_put_contents($root . '/' . $name, $body) !== strlen($body)) {
            throw new RuntimeException('Cannot write fixture file');
        }
    }

    foreach ($cases as [$label, $vars, $expectedExit, $expectedMode, $expectedArguments]) {
        $environment = ['UC003_CONFIG_ENV' => 'development',
            'SIF_REDSYS_CRON_DEV_MODE' => '',
            'SIF_REDSYS_CRON_DEV_ENABLED' => '0',
            'SIF_REDSYS_CRON_DEV_DS_ORDER' => '',
            'UC003_THROW_CONFIG' => '0'] + $vars;
        // array_replace preserves explicitly assigned per-case env changes.
        $environment = array_replace($environment, $vars);
        $proc = proc_open([PHP_BINARY, '-n', $root . '/scripts/comvive-redsys-callback-cron.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $root, $environment);
        if (!is_resource($proc)) throw new RuntimeException('Could not run PHP fixture');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);
        $data = json_decode($stdout, true);
        $ok = $exitCode === $expectedExit
            && !str_contains($stdout . $stderr, 'SECRET_MUST_NOT_LEAK');
        if ($expectedExit === 0) {
            $ok = $ok && $stderr === '' && is_array($data)
                && ($data['mode'] ?? null) === $expectedMode;
            if ($expectedArguments !== null) {
                $arguments = array_slice($data['argv'] ?? [], 1);
                $ok = $ok && $arguments === $expectedArguments
                    && ($data['server_argv'] ?? null) === ($data['argv'] ?? null)
                    && ($data['argc'] ?? null) === count($data['argv'] ?? []);
            }
        } else {
            $ok = $ok && $stdout === ''
                && trim($stderr) === $expectedMode;
        }
        if ($ok) ++$passed; else ++$failed;
        echo ($ok ? 'PASS ' : 'FAIL '), $label, PHP_EOL;
    }

    $manifest = json_decode((string) file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
    $hasExactlyOnce = count(array_filter($manifest['sifFiles'] ?? [],
        static fn(string $path): bool => $path === 'scripts/comvive-redsys-callback-cron.php')) === 1;
    if ($hasExactlyOnce) ++$passed; else ++$failed;
    echo ($hasExactlyOnce ? 'PASS' : 'FAIL'), ' PAY manifest private wrapper', PHP_EOL;
} finally {
    foreach (array_keys($files) as $name) {
        if (is_file($root . '/' . $name)) unlink($root . '/' . $name);
    }
    foreach (['scripts', 'config'] as $dir) {
        if (is_dir($root . '/' . $dir)) rmdir($root . '/' . $dir);
    }
    if (is_dir($root)) rmdir($root);
}
echo "UC-003 Comvive adapter: {$passed} passed, {$failed} failed. Synthetic only.\n";
exit($failed === 0 ? 0 : 1);
