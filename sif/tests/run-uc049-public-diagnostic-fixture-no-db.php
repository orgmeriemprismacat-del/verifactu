<?php

declare(strict_types=1);

/**
 * Executes the REAL public diagnostic in a synthetic isolated PAY root.
 * PHP CLI only, with fake environment and deliberately unavailable PDO.
 * No production config/DB, HTTP, FTP, SMTP, AEAT, payments or invoices.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower((string) getenv('SIF_ENV')), ['production','preproduction'], true)) {
    fwrite(STDERR, "Offline diagnostic fixture only\n");
    exit(2);
}

$source = dirname(__DIR__) . '/public/maintenance/uc049-payment-fiscal-diagnostic.php';
if (!is_file($source)) exit(2);
$root = sys_get_temp_dir() . '/uc049-diag-' . bin2hex(random_bytes(8));
$dirs = ['public/maintenance','private/config','src','config'];
try {
    foreach ($dirs as $name) {
        if (!mkdir($root . '/' . $name, 0700, true)) {
            throw new RuntimeException('Cannot prepare isolated fixture directory');
        }
    }
    $diagnostic = $root . '/public/maintenance/uc049-payment-fiscal-diagnostic.php';
    if (!copy($source, $diagnostic)) throw new RuntimeException('Cannot install fixture diagnostic');
    file_put_contents($root . '/config/load-runtime-secrets.php',
        "<?php putenv('SIF_ENV=development');\n");
    file_put_contents($root . '/config/sif.php',
        "<?php return ['env'=>'development','aeat'=>['mode'=>'test']];\n");
    file_put_contents($root . '/src/autoload.php', <<<'STUB'
<?php
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make(array $config): \PDO {
            throw new \RuntimeException('Synthetic SIF DB not configured');
        }
        public static function makeLegacy(array $config): \PDO {
            throw new \RuntimeException('Synthetic WEB DB not configured');
        }
    }
}
STUB
    );
    $wrapper = $root . '/wrapper.php';
    file_put_contents($wrapper, <<<'WRAPPER'
<?php
$_SERVER['HTTP_HOST'] = (string) ($argv[1] ?? '');
$_SERVER['HTTPS'] = 'on';
$_SERVER['REQUEST_METHOD'] = (string) ($argv[2] ?? '');
$_POST = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_POST['token'] = (string) ($argv[3] ?? '');
    $_POST['ds_order'] = (string) ($argv[4] ?? '');
}
require __DIR__ . '/public/maintenance/uc049-payment-fiscal-diagnostic.php';
WRAPPER
    );

    $run = static function (string $host, string $method, string $token = '', string $order = '')
        use ($wrapper, $root): array {
        $process = proc_open([PHP_BINARY, $wrapper, $host, $method, $token, $order],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, $root,
            ['SIF_ENV'=>'development']);
        if (!is_resource($process)) throw new RuntimeException('Cannot start fixture PHP');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0 || !is_string($stdout) || $stderr !== '') {
            throw new RuntimeException('Diagnostic fixture subprocess failed without publishing sensitive output');
        }
        return ['raw'=>$stdout, 'parsed'=>json_decode($stdout, true)];
    };
    $check = static function (bool $condition, string $label): void {
        if (!$condition) throw new RuntimeException('Offline diagnostic FAIL: ' . $label);
        echo 'PASS ' . $label . "\n";
    };

    $token = rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
    $tokenFile = $root . '/private/config/runtime-payment-diagnostic.token';
    file_put_contents($tokenFile, $token . "\n");
    chmod($tokenFile, 0600);

    $get = $run('pay-dev.prisma.cat','GET');
    $check(str_contains($get['raw'], '<form method="post"')
        && file_exists($tokenFile), 'GET shows only form and never consumes secret');
    $wrongHost = $run('pay.prisma.cat','POST',$token);
    $check(($wrongHost['raw'] ?? '') === 'Not found' && file_exists($tokenFile),
        'Production host denied before token read');

    $wrongToken = $run('pay-dev.prisma.cat','POST',str_repeat('Z',48));
    $check(($wrongToken['parsed']['error'] ?? '') === 'UNAUTHORIZED' && file_exists($tokenFile),
        'Invalid credential never consumes token');

    $valid = $run('pay-dev.prisma.cat','POST',$token,'375760856418');
    $report = $valid['parsed'];
    $check(is_array($report) && ($report['diagnostic_status'] ?? '') === 'PARTIAL'
        && ($report['sif_database_connected'] ?? true) === false,
        'SIF connection error still returns useful PARTIAL diagnostic');
    $check(($report['issues'] ?? null) === ['SIF_DATABASE_UNAVAILABLE']
        && ($report['source_checks']['REDSYS_WORKER'] ?? '') === 'MISSING_OR_UNREADABLE'
        && ($report['read_only'] ?? false) === true,
        'Source checks survive missing MySQL; no economic work attempted');
    $check(!file_exists($tokenFile),
        'Successful POST destroys the token before any DB operation');

    $replay = $run('pay-dev.prisma.cat','POST',$token);
    $check(($replay['parsed']['error'] ?? '') === 'UNAUTHORIZED',
        'Same token cannot authorize a second diagnostic');

    echo "UC049 PAY-DEV public diagnostic fixture: 7/7 checks PASS; no network/MySQL/SMTP\n";
} finally {
    if (is_dir($root)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->isDir() && !$entry->isLink()) @rmdir($entry->getPathname());
            else @unlink($entry->getPathname());
        }
        @rmdir($root);
    }
}
