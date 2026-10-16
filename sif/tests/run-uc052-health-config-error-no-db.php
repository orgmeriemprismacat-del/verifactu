<?php

declare(strict_types=1);

/** Regression probe for UC-052. Synthetic configuration only; never loads real secrets or PDO. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI with proc_open required');
}
$source = file_get_contents(dirname(__DIR__) . '/scripts/verify-redsys-callback-queue-health.php');
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Cannot read health script');
}
$tmp = sys_get_temp_dir() . '/uc052-config-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) {
    throw new RuntimeException('Cannot create private fixture');
}
$files = [
    'scripts/verify-redsys-callback-queue-health.php' => $source,
    'src/autoload.php' => '<?php',
    'config/sif.php' => '<?php throw new RuntimeException("UC052_SYNTHETIC_SECRET_MARKER");',
];
$passed = false;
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
    $process = proc_open(
        [PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-d', 'log_errors=0',
            $tmp . '/scripts/verify-redsys-callback-queue-health.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes, $tmp, []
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
    $leaked = str_contains($stdout . $stderr, 'UC052_SYNTHETIC_SECRET_MARKER');
    $passed = $exit === 1 && $stderr === '' && !$leaked
        && is_array($data) && ($data['ok'] ?? null) === false
        && ($data['read_only'] ?? null) === true
        && ($data['error'] ?? null) === 'REDSYS_CALLBACK_QUEUE_HEALTH_CHECK_FAILED';
    // Report booleans only; never echo the exception, even from this fixture.
    echo json_encode([
        'test' => 'health_config_exception_redacted',
        'source_git_blob' => sha1('blob ' . strlen($source) . "\0" . $source),
        'php' => PHP_VERSION,
        'result' => $passed ? 'PASS' : 'FAIL',
        'child_exit' => $exit,
        'valid_json' => is_array($data),
        'synthetic_marker_exposed' => $leaked,
        'real_configuration_loaded' => false,
        'database_accessed' => false,
    ], JSON_PRETTY_PRINT), PHP_EOL;
} finally {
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
exit($passed ? 0 : 1);
