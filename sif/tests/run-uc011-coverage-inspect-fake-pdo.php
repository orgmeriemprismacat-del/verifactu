<?php

declare(strict_types=1);

// Exercise the actual UC011 aggregate preflight with a read-only PDO double.
// No real MySQL connection, migration runner or ledger mutation.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

final class Uc011CoveragePreflightFakeStatement extends PDOStatement
{
    private mixed $value = false;

    public function __construct(private Closure $resolve, private ?string $sqlState = '00000',
        private bool $ledgerRows = false) {}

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
        if (!$this->ledgerRows || $mode !== \PDO::FETCH_ASSOC) {
            throw new \LogicException('UC011 fake: invalid ledger row protocol');
        }
        return $this->value === false ? [] : [['SHA256' => $this->value]];
    }

    public function errorCode(): ?string
    {
        return $this->sqlState;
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
        public array $counts = [],
        public array $sqlStates = []
    ) {}

    private function stateFor(string $sql): ?string
    {
        foreach ($this->sqlStates as $needle => $state) {
            if (str_contains($sql, $needle)) return $state;
        }
        return '00000';
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->reads++;
        if (str_contains($query, 'information_schema.TABLES')) {
            return new Uc011CoveragePreflightFakeStatement(
                fn (array $args): int => match($args[0] ?? null) {
                    'historical_invoice_legacy_coverage' => (int) $this->hasClaims,
                    'sif_schema_migration' => (int) $this->hasLedger,
                    default => 0,
                },
                $this->stateFor($query)
            );
        }
        if (str_contains($query, 'SELECT SHA256 FROM sif_schema_migration')) {
            return new Uc011CoveragePreflightFakeStatement(
                fn (): string|false => $this->recordedHash ?? false,
                $this->stateFor($query),
                true
            );
        }
        // C23 MigrationReadOnlyPdo executes all counts as prepared SELECTs.
        if (preg_match('/^\s*SELECT\s+(?:COUNT\(\*\)|EXISTS\s*\()/i', $query) === 1) {
            $this->queries[] = $query;
            return new Uc011CoveragePreflightFakeStatement(
                function () use ($query): mixed {
                    foreach ($this->counts as $needle => $count) {
                        if (str_contains($query, $needle)) return $count;
                    }
                    return 0;
                },
                $this->stateFor($query)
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
            },
            $this->stateFor($query)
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
    string $expectedState, bool $expectedReady, ?string $expectedBlockedGroup = null,
    ?bool $expectedSchemaReady = null
) use (&$passed, &$failures): void {
    try {
        $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($pdo);
        if (($report['schema_state'] ?? '') !== $expectedState
            || HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($report) !== $expectedReady
            || ($report['production_authorized'] ?? null) !== false
            || ($expectedSchemaReady !== null
                && ($report['ready_for_schema_migration'] ?? null) !== $expectedSchemaReady)
            || ($expectedBlockedGroup !== null
                && (($report['blocking_count'] ?? null) !== 1
                    || ($report['blocking_group_counts'][$expectedBlockedGroup] ?? null) !== 1))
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
        true,true,$expectedHash,['HAVING COUNT(*) > 1'=>'0']
    ), 'APPLIED', true);
$case('create-only-no-ledger', new Uc011CoveragePreflightFakePdo(true,true,null),
    'PARTIAL_TABLE_WITHOUT_LEDGER', false);
$case('wrong-ledger-hash', new Uc011CoveragePreflightFakePdo(true,true,str_repeat('f',64)),
    'LEDGER_HASH_MISMATCH', false);
$case('ledger-without-table', new Uc011CoveragePreflightFakePdo(false,true,$expectedHash),
    'LEDGER_WITHOUT_TABLE', false);
$case('missing-table-and-record', new Uc011CoveragePreflightFakePdo(false,true,null),
    'NOT_APPLIED', false, null, true);
$case('casefolded-relation-uuid-blocks-before-claims-DDL', new Uc011CoveragePreflightFakePdo(
        false,true,null,['CAST(fr.UUID_FACTURA AS BINARY) <> CAST(f.UUID_FACTURA AS BINARY)' => 1]
    ), 'NOT_APPLIED', false, 'nonhistorical_target', false);
$case('missing-ledger', new Uc011CoveragePreflightFakePdo(false,false,null),
    'MISSING_MIGRATION_LEDGER', false);
$case('unclaimed-relations', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,["WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES' AND SOURCE_ID > 0" => 1]
    ), 'APPLIED', false, 'unclaimed_legacy_sources');
$case('duplicate-origin-relations', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['HAVING COUNT(*) > 1' => 1]
    ), 'APPLIED', false, 'duplicate_relation_rows');
