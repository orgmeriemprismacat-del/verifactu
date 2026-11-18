<?php
declare(strict_types=1);

// Exercise the actual private prepend loader in an isolated htdocs layout.
// No HTTP server, database, SMTP or network is involved.
$base = sys_get_temp_dir() . '/pre-web-bootstrap-' . bin2hex(random_bytes(8));
$root = $base . '/htdocs';
$config = $root . '/private/config';
$public = $root . '/public';
foreach ([$root, $root . '/private', $config, $public] as $path) {
    if (!is_dir($path)) mkdir($path, 0700, true);
    chmod($path, 0700);
}
$bootstrap = $config . '/web-runtime-bootstrap.php';
copy(dirname(__DIR__) . '/private/config/web-runtime-bootstrap.php', $bootstrap);
chmod($bootstrap, 0600);
$launcher = $base . '/launch.php';
file_put_contents($launcher, <<<'PHP'
<?php
$_SERVER['HTTP_HOST'] = $argv[2];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['DOCUMENT_ROOT'] = $argv[1] . '/public';
require $argv[1] . '/private/config/web-runtime-bootstrap.php';
echo 'READY:' . json_encode([
    'environment' => getenv('SIF_ENV'), 'database' => getenv('WEB_DB_NAME'),
    'pay' => getenv('SIF_INTERNAL_API_BASE_URL'),
    'contact' => getenv('WEB_CONTACT_FORM_ENABLED'),
    'qa' => getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),
], JSON_THROW_ON_ERROR);
PHP
);
$ini = [
    'SIF_ENV'=>'preproduction', 'PRISMA_ENV'=>'preproduction',
    'WEB_DB_HOST'=>'pre-mysql.example.test', 'WEB_DB_PORT'=>'3306',
    'WEB_DB_NAME'=>'web_pre', 'WEB_DB_USER'=>'pre-user',
    'WEB_DB_PASSWORD'=>'synthetic-password',
    'SIF_INTERNAL_API_BASE_URL'=>'https://pay-pre.prisma.cat',
    'WEB_CONTACT_FORM_ENABLED'=>'1',
    'REDSYS_GATEWAY_URL'=>'https://sis-t.redsys.es:25443/sis/realizarPago',
];
$run = static function (array $values, string $host = 'web-pre.prisma.cat') use ($base, $root, $config, $launcher): array {
    $lines = [];
    foreach ($values as $key => $value) $lines[] = $key . '="' . $value . '"';
    file_put_contents($config . '/runtime-secrets.ini', implode("\n", $lines) . "\n");
    chmod($config . '/runtime-secrets.ini', 0600);
    $environment = getenv();
    foreach (array_keys($environment) as $key) {
        if (preg_match('/^(?:SIF_|WEB_|PRISMA_|REDSYS_|UC|INTRA_)/', $key)) unset($environment[$key]);
    }
    $process = proc_open([PHP_BINARY, $launcher, $root, $host],
        [1=>['pipe','w'], 2=>['pipe','w']], $pipes, $base, $environment);
    if (!is_resource($process)) throw new RuntimeException('PHP process unavailable');
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
    return [$exit, $out, $err];
};
$count = 0;
$expect = static function (bool $ok, string $case) use (&$count): void {
    if (!$ok) throw new RuntimeException($case);
    ++$count;
};
$remove = static function (string $path) use (&$remove): void {
    if (!is_dir($path) || is_link($path)) { if (file_exists($path) || is_link($path)) unlink($path); return; }
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $child) $remove($child->getPathname());
    rmdir($path);
};
try {
    [$exit,$out,$err] = $run($ini);
    $expect($exit === 0 && str_starts_with($out, 'READY:') && $err === '', 'PRE private bootstrap succeeds');
    $state = json_decode(substr($out, 6), true, 512, JSON_THROW_ON_ERROR);
    $expect($state['environment'] === 'preproduction' && $state['database'] === 'web_pre', 'PRE identity and own schema imported');
    $expect($state['pay'] === 'https://pay-pre.prisma.cat' && $state['contact'] === '1', 'PRE PAY URL and real-contact feature imported');
    $expect($state['qa'] === false, 'PRE needs neither QA nor a DEV preflight token');
    foreach ([['WEB_DB_NAME'=>'web_dev'], ['WEB_DB_NAME'=>'gestio'],
        ['SIF_ENV'=>'development'], ['SIF_ENV'=>'production'],
        ['SIF_INTERNAL_API_BASE_URL'=>'https://pay-dev.prisma.cat'],
        ['SIF_INTERNAL_API_BASE_URL'=>'https://pay.prisma.cat'],
        ['REDSYS_GATEWAY_URL'=>'https://sis.redsys.es/sis/realizarPago'],
        ['SIF_AEAT_PRODUCTION_ENABLED'=>'1'],
        ['SIF_DB_PASSWORD'=>'foreign-runtime-key']] as $bad) {
        [$exit,$out] = $run(array_replace($ini,$bad));
        $expect(!str_starts_with($out,'READY:'), 'cross-environment or production override rejected');
    }
    foreach (['web-dev.prisma.cat','www.prisma.cat','untrusted.example.test'] as $host) {
        [$exit,$out] = $run($ini,$host);
        $expect(!str_starts_with($out,'READY:'), 'PRE file rejects wrong host');
    }
    $dev = array_replace($ini, ['SIF_ENV'=>'development','PRISMA_ENV'=>'development',
        'WEB_DB_NAME'=>'web_dev','SIF_INTERNAL_API_BASE_URL'=>'https://pay-dev.prisma.cat',
        'WEB_DEV_PREFLIGHT_TOKEN'=>str_repeat('d',40)]);
    [$exit,$out,$err] = $run($dev,'web-dev.prisma.cat');
    $expect($exit === 0 && str_starts_with($out,'READY:') && $err === '', 'DEV private bootstrap remains supported');
    echo "PRE_PRIVATE_BOOTSTRAP_OK {$count} checks; configuration import only\n";
} finally { $remove($base); }
