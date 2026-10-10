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
}

final class Uc011MigrationGatePdo extends \PDO
{
    public array $executedSql = [];
    public array $ledgerWrites = [];

    public function __construct(
        private array $tables,
        private array $countOverrides = []
    ) {}

    public function exec(string $statement): int|false
    {
        $this->executedSql[] = $statement;
        return 0;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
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
        throw new \LogicException('Unexpected prepared SQL in UC-011 gate harness');
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false
    {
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

$runner = new MigrationRunner(dirname(__DIR__) . '/database');
$passed = 0;
foreach ($cases as $label => [$tables, $overrides, $expectedBlocked]) {
    $pdo = new Uc011MigrationGatePdo($tables, $overrides);
    $blocked = false;
    try {
        $runner->migrate($pdo);
    } catch (\RuntimeException $exception) {
        $blocked = str_contains(
            $exception->getMessage(),
            'UC-011 legacy identity migration blocked by read-only preflight'
        );
    }

    $uc011Executed = false;
    foreach ($pdo->executedSql as $statement) {
        if (str_contains($statement, 'CREATE TABLE IF NOT EXISTS historical_invoice_legacy_coverage')) {
            $uc011Executed = true;
        }
    }
    $uc011LedgerWritten = in_array($uc011Migration, $pdo->ledgerWrites, true);

    $ok = $blocked === $expectedBlocked
        && $uc011Executed === !$expectedBlocked
        && $uc011LedgerWritten === !$expectedBlocked;
    echo $ok ? '[PASS] ' : '[FAIL] ', $label, PHP_EOL;
    $passed += (int) $ok;
}
echo "UC-011 migration gate: {$passed}/", count($cases), " passed\n";
exit($passed === count($cases) ? 0 : 1);
