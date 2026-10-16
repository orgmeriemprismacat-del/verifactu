<?php

declare(strict_types=1);

/** Regression probe for UC-052. Synthetic configuration only; never loads real secrets or PDO. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI with proc_open required');
}
$sources = [];
foreach (['verify-redsys-callback-queue-health.php', 'inspect-redsys-callback-queue.php',
    'preflight-redsys-callback-queue.php'] as $script) {
    $sources[$script] = file_get_contents(dirname(__DIR__) . '/scripts/' . $script);
    if (!is_string($sources[$script]) || $sources[$script] === '') {
        throw new RuntimeException('Cannot read diagnostics script');
    }
}
$tmp = sys_get_temp_dir() . '/uc052-config-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) {
    throw new RuntimeException('Cannot create private fixture');
}
$files = [
    'scripts/verify-redsys-callback-queue-health.php' => $sources['verify-redsys-callback-queue-health.php'],
    'scripts/inspect-redsys-callback-queue.php' => $sources['inspect-redsys-callback-queue.php'],
    'scripts/preflight-redsys-callback-queue.php' => $sources['preflight-redsys-callback-queue.php'],
    'src/autoload.php' => '<?php',
    'config/sif.php' => '<?php throw new RuntimeException("UC052_SYNTHETIC_SECRET_MARKER");',
];
$failed = 0;
try {
    foreach (['scripts', 'src', 'config'] as $dir) {
        if (!mkdir($tmp . '/' . $dir, 0700)) {
            throw new RuntimeException('Cannot create fixture directory');
        }
    }
    foreach ($files as $path => $content) {
        if (file_put_contents($tmp . '/' . $path, $content) !== strlen($content)) {
            throw new RuntimeException('Cannot write fixture');
        }
    }
    foreach ($sources as $script => $source) {
        // The preflight already sanitizes connection failures independently.
        $stages = $script === 'preflight-redsys-callback-queue.php'
            ? ['bootstrap', 'config'] : ['bootstrap', 'config', 'connection'];
        foreach ($stages as $stage) {
            $probe = $tmp . '/exception-probe';
            if (is_file($probe)) {
                unlink($probe);
            }
            $throw = 'file_put_contents(getenv("UC052_DIAGNOSTIC_PROBE"), "reached");'
                . 'throw new \\RuntimeException("UC052_SYNTHETIC_SECRET_MARKER");';
            $autoload = $stage === 'bootstrap' ? '<?php ' . $throw
                : '<?php namespace Prisma\\Sif\\Database; final class ConnectionFactory {'
                    . ' public static function make(array $config): never { ' . $throw . ' }}';
            $config = $stage === 'config'
                ? '<?php ' . $throw : '<?php return ["env" => "test"];';
            foreach (['src/autoload.php' => $autoload, 'config/sif.php' => $config] as $path => $content) {
                if (file_put_contents($tmp . '/' . $path, $content) !== strlen($content)) {
                    throw new RuntimeException('Cannot update dependency fixture');
                }
            }
            $arguments = $script === 'inspect-redsys-callback-queue.php' ? ['--ds-order=1234'] : [];
            $process = proc_open(
                array_merge(
                    [PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-d', 'log_errors=0',
                        $tmp . '/scripts/' . $script], $arguments
                ),
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes, $tmp, ['UC052_DIAGNOSTIC_PROBE' => $probe]
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Cannot run fixture');
            }
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);
            $data = json_decode($stdout, true);
            $reached = is_file($probe) && file_get_contents($probe) === 'reached';
            $leaked = str_contains($stdout . $stderr, 'UC052_SYNTHETIC_SECRET_MARKER');
            $expectedError = match ($script) {
                'inspect-redsys-callback-queue.php' => 'REDSYS_CALLBACK_QUEUE_INSPECTION_FAILED',
                'preflight-redsys-callback-queue.php' => 'REDSYS_CALLBACK_QUEUE_PREFLIGHT_FAILED',
                default => 'REDSYS_CALLBACK_QUEUE_HEALTH_CHECK_FAILED',
            };
            $passed = $reached && $exit === 1 && $stderr === '' && !$leaked
                && is_array($data) && ($data['ok'] ?? null) === false
                && ($data['read_only'] ?? null) === true
                && ($data['error'] ?? null) === $expectedError;
            if (!$passed) {
                $failed++;
            }
            // Report booleans only; never echo the exception, even from this fixture.
            echo json_encode([
                'test' => $script . ':' . $stage . '_exception_redacted',
                'source_git_blob' => sha1('blob ' . strlen($source) . "\0" . $source),
                'php' => PHP_VERSION,
                'result' => $passed ? 'PASS' : 'FAIL',
                'child_exit' => $exit,
                'valid_json' => is_array($data),
                'synthetic_marker_exposed' => $leaked,
                'injected_exception_reached' => $reached,
                'real_configuration_loaded' => false,
                'database_accessed' => false,
            ], JSON_PRETTY_PRINT), PHP_EOL;
        }
    }
    echo (8 - $failed) . " passed, {$failed} failed (synthetic dependencies, no real database).\n";
} finally {
    if (is_file($tmp . '/exception-probe')) {
        unlink($tmp . '/exception-probe');
    }
    foreach (array_keys($files) as $path) {
        if (is_file($tmp . '/' . $path)) {
            unlink($tmp . '/' . $path);
        }
    }
    foreach (['scripts', 'src', 'config'] as $dir) {
        if (is_dir($tmp . '/' . $dir)) {
            rmdir($tmp . '/' . $dir);
        }
    }
    rmdir($tmp);
}
exit($failed === 0 ? 0 : 1);
