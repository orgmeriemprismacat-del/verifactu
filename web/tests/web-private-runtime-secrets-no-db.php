<?php
declare(strict_types=1);

/** No network/DB: exercise the real WEB private-INI loader in isolated PHP processes. */
$web = dirname(__DIR__);
$source = $web . '/app/inc/WebRuntimeSecrets.php';
$layout = $web . '/app/PrismaWebLayout.php';
$base = sys_get_temp_dir() . '/web-private-ini-' . bin2hex(random_bytes(7));
$fixture = $base . '/htdocs';
$privateConfig = $fixture . '/private/config';
$public = $fixture . '/public';
mkdir($fixture . '/app/inc', 0700, true);
mkdir($privateConfig, 0700, true);
mkdir($public, 0700, true);
copy($source, $fixture . '/app/inc/WebRuntimeSecrets.php');
copy($layout, $fixture . '/app/PrismaWebLayout.php');
$tests = [];
$skipped = [];
$run = static function (string $root, string $host, array $environment = []) use ($base): array {
    $script = $base . '/run-' . bin2hex(random_bytes(5)) . '.php';
    file_put_contents($script, <<<'RUN'
<?php
$_SERVER['HTTP_HOST'] = $argv[2];
try {
    require_once $argv[1] . (is_file($argv[1] . '/app/PrismaWebLayout.php')
        ? '/app/PrismaWebLayout.php' : '/PrismaWebLayout.php');
    echo json_encode([
        'ok' => true,
        'loaded' => getenv('WEB_RUNTIME_SECRETS_LOADED'),
        'env' => getenv('SIF_ENV'),
        'database' => getenv('WEB_DB_NAME'),
        'token_ok' => strlen((string) getenv('WEB_DEV_PREFLIGHT_TOKEN')) >= 32,
        'sif_db_imported' => getenv('SIF_DB_PASSWORD') !== false,
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
    exit(1);
}
RUN
    );
    $env = getenv();
    foreach (array_keys($env) as $key) {
        if (preg_match('/^(?:WEB_|SIF_|REDSYS_|GROUPED_PAYMENT_)/D', (string) $key)) {
            unset($env[$key]);
        }
    }
    foreach ($environment as $key => $value) $env[$key] = $value;
    $process = proc_open([PHP_BINARY, $script, $root, $host],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $base, $env);
    if (!is_resource($process)) throw new RuntimeException('No PHP process');
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $code = proc_close($process);
    unlink($script);
    return [$code, json_decode($out, true, 512, JSON_THROW_ON_ERROR), $err];
};
$record = static function (string $name, bool $ok) use (&$tests): void {$tests[$name] = $ok;};
$remove = static function (string $path) use (&$remove): void {
    if (!file_exists($path) && !is_link($path)) return;
    if (!is_dir($path) || is_link($path)) {unlink($path); return;}
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $child) $remove($child->getPathname());
    rmdir($path);
};
$ini = $privateConfig . '/runtime-secrets.ini';
try {
    [$code, $response] = $run($fixture, 'web-dev.prisma.cat');
    $record('missing-ini-preserves-host-env', $code === 0 && $response['ok'] === true
        && $response['loaded'] === false && $response['env'] === false);

    file_put_contents($ini, "SIF_ENV=development\nWEB_DB_NAME=web_dev\nWEB_DB_HOST=localhost\nWEB_DB_USER=fixture-user\nWEB_DB_PASSWORD=fixture-only\n"
        . "WEB_DEV_PREFLIGHT_TOKEN=abcdefghijklmnopqrstuvwxyz123456\nSIF_DB_PASSWORD=must-not-import\n");
    [$code, $response] = $run($fixture, 'web-dev.prisma.cat');
    $record('private-ini-loaded-before-preflight', $code === 0 && $response['loaded'] === '1'
        && $response['env'] === 'development' && $response['database'] === 'web_dev'
        && $response['token_ok'] === true && $response['sif_db_imported'] === false);

    [$code, $response] = $run($fixture, 'web-pre.prisma.cat');
    $record('host-environment-mismatch-fails-closed', $code !== 0 && $response['ok'] === false
        && str_contains($response['error'], 'host and environment mismatch'));

    [$code, $response] = $run($fixture, 'web-dev.prisma.cat', ['SIF_ENV' => 'production']);
    $record('process-environment-conflict-fails-closed', $code !== 0 && $response['ok'] === false
        && str_contains($response['error'], 'Conflicting WEB environment'));

    [$code, $response] = $run($fixture, 'web-dev.prisma.cat', ['WEB_DB_NAME' => 'web_pre']);
    $record('process-database-conflict-fails-closed', $code !== 0 && $response['ok'] === false
        && str_contains($response['error'], 'Conflicting WEB database'));

    file_put_contents($ini, "SIF_ENV=development\nWEB_DB_NAME=web_dev\nWEB_DB_PASSWORD=\"a\"\nBAD!\n");
    [$code, $response] = $run($fixture, 'web-dev.prisma.cat');
    $record('malformed-ini-is-rejected-without-path', $code !== 0 && $response['ok'] === false
        && $response['error'] === 'Invalid WEB private runtime configuration.');

    unlink($ini);
    $exposed = $public . '/exposed.ini';
    file_put_contents($exposed, "SIF_ENV=development\n");
    if (@symlink($exposed, $ini)) {
        [$code, $response] = $run($fixture, 'web-dev.prisma.cat');
        $record('public-symlink-rejected', $code !== 0 && $response['ok'] === false
            && $response['error'] === 'Unsafe WEB private runtime configuration.');
        unlink($ini);
    } else {
        $skipped[] = 'public-symlink-rejected (symlinks unavailable)';
    }
    unlink($exposed);

    $payFlat = $base . '/checkout-release';
    mkdir($payFlat, 0700, true);
    copy($layout, $payFlat . '/PrismaWebLayout.php');
    [$code, $response] = $run($payFlat, 'pay-dev.prisma.cat');
    $record('flat-pay-layout-does-not-import-web-private-ini', $code === 0
        && $response['ok'] === true && $response['loaded'] === false);
} finally {
    $remove($base);
}
$failed = array_keys(array_filter($tests, static fn(bool $v): bool => !$v));
echo json_encode(['scope'=>'WEB_PRIVATE_INI_NO_DB', 'passed'=>count($tests)-count($failed),
    'total'=>count($tests), 'skipped'=>$skipped, 'failed'=>$failed], JSON_PRETTY_PRINT) . PHP_EOL;
exit($failed === [] ? 0 : 1);
