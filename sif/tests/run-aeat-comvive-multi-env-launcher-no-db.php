<?php

declare(strict_types=1);

/**
 * Isolated subprocesses exercise the ACTUAL multi-environment launcher.
 * The fiscal worker, production release gate and PDO are replaced ONLY in
 * a disposable temp tree; NO database, endpoint, SOAP, certificate or SMTP.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI with proc_open required');
}
$root = dirname(__DIR__);
$fixture = sys_get_temp_dir() . '/sif-aeat-multienv-' . bin2hex(random_bytes(8));
foreach (['', '/scripts', '/src', '/src/Service', '/src/Aeat', '/config',
    '/private', '/private/logs'] as $subdir) {
    if (!is_dir($fixture . $subdir)
        && !mkdir($fixture . $subdir, 0700, true)) {
        throw new RuntimeException('Unable to create isolated AEAT launcher fixture');
    }
}
try {
    foreach ([
        '/scripts/comvive-postpayment-aeat-worker.php',
        '/src/Service/AeatComviveEnvironmentPolicy.php',
        '/src/Service/AeatComviveWorkerResultRecorder.php',
    ] as $file) {
        if (!copy($root . $file, $fixture . $file)) {
            throw new RuntimeException('Unable to copy AEAT launcher source: ' . $file);
        }
    }
    file_put_contents($fixture . '/src/autoload.php', <<<'PHP'
<?php
spl_autoload_register(static function (string $class): void {
    $relative = str_replace('\\', '/', substr($class, strlen('Prisma\\Sif\\'))) . '.php';
    if (str_starts_with($class, 'Prisma\\Sif\\')) {
        $path = __DIR__ . '/' . $relative;
        if (is_file($path)) require_once $path;
    }
});
PHP
    );
    file_put_contents($fixture . '/src/Aeat/SoapTransport.php', <<<'PHP'
<?php
namespace Prisma\Sif\Aeat;
final class SoapTransport {
    public const TEST_ENDPOINT = 'https://prewww1.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP';
    public const PRODUCTION_ENDPOINT = 'https://www1.agenciatributaria.gob.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP';
}
PHP
    );
    file_put_contents($fixture . '/src/Aeat/AeatReleaseGate.php', <<<'PHP'
<?php
namespace Prisma\Sif\Aeat;
final class AeatReleaseGate {
    public static function fromConfig(array $config, string $env): self {
        if ($env !== 'production' || ($config['production_enabled'] ?? false) !== true) {
            throw new \RuntimeException('RELEASE_NOT_APPROVED');
        }
        return new self();
    }
    public function assertProductionAllowed(string $endpoint): void {
        if (getenv('FAKE_RELEASE_ALLOWED') !== '1') {
            throw new \RuntimeException('RELEASE_NOT_APPROVED');
        }
    }
}
PHP
    );
    file_put_contents($fixture . '/config/load-runtime-secrets.php', <<<'PHP'
<?php
// Simulates Comvive's private INI loader in an isolated fake environment.
$GLOBALS['SIF_RUNTIME_LOADER_COUNT'] =
    ($GLOBALS['SIF_RUNTIME_LOADER_COUNT'] ?? 0) + 1;
PHP
    );
    file_put_contents($fixture . '/config/sif.php', <<<'PHP'
<?php
$GLOBALS['SIF_CONFIG_LOAD_COUNT'] = ($GLOBALS['SIF_CONFIG_LOAD_COUNT'] ?? 0) + 1;
$env = getenv('SIF_ENV');
return [
    'env' => $env,
    'db' => ['dsn' => getenv('SIF_DB_DSN'), 'user' => getenv('SIF_DB_USER'),
        'password' => getenv('SIF_DB_PASSWORD')],
    'aeat' => [
        'mode' => getenv('SIF_AEAT_MODE'),
        'endpoint' => getenv('SIF_AEAT_ENDPOINT'),
        'production_enabled' => getenv('SIF_AEAT_PRODUCTION_ENABLED') === '1',
    ],
];
PHP
    );
    file_put_contents($fixture . '/scripts/run-aeat-worker.php', <<<'PHP'
<?php
if (!in_array($argv ?? [], [
    [__FILE__, '--send-test'],
    [__FILE__, '--send-production'],
], true)) {
    fwrite(STDERR, 'BAD_CANONICAL_ARGS');
    exit(11);
}
echo json_encode([
    'ok' => true, 'processed' => true, 'aeat_status' => 'ACCEPTED',
    'queue_id' => 12, 'queue_status' => 'SENT', 'attempts' => 1,
    'schema_policy' => 'AEAT_OPERATIONAL_AND_DEPLOYMENT_AUDIT',
    'NIF' => 'DO_NOT_LOG', 'release_id' => 'PRIVATE_RELEASE_DO_NOT_LOG',
]), PHP_EOL;
exit(0);
PHP
    );
    file_put_contents($fixture . '/scripts/comvive-postpayment-aeat-test.php', <<<'PHP'
<?php
// DEV wrapper, just like the real one, owns its only config bootstrap.
$config = require dirname(__DIR__) . '/config/sif.php';
if (($argv ?? []) !== [__FILE__] || getenv('SIF_ENV') !== 'development'
    || ($GLOBALS['SIF_CONFIG_LOAD_COUNT'] ?? 0) !== 1
    || ($GLOBALS['SIF_RUNTIME_LOADER_COUNT'] ?? 0) !== 1
    || ($config['env'] ?? '') !== 'development'
) {
    fwrite(STDERR, 'BAD_DEV_WRAPPER_ARGS_OR_DUPLICATE_BOOTSTRAP');
    exit(12);
}
echo "DEV_TEST_WRAPPER_CALLED\n";
exit(0);
PHP
    );

    $cases = [
        ['DEV existing wrapper', 'development', true, true, 0, 'DEV_TEST_WRAPPER_CALLED'],
        ['DEV ignores missing registered argv', 'development', true, true, 0, 'DEV_TEST_WRAPPER_CALLED'],
        ['TEST disabled', 'test', false, true, 0, 'AEAT_CRON_DISABLED'],
        ['TEST armed', 'test', true, true, 0, 'SUCCEEDED'],
        ['PRE armed', 'preproduction', true, true, 0, 'SUCCEEDED'],
        ['PROD disabled', 'production', false, false, 0, 'AEAT_CRON_DISABLED'],
        ['PROD release denied', 'production', true, false, 1, 'AEAT_COMVIVE_DISPATCH_DENIED'],
        ['PROD armed with fake release', 'production', true, true, 0, 'SUCCEEDED'],
    ];
    $flags = [
        'development' => 'SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED',
        'test' => 'SIF_POSTPAYMENT_AEAT_TEST_TEST_ENABLED',
        'preproduction' => 'SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED',
        'production' => 'SIF_POSTPAYMENT_AEAT_PRODUCTION_CRON_ENABLED',
    ];
    $dbNames = [
        'development' => 'sif_dev', 'test' => 'sif_test',
        'preproduction' => 'sif_pre', 'production' => 'factures',
    ];
    $passed = 0;
    foreach ($cases as [$name, $env, $arm, $release, $exitExpected, $marker]) {
        $settings = getenv();
        if (!is_array($settings)) throw new RuntimeException('Environment unavailable');
        foreach ($flags as $flag) $settings[$flag] = '0';
        $settings[$flags[$env]] = $arm ? '1' : '0';
        $settings['SIF_ENV'] = $env;
        $settings['SIF_AEAT_MODE'] = $env === 'production' ? 'production' : 'test';
        $settings['SIF_AEAT_ENDPOINT'] = $env === 'production'
            ? 'https://www1.agenciatributaria.gob.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP'
            : 'https://prewww1.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP';
        $settings['SIF_AEAT_PRODUCTION_ENABLED'] = $env === 'production' ? '1' : '0';
        $settings['SIF_DB_DSN'] = 'mysql:host=private;dbname='
            . $dbNames[$env] . ';charset=utf8mb4';
        $settings['SIF_DB_USER'] = 'fake';
        $settings['SIF_DB_PASSWORD'] = 'do-not-log';
        $settings['FAKE_RELEASE_ALLOWED'] = $release ? '1' : '0';
        // Simulate Comvive PHP CLI when register_argc_argv is disabled.
        $cmd = $name === 'DEV ignores missing registered argv'
            ? [PHP_BINARY, '-d', 'register_argc_argv=0',
                $fixture . '/scripts/comvive-postpayment-aeat-worker.php']
            : [PHP_BINARY, $fixture . '/scripts/comvive-postpayment-aeat-worker.php'];
        $process = proc_open($cmd, [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes, $fixture, $settings);
        if (!is_resource($process)) throw new RuntimeException('Could not spawn fixture');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $actualExit = proc_close($process);
        if ($actualExit !== $exitExpected) {
            throw new RuntimeException('Unexpected exit in ' . $name
                . ', got ' . $actualExit . ', stdout=' . $stdout . ', stderr=' . $stderr);
        }
        if ($env === 'development') {
            if (trim($stdout) !== $marker) {
                throw new RuntimeException('DEV did not delegate to existing tested wrapper');
            }
        } else {
            $path = $fixture . '/private/logs/postpayment-aeat-worker-last.json';
            $report = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
            if (in_array($marker, ['AEAT_CRON_DISABLED', 'AEAT_COMVIVE_DISPATCH_DENIED'], true)) {
                if (($report['status'] ?? null) !== 'BLOCKED'
                    || ($report['worker_result']['reason'] ?? null) !== $marker) {
                    throw new RuntimeException('Unarmed case emitted wrong report: ' . $name);
                }
            } elseif (($report['status'] ?? null) !== 'SUCCEEDED'
                || ($report['worker_result']['aeat_status'] ?? null) !== 'ACCEPTED'
                || ($report['worker_result']['processed_job'] ?? null) !== true
                || str_contains(json_encode($report), 'DO_NOT_LOG')
                || str_contains(json_encode($report), 'PRIVATE_RELEASE')) {
                throw new RuntimeException('Sanitized result invalid: ' . $name);
            }
            if (str_contains($stdout, 'PRIVATE_RELEASE')
                || str_contains($stdout, 'DO_NOT_LOG')) {
                throw new RuntimeException('Sensitive output leaked in ' . $name);
            }
        }
        echo '[PASS] ' . $name . PHP_EOL;
        $passed++;
    }

    // Any CLI parameter must be rejected even before config/worker setup.
    $process = proc_open([
        PHP_BINARY, $fixture . '/scripts/comvive-postpayment-aeat-worker.php',
        '--send-production',
    ], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes, $fixture);
    if (!is_resource($process)) throw new RuntimeException('Cannot test no-argument guard');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 1 || $out !== ''
        || trim($err) !== 'AEAT_COMVIVE_LAUNCHER_NO_ARGUMENTS_ONLY') {
        throw new RuntimeException('CLI options bypassed Comvive launcher');
    }
    echo '[PASS] CLI override rejected before config' . PHP_EOL;
    $passed++;
    echo "AEAT Comvive isolated subprocess: {$passed} PASS; NO DB/SOAP\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $fixture, FilesystemIterator::SKIP_DOTS
    ), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($fixture);
}
