<?php
declare(strict_types=1);

/**
 * Standalone cron probe tests: no runtime secrets, DB, AEAT or SMTP.
 * Synthetic Comvive layout only; never writes to the real checkout.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) exit(2);
$source = dirname(__DIR__) . '/scripts/comvive-aeat-cron-bootstrap-diagnose.php';
$root = sys_get_temp_dir() . '/aeat-probe-test-' . bin2hex(random_bytes(8)) . '/htdocs';
$paths = ['scripts','private','private/config','config','src','src/Service'];
foreach ($paths as $path) {
    if (!mkdir($root . '/' . $path, 0700, true) && !is_dir($root . '/' . $path)) {
        throw new RuntimeException('Fixture directory unavailable');
    }
}
$probe = $root . '/scripts/comvive-aeat-cron-bootstrap-diagnose.php';
copy($source, $probe);
$names = [
    'config/sif.php', 'config/load-runtime-secrets.php',
    'scripts/preflight-aeat-worker.php', 'scripts/comvive-postpayment-aeat-readiness.php',
    'src/Service/PostPaymentCronResultRecorder.php',
];
foreach ($names as $name) file_put_contents($root . '/' . $name, '');
function runProbe(string $path, bool $inheritedHttp = false): array {
    // Mimic a Plesk PHP CLI task that inherits HTTP-like server variables.
    // The original overly broad guard exited before writing any JSON.
    $command = $inheritedHttp
        ? [PHP_BINARY, '-r',
            '$_SERVER["HTTP_HOST"]="synthetic.invalid";'
            . '$_SERVER["REQUEST_METHOD"]="GET";'
            . '$_SERVER["REMOTE_ADDR"]="127.0.0.1";'
            . '$_SERVER["SERVER_PROTOCOL"]="HTTP/1.1";'
            . 'require $argv[1];',
            '--', $path]
        : [PHP_BINARY, $path];
    $process = proc_open(
        $command,
        [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']],
        $pipes, null, ['PATH' => getenv('PATH') ?: '', 'SIF_ENV' => '']
    );
    if (!is_resource($process)) throw new RuntimeException('No proc_open');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($process);
    return [$exit, json_decode((string) $out, true, 512, JSON_THROW_ON_ERROR)];
}
$assert = static function (bool $pass, string $label): void {
    if (!$pass) throw new RuntimeException('FAIL ' . $label);
    echo 'PASS ' . $label . PHP_EOL;
};
try {
    [$code, $report] = runProbe($probe);
    $assert($code === 0 && $report['sapi'] === 'CLI'
        && $report['status'] === 'BOOTSTRAP_CONTEXT_OK'
        && $report['report_written_to'] === 'PRIVATE_LOGS', 'writes logs without SIF_ENV');
    $assert(is_file($root . '/private/logs/aeat-cron-bootstrap-last.json'),
        'private log persisted');
    [$code, $report] = runProbe($probe, true);
    $assert($code === 0 && $report['status'] === 'BOOTSTRAP_CONTEXT_OK'
        && $report['report_written_to'] === 'PRIVATE_LOGS'
        && ($report['cli_http_environment_inherited'] ?? false) === true,
        'CLI inherited HTTP variables must not cause a silent early exit');
    unlink($root . '/config/load-runtime-secrets.php');
    [$code, $report] = runProbe($probe);
    $assert($code === 1 && $report['status'] === 'REQUIRED_DEPLOYMENT_FILE_MISSING',
        'missing loader without fatal error');
    file_put_contents($root . '/config/load-runtime-secrets.php', '');
    unlink($root . '/private/logs/aeat-cron-bootstrap-last.json');
    rmdir($root . '/private/logs');
    $outside = $root . '/private/outside'; mkdir($outside, 0700);
    symlink($outside, $root . '/private/logs');
    [$code, $report] = runProbe($probe);
    $assert($code === 0 && $report['report_written_to'] === 'PRIVATE_ROOT'
        && is_file($root . '/private/aeat-cron-bootstrap-last.json'),
        'symlink logs rejected and private fallback used');
    unlink($root . '/private/logs');
    unlink($root . '/private/aeat-cron-bootstrap-last.json');
    rmdir($outside);
    [$code, $report] = runProbe($source);
    $assert($code === 1 && $report['status'] === 'REPORT_WRITE_UNAVAILABLE',
        'outside checkout no write');
} finally {
    foreach ($names as $name) if (is_file($root . '/' . $name)) unlink($root . '/' . $name);
    if (is_file($probe)) unlink($probe);
    if (is_file($root . '/private/logs/aeat-cron-bootstrap-last.json')) {
        unlink($root . '/private/logs/aeat-cron-bootstrap-last.json');
    }
    if (is_link($root . '/private/logs')) unlink($root . '/private/logs');
    foreach (['private/logs','private/outside','private/config','private',
              'src/Service','src','config','scripts'] as $path) {
        if (is_dir($root . '/' . $path)) rmdir($root . '/' . $path);
    }
    rmdir($root);
    rmdir(dirname($root));
}
