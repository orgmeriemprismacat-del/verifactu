<?php

declare(strict_types=1);

// This runner tests the UC-011-specific MigrationRunner gate with PDO doubles.
// It never connects to a DB; it does not validate SQL syntax or MySQL semantics.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\MigrationRunner;

final class Uc011MigrationGateStatement extends \PDOStatement
{
    private mixed $value = false;

    public function __construct(private \Closure $resolve) {}

    public function execute(?array $params = null): bool
    {
        $this->value = ($this->resolve)($params ?? []);
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->value;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return is_array($this->value) ? $this->value : [];
    }

    public function errorCode(): ?string
    {
        return '00000';
    }
}

final class Uc011MigrationGatePdo extends \PDO
{
    public array $executedSql = [];
    public array $ledgerWrites = [];
    public int $lockAttempts = 0;
    public int $lockReleases = 0;

    public function __construct(
        private array $tables,
        private array $countOverrides = [],
        private bool $lockAvailable = true,
        private array $triggers = []
    ) {}

    public function exec(string $statement): int|false
    {
        $this->executedSql[] = $statement;
        return 0;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (str_contains($query, 'GET_LOCK')) {
            return new Uc011MigrationGateStatement(function (array $args): int {
                $this->lockAttempts++;
                return (int) $this->lockAvailable;
            });
        }
        if (str_contains($query, 'RELEASE_LOCK')) {
            return new Uc011MigrationGateStatement(function (array $args): int {
                $this->lockReleases++;
                return 1;
            });
        }
        if (str_contains($query, 'INSERT INTO sif_seed_migration')) {
            return new Uc011MigrationGateStatement(fn (array $args): bool => true);
        }
        if (str_contains($query, "TABLE_NAME = 'sif_seed_migration'")) {
            return new Uc011MigrationGateStatement(fn (array $args): int => 1);
        }
        if (str_contains($query, 'information_schema.TABLES')) {
            return new Uc011MigrationGateStatement(
                fn (array $args): int => (int) in_array($args[0], $this->tables, true)
            );
        }
        if (str_contains($query, 'SELECT SHA256 FROM sif_schema_migration')) {
            return new Uc011MigrationGateStatement(fn (array $args): bool => false);
        }
        if (str_contains($query, 'INSERT INTO sif_schema_migration')) {
            return new Uc011MigrationGateStatement(function (array $args): bool {
                $this->ledgerWrites[] = (string) ($args[0] ?? '');
                return true;
            });
        }
        if (str_starts_with(ltrim($query), 'SELECT COUNT(*)')) {
            $value = 0;
            foreach ($this->countOverrides as $phrase => $count) {
                if (str_contains($query, $phrase)) {
                    $value = $count;
                    break;
                }
            }
            return new Uc011MigrationGateStatement(fn (array $args): int => $value);
        }
        throw new \LogicException('Unexpected prepared SQL in UC-011 gate harness');
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false
    {
        $value = match (true) {
            $query === 'SELECT DATABASE()' => 'sif_test_fixture',
            str_contains($query, 'SELECT TABLE_NAME FROM information_schema.TABLES') => $this->tables,
            str_contains($query, 'SELECT SEED_FILE, SHA256') => [],
            str_contains($query, 'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS') => $this->triggers,
            str_contains($query, "TABLE_NAME = 'sif_seed_migration'") => 1,
            default => null,
        };
        if ($value !== null) {
            $statement = new Uc011MigrationGateStatement(fn (array $args): mixed => $value);
            $statement->execute();
            return $statement;
        }
        if (str_contains($query, 'SELECT MIGRATION_FILE, SHA256 FROM sif_schema_migration')) {
            $statement = new Uc011MigrationGateStatement(fn (array $args): array => []);
            $statement->execute();
            return $statement;
        }
        $value = 0;
        foreach ($this->countOverrides as $phrase => $count) {
            if (str_contains($query, $phrase)) {
                $value = $count;
                break;
            }
        }
        $statement = new Uc011MigrationGateStatement(fn (array $args): int => $value);
        $statement->execute();
        return $statement;
    }
}

$uc011Migration = '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
$cases = [
    'duplicate historical rows block DDL' => [
        ['sif_schema_migration'],
        ['GROUP BY SOURCE_ID, UUID_FACTURA HAVING COUNT(*) > 1' => 1],
        true,
    ],
    'historical invoice missing origin blocks DDL' => [
        ['sif_schema_migration'],
        ["FROM factura f\n                 WHERE f.ESTAT_FACTURA = 'HISTORICAL'" => 1],
        true,
    ],
    'partial DDL without ledger blocks retry' => [
        ['sif_schema_migration', 'historical_invoice_legacy_coverage'],
        [],
        true,
    ],
    'clean preflight permits migration execution' => [
        ['sif_schema_migration'],
        [],
        false,
    ],
];

// Isolate the migrations under test; other schema migrations require their own
// fixtures and must not be silently treated as no-op by this PDO double.
$directory = sys_get_temp_dir() . '/uc011-gate-' . bin2hex(random_bytes(8));
mkdir($directory . '/migrations', 0700, true);
mkdir($directory . '/seeds', 0700);
copy(dirname(__DIR__) . '/database/migrations/' . $uc011Migration,
    $directory . '/migrations/' . $uc011Migration);
$uc010Migration = '2026_10_08_000001_harden_uc010_declaration_immutability.sql';
$cases['busy migration lock blocks before all DDL'] = [
    ['sif_schema_migration'], [], true, false, [], false,
];
$cases['UC010 unsafe trigger blocks its DDL after UC011 succeeds'] = [
    ['sif_schema_migration'], [], true, true,
    ['trg_sif_declaration_no_update'], true,
];
$cases['UC010 and UC011 clean gates both allow DDL'] = [
    ['sif_schema_migration'], [], false, true, [], true,
];
$passed = 0;
try {
    foreach ($cases as $label => $case) {
        [$tables, $overrides, $expectedBlocked] = $case;
        $available = $case[3] ?? true;
        $triggers = $case[4] ?? [];
        $includeUc010 = $case[5] ?? false;
        $uc010Path = $directory . '/migrations/' . $uc010Migration;
        if ($includeUc010) {
            copy(dirname(__DIR__) . '/database/migrations/' . $uc010Migration, $uc010Path);
        } elseif (is_file($uc010Path)) {
            unlink($uc010Path);
        }
        $pdo = new Uc011MigrationGatePdo($tables, $overrides, $available, $triggers);
        $blocked = false;
        $message = '';
        try {
            (new MigrationRunner($directory))->migrate($pdo);
        } catch (\RuntimeException $exception) {
            $blocked = true;
            $message = $exception->getMessage();
        }
        $uc011Expected = $available && (!$expectedBlocked || $triggers !== []);
        $uc010Expected = $includeUc010 && !$expectedBlocked;
        $uc011Executed = false;
        foreach ($pdo->executedSql as $statement) {
            if (str_contains($statement, 'CREATE TABLE IF NOT EXISTS historical_invoice_legacy_coverage')) {
                $uc011Executed = true;
            }
        }
        $expectedReason = !$expectedBlocked ? '' : (!$available
            ? 'Another migration is running' : ($triggers !== []
                ? 'UC-010 trigger exists without migration ledger entry'
                : 'UC-011 legacy identity migration blocked by read-only preflight'));
        $ok = $blocked === $expectedBlocked
            && ($expectedReason === '' || str_contains($message, $expectedReason))
            && $uc011Executed === $uc011Expected
            && in_array($uc011Migration, $pdo->ledgerWrites, true) === $uc011Expected
            && in_array($uc010Migration, $pdo->ledgerWrites, true) === $uc010Expected
            && $pdo->lockAttempts === 1
            && $pdo->lockReleases === (int) $available
            && ($available || $pdo->executedSql === []);
        echo $ok ? '[PASS] ' : '[FAIL] ', $label, PHP_EOL;
        $passed += (int) $ok;
    }
} finally {
    foreach (glob($directory . '/migrations/*.sql') ?: [] as $file) {
        unlink($file);
    }
    rmdir($directory . '/migrations');
    rmdir($directory . '/seeds');
    rmdir($directory);
}
echo "UC-011/UC-010 combined migration gate: {$passed}/", count($cases), " passed\n";
exit($passed === count($cases) ? 0 : 1);
