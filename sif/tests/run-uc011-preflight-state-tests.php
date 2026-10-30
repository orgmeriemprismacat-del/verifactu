<?php

declare(strict_types=1);

// Standalone UC-011 decision-state tests. No MySQL, no network and no DDL/DML.
// This does NOT validate execution of SQL statements in MySQL.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

final class Uc011PreflightStatementStub extends \PDOStatement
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
        return $this->value === false ? [] : [['SHA256' => $this->value]];
    }

    public function errorCode(): ?string
    {
        return '00000';
    }
}

final class Uc011PreflightPdoStub extends \PDO
{
    public array $queries = [];

    public function __construct(
        private array $tables,
        private ?string $ledgerHash,
        private array $countOverrides = []
    ) {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query;
        if (str_contains($query, 'information_schema.TABLES')) {
            return new Uc011PreflightStatementStub(
                fn (array $args): int => (int) in_array($args[0], $this->tables, true)
            );
        }
        if (str_contains($query, 'SELECT SHA256 FROM sif_schema_migration')) {
            return new Uc011PreflightStatementStub(
                fn (array $args): string|false => $this->ledgerHash ?? false
            );
        }
        if (str_starts_with(ltrim($query), 'SELECT COUNT(*)')) {
            $value = 0;
            foreach ($this->countOverrides as $phrase => $count) {
                if (str_contains($query, $phrase)) {
                    $value = $count;
                    break;
                }
            }
            return new Uc011PreflightStatementStub(fn (array $args): int => $value);
        }
        throw new \LogicException('Unexpected prepared query in the UC-011 unit harness');
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $this->queries[] = $query;
        $value = 0;
        foreach ($this->countOverrides as $phrase => $count) {
            if (str_contains($query, $phrase)) {
                $value = $count;
                break;
            }
        }
        $stmt = new Uc011PreflightStatementStub(fn (array $args): int => $value);
        $stmt->execute();
        return $stmt;
    }
}

$migrationPath = dirname(__DIR__) .
    '/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
if (!is_file($migrationPath)) {
    fwrite(STDERR, "[FAIL] UC-011 migration SQL not found\n");
    exit(1);
}
$hash = hash_file('sha256', $migrationPath);
$tests = [
    'schema clean and not applied' => [
        new Uc011PreflightPdoStub(['sif_schema_migration'], null), 'NOT_APPLIED', true, 0,
    ],
    'already applied, cannot rerun' => [
        new Uc011PreflightPdoStub(['sif_schema_migration','historical_invoice_legacy_coverage'], $hash),
        'APPLIED', false, 0,
    ],
    'hash tampering blocks' => [
        new Uc011PreflightPdoStub(['sif_schema_migration','historical_invoice_legacy_coverage'], str_repeat('0', 64)),
        'LEDGER_HASH_MISMATCH', false, 0,
    ],
    'DDL partial, no ledger row' => [
        new Uc011PreflightPdoStub(['sif_schema_migration','historical_invoice_legacy_coverage'], null),
        'PARTIAL_TABLE_WITHOUT_LEDGER', false, 0,
    ],
    'ledger row but no table' => [
        new Uc011PreflightPdoStub(['sif_schema_migration'], $hash),
        'LEDGER_WITHOUT_TABLE', false, 0,
    ],
    'entire ledger missing' => [
        new Uc011PreflightPdoStub([], null),
        'MISSING_MIGRATION_LEDGER', false, 0,
    ],
    'noncanonical legacy relation tokens block' => [
        new Uc011PreflightPdoStub(
            ['sif_schema_migration'], null,
            ['CAST(fr.SOURCE_TYPE AS BINARY)' => 1]
        ),
        'NOT_APPLIED', false, 1,
    ],
    'noncanonical historical line origin blocks' => [
        new Uc011PreflightPdoStub(
            ['sif_schema_migration'], null,
            ['CAST(l.SOURCE_TYPE AS BINARY)' => 1]
        ),
        'NOT_APPLIED', false, 1,
    ],
    'duplicate historical relations block' => [
        new Uc011PreflightPdoStub(
            ['sif_schema_migration'], null,
            ['GROUP BY SOURCE_ID, UUID_FACTURA HAVING COUNT(*) > 1' => 1]
        ),
        'NOT_APPLIED', false, 1,
    ],
    'historical invoice without a legacy source link blocks' => [
        new Uc011PreflightPdoStub(
            ['sif_schema_migration'], null,
            ["FROM factura f\n                 WHERE f.ESTAT_FACTURA = 'HISTORICAL'" => 1]
        ),
        'NOT_APPLIED', false, 1,
    ],
    'orphan historical claim blocks' => [
        new Uc011PreflightPdoStub(
            ['sif_schema_migration','historical_invoice_legacy_coverage'], $hash,
            ['WHERE f.UUID_FACTURA IS NULL' => 1]
        ),
        'APPLIED', false, 1,
    ],
];

$passed = 0;
foreach ($tests as $label => [$pdo, $expectedState, $expectedReady, $expectedCount]) {
    try {
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($pdo);
        $valid = $report['schema_state'] === $expectedState
            && $report['ready_for_schema_migration'] === $expectedReady
            && $report['blocking_count'] === $expectedCount
            && $report['read_only'] === true
            && $report['production_authorized'] === false;
        foreach ($pdo->queries as $sql) {
            if (preg_match('/^\\s*(INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE)\\b/i', $sql)) {
                $valid = false;
            }
        }
        echo $valid ? '[PASS] ' : '[FAIL] ', $label, PHP_EOL;
        $passed += (int) $valid;
    } catch (\Throwable $exception) {
        echo '[FAIL] ', $label, ': ', $exception->getMessage(), PHP_EOL;
    }
}
echo "UC-011 preflight decision state tests: {$passed}/", count($tests), " passed\n";
exit($passed === count($tests) ? 0 : 1);