$case('historical-line-source-mismatch-blocked', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['l.SOURCE_ID IS NULL OR l.SOURCE_ID <= 0' => 1]
    ), 'APPLIED', false, 'historical_line_source_mismatch_present');
$case('orphan-historical-R-without-original-blocked', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,['AND r.TIPUS_SERIE = \'R\'' => 1]
    ), 'APPLIED', false, 'historical_r_without_lineage_present');
$case('historical-R-parent-not-fiscally-valid-blocked', new Uc011CoveragePreflightFakePdo(
        true,true,$expectedHash,["CAST(COALESCE(rr.MODE_RECTIFICACIO, '') AS BINARY) NOT IN" => 1]
    ), 'APPLIED', false, 'historical_r_lineage_inconsistent_present');

$pdo = new Uc011CoveragePreflightFakePdo(true, true, $expectedHash);
$report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($pdo);
$aeatQueries = array_values(array_filter(
    $pdo->queries,
    static fn (string $sql): bool => str_contains($sql,
        "CAST(COALESCE(f.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)")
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
foreach ([false,'0.5','1e0','00','99999999999999999999999999999',-1] as $i=>$invalid) {
    $mustReject('reject-untrusted-count-'.$i, $invalid);
}
// Silent PDO can return 0 or a plausible SHA even while errorCode() signals
// a failed read. Never classify such a response as a clean migration.
foreach ([
    'coverage-zero-with-sqlstate-error' => ['SELECT EXISTS (' => 'HY000'],
    'relation-count-zero-with-sqlstate-error' => ['SELECT COUNT(*) FROM fact_rels WHERE SOURCE_TYPE' => 'HY000'],
    'table-metadata-count-zero-with-sqlstate-error' => ['information_schema.TABLES' => 'HY000'],
    'ledger-hash-value-with-sqlstate-error' => ['SELECT SHA256 FROM sif_schema_migration' => 'HY000'],
    'coverage-count-without-sqlstate' => ['SELECT EXISTS (' => null],
] as $label => $states) {
    try {
        $db = new Uc011CoveragePreflightFakePdo(true, true, $expectedHash, [], $states);
        (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        $failures[] = $label . ':ACCEPTED_FAILED_SQL_READ';
        echo "[FAIL] {$label}\n";
    } catch (RuntimeException $error) {
        if (!str_starts_with($error->getMessage(), 'UC011_COVERAGE_SQL')) {
            $failures[] = $label . ':UNEXPECTED_EXCEPTION';
            echo "[FAIL] {$label}\n";
            continue;
        }
        $passed++;
        echo "[PASS] {$label}\n";
    } catch (Throwable $error) {
        $failures[] = $label . ':UNEXPECTED_EXCEPTION';
        echo "[FAIL] {$label}\n";
    }
}

// SQL's three-valued logic must not turn missing fiscal evidence into a
// zero-blocker result. These assertions inspect actual SQL sent by inspect(),
// not a MySQL execution (the integration runner remains a separate gate).
$nullSafeSqlFragments = [
    'relation-type-null' => "COALESCE(RELATION_TYPE, '') <> 'HISTORIC_LINK'",
    'relation-token-null' => 'fr.RELATION_TYPE IS NULL',
    'R-aeat-null' => "CAST(COALESCE(r.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)",
    'R-series-null' => "CAST(COALESCE(r.TIPUS_SERIE, '') AS BINARY) <> CAST('R' AS BINARY)",
    'R-fiscal-type-null' => "CAST(COALESCE(r.TIPUS_FACTURA, '') AS BINARY) NOT IN",
    'R-mode-null' => "CAST(COALESCE(rr.MODE_RECTIFICACIO, '') AS BINARY) NOT IN",
    'R-reason-null' => "TRIM(COALESCE(rr.MOTIU, '')) = ''",
    'target-status-null' => "CAST(COALESCE(f.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)",
    'target-channel-null' => "CAST(COALESCE(f.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)",
    'claim-source-byte-exact' => 'CAST(claims.SOURCE_TYPE AS BINARY)',
    'claim-idempotency-null' => 'claims.IDEMPOTENCY_KEY IS NULL',
    'claim-idempotency-byte-exact' => 'CAST(claims.IDEMPOTENCY_KEY AS BINARY) <> CAST(f.IDEMPOTENCY_KEY AS BINARY)',
    'claim-invoice-uuid-byte-exact' => 'CAST(claims.UUID_FACTURA AS BINARY) <> CAST(f.UUID_FACTURA AS BINARY)',
    'relation-invoice-uuid-byte-exact' => 'CAST(fr.UUID_FACTURA AS BINARY) <> CAST(f.UUID_FACTURA AS BINARY)',
    'R-rectifier-uuid-byte-exact' => 'CAST(rr.UUID_FACTURA_RECTIFICATIVA AS BINARY) <> CAST(r.UUID_FACTURA AS BINARY)',
    'R-parent-uuid-byte-exact' => 'CAST(rr.UUID_FACTURA_RECTIFICADA AS BINARY) <> CAST(original.UUID_FACTURA AS BINARY)',
    'R-parent-relation-uuid-byte-exact' => 'CAST(fr.UUID_FACTURA AS BINARY) = CAST(original.UUID_FACTURA AS BINARY)',
    'R-status-byte-exact' => "CAST(COALESCE(r.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)",
    'R-channel-byte-exact' => "CAST(COALESCE(r.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)",
    'R-original-status-byte-exact' => "CAST(COALESCE(original.ESTAT_FACTURA,'') AS BINARY) <> CAST('HISTORICAL' AS BINARY)",
    'R-original-channel-byte-exact' => "CAST(COALESCE(original.SOURCE_CHANNEL,'') AS BINARY) <> CAST('MIGRACIO' AS BINARY)",
    'R-original-aeat-byte-exact' => "CAST(COALESCE(original.ESTAT_AEAT,'') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)",
    'R-original-series-byte-exact' => "CAST(COALESCE(original.TIPUS_SERIE,'') AS BINARY) NOT IN",
    'target-aeat-byte-exact' => "CAST(COALESCE(f.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)",
    'relation-claim-uuid-byte-exact' => 'CAST(fr.UUID_FACTURA AS BINARY) = CAST(claims.UUID_FACTURA AS BINARY)',
];
foreach ($nullSafeSqlFragments as $label => $fragment) {
    $seen = array_filter(
        $pdo->queries,
        static fn (string $sql): bool => str_contains($sql, $fragment)
    );
    if ($seen !== []) {
        $passed++;
        echo "[PASS] null-safe-sql-{$label}\n";
    } else {
        $failures[] = 'MISSING_NULL_SAFE_SQL:' . $label;
        echo "[FAIL] null-safe-sql-{$label}\n";
    }
}

echo json_encode([
    'suite'=>'uc011-coverage-inspect-fake-pdo',
    'passed'=>$passed, 'failed'=>count($failures), 'failures'=>$failures,
    'real_mysql'=>'NOT_EXECUTED', 'schema_writes'=>false,
], JSON_THROW_ON_ERROR), "\n";
exit($passed === 25 + count($nullSafeSqlFragments) && $failures === [] ? 0 : 1);
