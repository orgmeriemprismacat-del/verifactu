<?php

declare(strict_types=1);

// Exercise the actual UC011 aggregate preflight with a read-only PDO double.
// No real MySQL connection, migration runner or ledger mutation.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

final class Uc011CoveragePreflightFakeStatement extends PDOStatement
{
    private mixed $value = false;

    public function __construct(private Closure $resolve) {}

    public function execute(?array $params = null): bool
    {
        $this->value = ($this->resolve)($params ?? []);
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->value;
    }
}

final class Uc011CoveragePreflightFakePdo extends PDO
{
    public int $reads = 0;
    public array $queries = [];
    public function __construct(
        public bool $hasClaims,
        public bool $hasLedger,
        public ?string $recordedHash,
        public array $counts = []
    ) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->reads++;
        if (str_contains($query, 'information_schema.TABLES')) {
            return new Uc011CoveragePreflightFakeStatement(
                fn (array $args): int => match($args[0] ?? null) {
                    'historical_invoice_legacy_coverage' => (int) $this->hasClaims,
                    'sif_schema_migration' => (int) $this->hasLedger,
                    default => 0,
                }
            );
        }
        if (str_contains($query, 'SELECT SHA256 FROM sif_schema_migration')) {
            return new Uc011CoveragePreflightFakeStatement(
                fn (): string|false => $this->recordedHash ?? false
            );
        }
        throw new RuntimeException('Unexpected UC011 SQL in fake PDO');
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->reads++;
        $this->queries[] = $query;
        $statement = new Uc011CoveragePreflightFakeStatement(
            function () use ($query): mixed {
                foreach ($this->counts as $needle => $count) {
                    if (str_contains($query, $needle)) {
                        return $count;
                    }
                }
                return 0;
            }
        );
        $statement->execute([]);
        return $statement;
    }
}

$path = dirname(__DIR__) . '/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
if (!is_file($path)) {
    fwrite(STDERR, "UC011_CANONICAL_MIGRATION_FILE_MISSING\n");
    exit(2);
}
$expectedHash = hash_file('sha256', $path);
if (!is_string($expectedHash)) {
    fwrite(STDERR, "UC011_CANONICAL_MIGRATION_HASH_UNAVAILABLE\n");
    exit(2);
}
$passed = 0;
$failures = [];
$case = static function (
    string $label, Uc011CoveragePreflightFakePdo $pdo,
    string $expectedState, bool $expectedReady
) use (&$passed, &$failures): void {
    try {
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($pdo);
        if (($report['schema_state'] ?? '') !== $expectedState
            || HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($report) !== $expectedReady
            || ($report['production_authorized'] ?? null) !== false
            || $pdo->reads < 4) {
            throw new RuntimeException('Unexpected UC011 preflight result');
        }
        $passed++;
        echo "[PASS] {$label}\n";
    } catch (Throwable $error) {
        $failures[] = $label . ':' . get_class($error);
        echo "[FAIL] {$label}\n";
    }
};

$case('applied-clean', new Uc011CoveragePreflightFakePdo(true,true,$expectedHash),
    'APPLIED', true);
$case('valid-string-zero-count', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['HAVING COUNT(*) > 1'=>'0000']
    ), 'APPLIED', true);
$case('create-only-no-ledger', new Uc011CoveragePreflightFakePdo(true,true,null),
    'PARTIAL_TABLE_WITHOUT_LEDGER', false);
$case('wrong-ledger-hash', new Uc011CoveragePreflightFakePdo(true,true,str_repeat('f',64)),
    'LEDGER_HASH_MISMATCH', false);
$case('ledger-without-table', new Uc011CoveragePreflightFakePdo(false,true,$expectedHash),
    'LEDGER_WITHOUT_TABLE', false);
$case('missing-table-and-record', new Uc011CoveragePreflightFakePdo(false,true,null),
    'NOT_APPLIED', false);
$case('missing-ledger', new Uc011CoveragePreflightFakePdo(false,false,null),
    'MISSING_MIGRATION_LEDGER', false);
$case('unclaimed-relations', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['FROM historical_invoice_legacy_coverage claims' => 1]
    ), 'APPLIED', false);
$case('duplicate-origin-relations', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['HAVING COUNT(*) > 1' => 1]
    ), 'APPLIED', false);
$case('historical-line-source-mismatch-blocked', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['SELECT EXISTS (' => 1]
    ), 'APPLIED', false);
$case('orphan-historical-R-without-original-blocked', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['AND r.TIPUS_SERIE = \'R\'' => 1]
    ), 'APPLIED', false);
$case('historical-R-parent-not-fiscally-valid-blocked', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['rr.MODE_RECTIFICACIO NOT IN' => 1]
    ), 'APPLIED', false);

$pdo = new Uc011CoveragePreflightFakePdo(true, true, $expectedHash);
$report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($pdo);
$aeatQueries = array_values(array_filter(
    $pdo->queries,
    static fn (string $sql): bool => str_contains($sql,
        "COALESCE(f.ESTAT_AEAT, '') <> 'NO_VERIFACTU'")
));
if (count($aeatQueries) === 2
    && HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($report) === true) {
    $passed++;
    echo "[PASS] both-target-and-claim-check-NO_VERIFACTU\n";
} else {
    $failures[] = 'NO_VERIFACTU not checked by both canonical lineage queries';
    echo "[FAIL] both-target-and-claim-check-NO_VERIFACTU\n";
}

$mustReject = static function (string $label, mixed $invalid) use (
    $expectedHash, &$passed, &$failures
): void {
    $db = new Uc011CoveragePreflightFakePdo(
        true, true, $expectedHash, ['HAVING COUNT(*) > 1'=>$invalid]
    );
    try {
        (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        $failures[] = $label . ':ACCEPTED_UNTRUSTED_COUNT';
        echo "[FAIL] {$label}\n";
    } catch (RuntimeException $error) {
        $passed++;
        echo "[PASS] {$label}\n";
    } catch (Throwable $error) {
        $failures[] = $label . ':' . get_class($error);
        echo "[FAIL] {$label}\n";
    }
};
foreach ([false,'0.5','1e0','99999999999999999999999999999',-1] as $i=>$invalid) {
    $mustReject('reject-untrusted-count-'.$i, $invalid);
}
echo json_encode([
    'suite'=>'uc011-coverage-inspect-fake-pdo',
    'passed'=>$passed, 'failed'=>count($failures), 'failures'=>$failures,
    'real_mysql'=>'NOT_EXECUTED', 'schema_writes'=>false,
], JSON_THROW_ON_ERROR), "\n";
exit($passed === 18 && $failures === [] ? 0 : 1);
