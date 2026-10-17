<?php

declare(strict_types=1);
/** Full CLI subprocess boundary, fake PDO and fake config, no network/SQL server. */
if (PHP_SAPI !== 'cli') { exit(2); }
$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/uc117-cli-' . bin2hex(random_bytes(8));
mkdir($dir . '/sif/src/Service', 0700, true);
mkdir($dir . '/sif/scripts', 0700, true);
mkdir($dir . '/sif/config', 0700, true);
try {
    copy($root . '/src/Service/CommercialEntitlementLifecycleAudit.php',
        $dir . '/sif/src/Service/CommercialEntitlementLifecycleAudit.php');
    copy($root . '/scripts/audit-uc117-entitlement-lifecycle.php',
        $dir . '/sif/scripts/audit-uc117-entitlement-lifecycle.php');
    file_put_contents($dir . '/sif/config/sif.php', <<<'PHP_CONFIG'
<?php
return ['env' => getenv('SIF_ENV') ?: 'development'];
PHP_CONFIG);
    file_put_contents($dir . '/sif/src/autoload.php', <<<'PHP_AUTO'
<?php
require __DIR__ . '/Service/CommercialEntitlementLifecycleAudit.php';
require __DIR__ . '/fake-db.php';
PHP_AUTO);
    file_put_contents($dir . '/sif/src/fake-db.php', <<<'PHP_FAKE'
<?php
namespace Prisma\Sif\Database {
final class ConnectionFactory {
    public static function make(array $config): \PDO { return new \Uc117FakeConnection(); }
}
}
namespace {
    final class Uc117FakeConnection extends \PDO {
        private bool $active = false;
        private bool $readOnlyArmed = false;
        public function __construct() {}
        public function exec(string $statement): int|false {
            if ($statement !== 'SET TRANSACTION READ ONLY') {
                throw new \RuntimeException('DML not allowed');
            }
            $this->readOnlyArmed = true;
            return 0;
        }
        public function beginTransaction(): bool {
            if (!$this->readOnlyArmed) throw new \RuntimeException('Must arm READ ONLY first');
            $this->active = true;
            return true;
        }
        public function inTransaction(): bool { return $this->active; }
        public function rollBack(): bool { $this->active = false; return true; }
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            if (!$this->active || !str_starts_with(ltrim($query), 'SELECT')) {
                throw new \RuntimeException('Schema query outside READ ONLY transaction');
            }
            return new Uc117FakeStatement('engines');
        }
        public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false {
            if ($query === 'SELECT DATABASE()') {
                return new Uc117FakeStatement('db');
            }
            if (!$this->active || !str_starts_with(ltrim($query), 'SELECT')) {
                throw new \RuntimeException('Data query outside READ ONLY transaction');
            }
            foreach (\Prisma\Sif\Service\CommercialEntitlementLifecycleAudit::queryPlan() as $key=>$sql) {
                if ($query === $sql) return new Uc117FakeStatement($key);
            }
            throw new \RuntimeException('Unexpected SQL');
        }
    }
    final class Uc117FakeStatement extends \PDOStatement {
        public function __construct(private string $kind) {}
        public function execute(?array $params = null): bool { return true; }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
            if ($this->kind !== 'engines') throw new \RuntimeException('Unexpected row fetch');
            return [
                ['TABLE_NAME'=>'commercial_entitlement','ENGINE'=>'InnoDB'],
                ['TABLE_NAME'=>'commercial_entitlement_event','ENGINE'=>'InnoDB'],
            ];
        }
        public function fetchColumn(int $column=0): mixed {
            if ($this->kind === 'db') return getenv('UC117_FAKE_DB') ?: 'sif_dev';
            if ($this->kind === 'entitlements') return '3';
            if ($this->kind === 'events') return '8';
            return '0';
        }
    }
}
PHP_FAKE);
    $cases = [
        ['dev successful read only', ['--read-only'], 'development', 'sif_dev', false, 0, true],
        ['explicit option required', [], 'development', 'sif_dev', false, 2, false],
        ['wrong database refused', ['--read-only'], 'development', 'factures', false, 2, false],
        ['production implicit refused', ['--read-only'], 'production', 'factures', false, 2, false],
        ['production explicit read only', ['--read-only'], 'production', 'factures', true, 0, true],
        ['test mapped database', ['--read-only'], 'test', 'sif_test', false, 0, true],
        ['pre mapped database', ['--read-only'], 'preproduction', 'sif_pre', false, 0, true],
    ];
    $passed = 0;
    foreach ($cases as [$name,$args,$envName,$dbName,$allowProd,$expectedExit,$expectJson]) {
        $cmd = array_merge([PHP_BINARY, $dir . '/sif/scripts/audit-uc117-entitlement-lifecycle.php'], $args);
        $env = array_merge($_ENV, [
            'SIF_ENV'=>$envName, 'SIF_DB_DSN'=>'mysql:host=fake;dbname=unused',
            'UC117_FAKE_DB'=>$dbName, 'SIF_UC117_EXPECTED_DATABASE'=>$allowProd?'factures':'',
        ]);
        $pipes = [];
        $proc = proc_open($cmd, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, $dir, $env);
        if (!is_resource($proc)) throw new \RuntimeException('Could not run synthetic CLI');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($proc);
        $json = json_decode($stdout,true);
        $ok = $exit === $expectedExit
            && (($expectJson && is_array($json) && ($json['read_only']??false)===true
                 && ($json['production_authorized']??true)===false)
                || (!$expectJson && !is_array($json)))
            && !str_contains($stdout . $stderr, 'mysql:host=')
            && !str_contains($stdout . $stderr, 'holder')
            && !str_contains($stdout . $stderr, 'DNI');
        if (!$ok) throw new \RuntimeException("FAIL $name: exit=$exit stdout=$stdout stderr=$stderr");
        $passed++;
        echo "PASS $name\n";
    }
    echo "UC117 CLI synthetic boundary: $passed/" . count($cases) . " PASS (no database).\n";
} finally {
    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,
        FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iter as $item) { $item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname()); }
    rmdir($dir);
}
