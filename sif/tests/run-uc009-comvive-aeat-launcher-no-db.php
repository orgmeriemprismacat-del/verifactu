<?php

declare(strict_types=1);

/**
 * Fixed no-argument Comvive AEAT launcher fixture. Never connects to DB
 * or sends SOAP: the target DEV wrapper is replaced with a local dummy.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI/proc_open required');
}
$source = dirname(__DIR__) . '/scripts/comvive-postpayment-aeat-worker.php';
$src = file_get_contents($source);
if (!is_string($src) || $src === '') throw new RuntimeException('Missing launcher');
token_get_all($src, TOKEN_PARSE);
$root = sys_get_temp_dir() . '/uc009-comvive-launcher-' . bin2hex(random_bytes(8));
if (!mkdir($root . '/scripts', 0700, true)) {
    throw new RuntimeException('Unable to prepare fixture');
}
try {
    if (!copy($source, $root . '/scripts/comvive-postpayment-aeat-worker.php')) {
        throw new RuntimeException('Unable to copy launcher');
    }
    file_put_contents($root . '/scripts/comvive-postpayment-aeat-test.php', <<<'PHP'
<?php
if (count($argv ?? []) !== 1 || $argv[0] !== __FILE__) {
    fwrite(STDERR, 'BAD_DELEGATE_ARGS');
    exit(9);
}
echo "DEV_TEST_WRAPPER_DELEGATED_NO_ARGS\n";
PHP
    );
    foreach ([[], ['--send-production'], ['--send-test']] as $args) {
        $cmd = array_merge([PHP_BINARY, $root . '/scripts/comvive-postpayment-aeat-worker.php'], $args);
        $process = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, $root);
        if (!is_resource($process)) throw new RuntimeException('Unable to run fixture');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
        if ($args === []) {
            if ($exit !== 0 || $stdout !== "DEV_TEST_WRAPPER_DELEGATED_NO_ARGS\n"
                || $stderr !== '') {
                throw new RuntimeException('DEV no-argument delegate failed');
            }
        } elseif ($exit !== 1 || $stdout !== ''
            || $stderr !== "AEAT_COMVIVE_LAUNCHER_NO_ARGUMENTS_ONLY\n") {
            throw new RuntimeException('Unsafe extra CLI options accepted');
        }
    }
    $manifest = json_decode((string) file_get_contents(
        dirname(__DIR__) . '/config/pay-domain-deployment.json'
    ), true, 512, JSON_THROW_ON_ERROR);
    if (count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($path): bool => $path === 'scripts/comvive-postpayment-aeat-worker.php'
    )) !== 1) {
        throw new RuntimeException('Stable AEAT launcher not deployed exactly once');
    }
    echo "UC009 Comvive AEAT launcher: 4 PASS, 0 FAIL (NO DB / NO SOAP)\n";
} finally {
    foreach (['comvive-postpayment-aeat-worker.php',
        'comvive-postpayment-aeat-test.php'] as $filename) {
        @unlink($root . '/scripts/' . $filename);
    }
    @rmdir($root . '/scripts');
    @rmdir($root);
}
