<?php

declare(strict_types=1);

// Real Comvive CLI script + real private INI loader, but entirely synthetic
// configuration/DB. Never reads production secrets, calls AEAT or issues money.
if (PHP_SAPI !== 'cli') {
    exit(2);
}

$source = dirname(__DIR__) . '/scripts/comvive-uc023-operation-date-inspect.php';
$loader = dirname(__DIR__) . '/config/load-runtime-secrets.php';
$base = sys_get_temp_dir() . '/uc023-config-bootstrap-' . bin2hex(random_bytes(8));
foreach (['', '/scripts', '/src', '/config', '/private', '/private/config', '/private/logs'] as $dir) {
    if (!is_dir($base . $dir) && !mkdir($base . $dir, 0700)) {
        throw new RuntimeException('Cannot create private synthetic test fixture');
    }
}
$reportPath = $base . '/private/logs/uc023-operation-date-last.json';
$iniPath = $base . '/private/config/runtime-secrets.ini';
$configPath = $base . '/config/sif.php';
$configuration = <<<'PHP'
<?php
require_once __DIR__ . '/load-runtime-secrets.php';
return ['env' => getenv('SIF_ENV') ?: 'local'];
PHP;
$fakeClasses = <<<'PHP'
<?php
namespace Prisma\Sif\Database {
    final class FakeDb extends \PDO {
        public function __construct() {}
        public function inTransaction(): bool { return false; }
        public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false {
            if ($query !== 'SELECT DATABASE()') {
                throw new \RuntimeException('Unexpected query in isolated fake DB');
            }
            return new FakeDbStatement();
        }
    }
    final class FakeDbStatement extends \PDOStatement {
        public function __construct() {}
        public function fetchColumn(int $column = 0): mixed { return 'sif_dev'; }
    }
    final class ConnectionFactory {
        public static function make(array $configuration): \PDO {
            if (($configuration['env'] ?? null) !== 'development') {
                throw new \RuntimeException('Cross-environment DB access attempted');
            }
            return new FakeDb();
        }
    }
}
namespace Prisma\Sif\Service {
    final class FiscalOperationDateReadinessInspector {
        public function inspect(\PDO $db): array {
            return [
                'snapshot_consistent' => true,
                'has_dated_sample' => true,
                'e2e_verified' => false,
                'safe_to_merge_from_this_report_alone' => false,
            ];
        }
    }
}
PHP;

$cleanup = static function (string $dir) use (&$cleanup): void {
    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        $path = $dir . '/' . $name;
        if (is_dir($path) && !is_link($path)) $cleanup($path);
        else unlink($path);
    }
    rmdir($dir);
};
$copy = static function (string $from, string $to): void {
    if (!copy($from, $to)) throw new RuntimeException('Cannot copy isolated fixture');
};
$test = static function (string $name, callable $assertion) use (&$passed): void {
    if (!$assertion()) throw new RuntimeException('FAIL: ' . $name);
    ++$passed;
    echo 'PASS: ', $name, PHP_EOL;
};

$passed = 0;
try {
    $copy($source, $base . '/scripts/comvive-uc023-operation-date-inspect.php');
    $copy($loader, $base . '/config/load-runtime-secrets.php');
    file_put_contents($configPath, $configuration);
    file_put_contents($base . '/src/autoload.php', $fakeClasses);

    $run = static function (string $runtimeValue, bool $noCliArgv = false, bool $extraArg = false)
        use ($base, $iniPath, $reportPath): array {
        file_put_contents($iniPath, 'SIF_ENV="' . $runtimeValue . '"' . "\n");
        if (is_file($reportPath)) unlink($reportPath);
        $command = [PHP_BINARY];
        if ($noCliArgv) {
            array_push($command, '-d', 'register_argc_argv=0');
        }
        $command[] = $base . '/scripts/comvive-uc023-operation-date-inspect.php';
        if ($extraArg) $command[] = '--send-aeat';
        // Do not inherit process secrets, credentials, or SIF_ENV from CI.
        $process = proc_open($command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $base, ['PATH' => getenv('PATH') ?: '/usr/bin:/bin']);
        if (!is_resource($process)) throw new RuntimeException('Cannot execute isolated PHP CLI');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        $data = is_file($reportPath) ? json_decode((string) file_get_contents($reportPath), true) : null;
        return ['exit' => $exit, 'data' => $data, 'out' => $stdout, 'error' => $stderr];
    };

    $dev = $run('development');
    $test('private INI sets DEV without inherited SIF_ENV', static fn(): bool =>
        $dev['exit'] === 0
        && ($dev['data']['stage'] ?? null) === 'DONE'
        && ($dev['data']['status'] ?? null) === 'SNAPSHOT_CONSISTENT_REVIEW_REQUIRED'
        && ($dev['data']['e2e_verified'] ?? null) === false);

    $argvOff = $run('development', true);
    $test('Comvive without register_argc_argv still runs parameterless', static fn(): bool =>
        $argvOff['exit'] === 0 && ($argvOff['data']['stage'] ?? null) === 'DONE');

    $prod = $run('production');
    $test('PROD INI fails before database access', static fn(): bool =>
        $prod['exit'] !== 0
        && ($prod['data']['stage'] ?? null) === 'ENVIRONMENT'
        && ($prod['data']['error_code'] ?? null) === 'DEV_ENVIRONMENT_NOT_DEVELOPMENT'
        && ($prod['data']['ok'] ?? null) === false);

    $invalidArgs = $run('development', false, true);
    $test('CLI arguments cannot trigger inspector or report writes', static fn(): bool =>
        $invalidArgs['exit'] === 2 && $invalidArgs['data'] === null);

    file_put_contents($configPath, "<?php throw new \\RuntimeException('PRIVATE-SENSITIVE-PATH');\n");
    $bootstrap = $run('development');
    $test('config loading failure remains redacted and distinct', static fn(): bool =>
        $bootstrap['exit'] !== 0
        && ($bootstrap['data']['stage'] ?? null) === 'CONFIG'
        && ($bootstrap['data']['error_code'] ?? null) === 'DEV_CONFIG_BOOTSTRAP_UNAVAILABLE'
        && !str_contains(json_encode($bootstrap['data']), 'PRIVATE-SENSITIVE-PATH'));
    file_put_contents($configPath, $configuration);
    echo "UC023 Comvive config bootstrap: {$passed} PASS\n";
} finally {
    $cleanup($base);
}
