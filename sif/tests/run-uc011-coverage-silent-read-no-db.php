<?php

declare(strict_types=1);

// Real preflight, precise PDO doubles: no database connection or SQL execution.
// These tests qualify silent-read handling, not MySQL semantics or fiscal data.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

final class Uc011CoverageSilentStatement extends \PDOStatement
{
    public int $executeCalls = 0;
    public int $columnFetches = 0;
    public int $rowFetches = 0;
    public int $allFetches = 0;
    private mixed $value = null;
    private bool $executed;
    public readonly bool $queryAlreadyExecuted;

    public function __construct(
        public readonly string $scope,
        private \Closure $resolve,
        private array $fault = [],
        bool $queryAlreadyExecuted = false
    ) {
        $this->queryAlreadyExecuted = $queryAlreadyExecuted;
        $this->executed = $queryAlreadyExecuted;
        if ($queryAlreadyExecuted) {
            $this->value = ($this->resolve)([]);
        }
    }

    public function execute(?array $params = null): bool
    {
        $this->executeCalls++;
        if ($this->queryAlreadyExecuted) {
            throw new \LogicException('PDO::query statements must not execute twice');
        }
        if (($this->fault['kind'] ?? '') === 'execute_false') {
            return false;
        }
        $this->value = ($this->resolve)($params ?? []);
        $this->executed = true;
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if ($column !== 0) {
            throw new \LogicException('Unexpected scalar-read protocol');
        }
        $this->columnFetches++;
        if (!$this->executed && ($this->fault['kind'] ?? '') === 'execute_false') {
            // PDO silent mode can return false after an unconfirmed execute.
            // The old implementation must fail for treating this as zero/EOF,
            // not because the double invented a protocol exception.
            return false;
        }
        if (!$this->executed) {
            throw new \LogicException('Scalar read before execute');
        }
        if ($this->scope === 'ledger' && is_array($this->value)) {
            // Also support the old public inspect() implementation for a
            // meaningful RED run. A failure must expose its silent SQL read,
            // not an obsolete method imposed by this double.
            return array_key_exists('SHA256', $this->value) ? $this->value['SHA256'] : false;
        }
        return $this->value;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if (!$this->executed || $this->scope !== 'ledger' || $mode !== \PDO::FETCH_ASSOC) {
            throw new \LogicException('Unexpected ledger-row protocol');
        }
        $this->rowFetches++;
        return $this->value;
    }

    public function errorCode(): ?string
    {
        $fetched = $this->columnFetches + $this->rowFetches + $this->allFetches > 0;
        if ($fetched && ($this->fault['error_throw_after_fetch'] ?? false)) {
            throw new \RuntimeException('Synthetic SQLSTATE read failed');
        }
        if ($fetched && array_key_exists('error_after_fetch', $this->fault)) {
            return $this->fault['error_after_fetch'];
        }
        return '00000';
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (!$this->executed || $this->scope !== 'ledger' || $mode !== \PDO::FETCH_ASSOC) {
            throw new \LogicException('Unexpected ledger-rows protocol');
        }
        $this->allFetches++;
        if (array_key_exists('rows', $this->fault)) {
            return $this->fault['rows'];
        }
        return $this->value === false ? [] : [$this->value];
    }
}

final class Uc011CoverageSilentPdo extends \PDO
{
    public array $reads = [];
    public array $statements = [];
    public array $mutations = [];
    private bool $faultUsed = false;

    public function __construct(private array $config = [], private array $fault = []) {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->readOnly($query, 'prepare');
        $scope = match (true) {
            str_contains($query, 'information_schema.TABLES') => 'table',
            str_contains($query, 'SELECT SHA256 FROM sif_schema_migration') => 'ledger',
            preg_match('/^\s*SELECT\s+(?:COUNT\(\*\)|EXISTS\s*\()/i', $query) === 1 => 'count',
            default => throw new \LogicException('Unexpected prepared read'),
        };
        $fault = $this->faultFor($scope);
        if (in_array($fault['kind'] ?? '', ['prepare_false', 'statement_false'], true)) {
            return false;
        }
        $resolve = function (array $params) use ($scope, $fault): mixed {
            if (array_key_exists('value', $fault)) {
                return $fault['value'];
            }
            if ($scope === 'ledger') {
                return $this->config['ledger_row'] ?? false;
            }
            if ($scope === 'count') {
                return 0;
            }
            return match ($params[0] ?? null) {
                'historical_invoice_legacy_coverage' => (int) ($this->config['coverage_exists'] ?? false),
                'sif_schema_migration' => (int) ($this->config['ledger_exists'] ?? true),
                default => throw new \LogicException('Unexpected metadata table parameter'),
            };
        };
        $statement = new Uc011CoverageSilentStatement($scope, $resolve, $fault);
        $this->statements[] = $statement;
        return $statement;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $this->readOnly($query, 'query');
        if (preg_match('/^\s*SELECT\s+(?:COUNT\(\*\)|EXISTS\s*\()/i', $query) !== 1) {
            throw new \LogicException('Unexpected aggregate-query protocol');
        }
        $fault = $this->faultFor('count');
        if (in_array($fault['kind'] ?? '', ['query_false', 'statement_false'], true)) {
            return false;
        }
        $resolve = static fn (array $unused): mixed => array_key_exists('value', $fault) ? $fault['value'] : 0;
        $statement = new Uc011CoverageSilentStatement('count', $resolve, $fault, true);
        $this->statements[] = $statement;
        return $statement;
    }

    private function faultFor(string $scope): array
    {
        if ($this->faultUsed || ($this->fault['target'] ?? null) !== $scope) {
            return [];
        }
        $this->faultUsed = true;
        return $this->fault;
    }

    private function readOnly(string $sql, string $method): void
    {
        $this->reads[] = ['method' => $method, 'sql' => $sql];
        if (preg_match('/^\s*SELECT\b/i', $sql) !== 1 || str_contains($sql, ';')
            || preg_match('/\b(?:INTO\s+(?:OUTFILE|DUMPFILE)|GET_LOCK|RELEASE_LOCK)\b/i', $sql) === 1) {
            throw new \LogicException('Non-read-only SQL attempted');
        }
        preg_match_all('/\b(?:FROM|JOIN)\s+([A-Za-z_][A-Za-z0-9_.]*)/i', $sql, $matches);
        foreach ($matches[1] as $table) {
            if (!in_array(strtolower($table), [
                'information_schema.tables', 'sif_schema_migration', 'fact_rels',
                'factura', 'factura_linia', 'factura_rectificacio', 'historical_invoice_legacy_coverage',
            ], true)) {
                throw new \LogicException('Read escaped the closed table inventory');
            }
        }
    }

    public function exec(string $statement): int|false
    {
        $this->mutations[] = $statement;
        throw new \LogicException('Preflight attempted SQL execution');
    }

    public function errorCode(): ?string
    {
        return '00000';
    }

    public function beginTransaction(): bool
    {
        $this->mutations[] = 'BEGIN';
        throw new \LogicException('Preflight attempted a transaction');
    }

    public function commit(): bool
    {
        $this->mutations[] = 'COMMIT';
        throw new \LogicException('Preflight attempted a commit');
    }

    public function rollBack(): bool
    {
        $this->mutations[] = 'ROLLBACK';
        throw new \LogicException('Preflight attempted a rollback');
    }
}

$migration = dirname(__DIR__) . '/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
$hash = hash_file('sha256', $migration);
if (!is_string($hash)) {
    fwrite(STDERR, "[FAIL] Canonical UC-011 SQL is unavailable\n");
    exit(1);
}

$cases = [];
$reject = static function (string $name, string $target, array $fault = [], array $config = []) use (&$cases): void {
    $cases[$name] = ['reject' => true, 'config' => $config, 'fault' => ['target' => $target] + $fault];
};
$accept = static function (string $name, array $config = [], array $fault = [],
    string $state = 'NOT_APPLIED', int $blocking = 0) use (&$cases): void {
    $cases[$name] = ['reject' => false, 'config' => $config, 'fault' => $fault,
        'state' => $state, 'blocking' => $blocking];
};

$reject('COUNT statement false never means zero', 'count', ['kind' => 'statement_false']);
foreach (['table', 'ledger'] as $scope) {
    $reject($scope . ' prepare false blocks', $scope, ['kind' => 'prepare_false']);
    $reject($scope . ' execute false blocks', $scope, ['kind' => 'execute_false']);
}
foreach ([
    'false' => false, 'null' => null, 'negative integer' => -1,
    'zero float' => 0.0, 'positive float' => 1.5, 'boolean true' => true,
    'exponent' => '1e3', 'nondigit' => 'x', 'empty string' => '',
    'leading whitespace' => ' 0', 'trailing whitespace' => '0 ',
    'explicit plus' => '+0', 'negative string' => '-1',
    'fractional string' => '1.0', 'noncanonical leading zero' => '00',
    'overflow' => (string) PHP_INT_MAX . '0',
] as $name => $value) {
    $reject('COUNT ' . $name . ' is rejected', 'count', ['value' => $value]);
}
foreach (['HY000', null, '02000'] as $state) {
    $reject('COUNT zero with SQLSTATE ' . ($state ?? 'NULL') . ' blocks', 'count',
        ['value' => 0, 'error_after_fetch' => $state]);
}
$reject('COUNT zero with errorCode throwing blocks', 'count',
    ['value' => 0, 'error_throw_after_fetch' => true]);
$reject('table COUNT false is not absence', 'table', ['value' => false]);
$reject('table COUNT NULL is not absence', 'table', ['value' => null]);
$reject('table COUNT above one is not absence', 'table', ['value' => 2]);
$reject('table COUNT zero with SQLSTATE error blocks', 'table',
    ['value' => 0, 'error_after_fetch' => 'HY000']);

$accept('integer COUNT zero is clean', [], ['target' => 'count', 'value' => 0]);
$accept('string COUNT zero is clean', [], ['target' => 'count', 'value' => '0']);
$accept('positive COUNT blocks readiness without a read failure', [],
    ['target' => 'count', 'value' => 2], 'NOT_APPLIED', 2);
$accept('maximum integer COUNT is preserved', [],
    ['target' => 'count', 'value' => PHP_INT_MAX], 'NOT_APPLIED', PHP_INT_MAX);
$accept('maximum decimal-string COUNT is preserved', [],
    ['target' => 'count', 'value' => (string) PHP_INT_MAX], 'NOT_APPLIED', PHP_INT_MAX);
foreach (['00000', '02000'] as $state) {
    $accept('ledger EOF with SQLSTATE ' . $state . ' means not applied', [],
        ['target' => 'ledger', 'value' => false, 'error_after_fetch' => $state]);
}
$reject('ledger EOF with HY000 is not a missing row', 'ledger',
    ['value' => false, 'error_after_fetch' => 'HY000']);
$reject('ledger EOF with NULL SQLSTATE blocks', 'ledger',
    ['value' => false, 'error_after_fetch' => null]);
$reject('ledger EOF with errorCode throwing blocks', 'ledger',
    ['value' => false, 'error_throw_after_fetch' => true]);
foreach ([
    'NULL row' => null, 'empty row' => [], 'missing SHA' => ['OTHER' => $hash],
    'NULL SHA' => ['SHA256' => null], 'integer SHA' => ['SHA256' => 0],
    'short SHA' => ['SHA256' => str_repeat('a', 63)],
    'oversized SHA' => ['SHA256' => str_repeat('a', 65)],
    'nonhex SHA' => ['SHA256' => str_repeat('z', 64)],
] as $name => $row) {
    $reject('ledger ' . $name . ' is not a missing row', 'ledger', ['value' => $row]);
}
foreach (['HY000', null, '02000'] as $state) {
    $reject('ledger valid SHA with SQLSTATE ' . ($state ?? 'NULL') . ' blocks', 'ledger',
        ['value' => ['SHA256' => $hash], 'error_after_fetch' => $state], ['coverage_exists' => true]);
}
$reject('ledger valid SHA with errorCode throwing blocks', 'ledger',
    ['value' => ['SHA256' => $hash], 'error_throw_after_fetch' => true], ['coverage_exists' => true]);
$reject('multiple ledger rows are not one canonical application', 'ledger',
    ['value' => ['SHA256' => $hash], 'rows' => [['SHA256' => $hash], ['SHA256' => $hash]]]);
$accept('canonical ledger SHA reports applied without replay',
    ['coverage_exists' => true, 'ledger_row' => ['SHA256' => $hash]], [], 'APPLIED');
$accept('different valid ledger SHA reports mismatch',
    ['coverage_exists' => true, 'ledger_row' => ['SHA256' => str_repeat($hash === str_repeat('0', 64) ? '1' : '0', 64)]],
    [], 'LEDGER_HASH_MISMATCH');
$accept('matching ledger SHA without claim table reports incomplete schema',
    ['ledger_row' => ['SHA256' => $hash]], [], 'LEDGER_WITHOUT_TABLE');
$accept('claim table without ledger row reports partial DDL',
    ['coverage_exists' => true], [], 'PARTIAL_TABLE_WITHOUT_LEDGER');

$passed = 0;
$ledgerAssocReads = 0;
$ledgerScalarReads = 0;
$ledgerAllReads = 0;
// The default also exercises the old scalar-ledger implementation for RED.
// GREEN can additionally require the new qualified row-read protocol.
$requireAssocLedger = in_array('--require-assoc-ledger', $argv, true);
$requirePreparedReads = in_array('--require-prepared-reads', $argv, true);
foreach ($cases as $name => $case) {
    $pdo = new Uc011CoverageSilentPdo($case['config'], $case['fault']);
    try {
        $rejected = false;
        $report = null;
        try {
            $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($pdo);
        } catch (\RuntimeException $exception) {
            $rejected = true;
        }
        $valid = $rejected === $case['reject'] && $pdo->mutations === [];
        if (!$case['reject']) {
            $valid = $valid && is_array($report)
                && $report['ok'] === true && $report['read_only'] === true
                && $report['production_authorized'] === false
                && $report['schema_state'] === $case['state']
                && $report['blocking_count'] === $case['blocking']
                && $report['ready_for_schema_migration'] === ($case['state'] === 'NOT_APPLIED' && $case['blocking'] === 0)
                && $report['already_applied'] === ($case['state'] === 'APPLIED');
            $valid = $valid && count($pdo->reads) === (($case['config']['coverage_exists'] ?? false) ? 19 : 17);
        }
        foreach ($pdo->statements as $statement) {
            if ($statement->scope === 'ledger') {
                $ledgerAssocReads += $statement->rowFetches;
                $ledgerScalarReads += $statement->columnFetches;
                $ledgerAllReads += $statement->allFetches;
            }
            if ($statement->queryAlreadyExecuted && $statement->executeCalls !== 0) {
                $valid = false;
            }
            if (!$case['reject'] && !$statement->queryAlreadyExecuted && $statement->executeCalls !== 1) {
                $valid = false;
            }
            if (!$case['reject'] && ($statement->scope === 'ledger'
                ? ($statement->rowFetches + $statement->columnFetches + $statement->allFetches !== 1
                    || ($requireAssocLedger && $statement->rowFetches + $statement->allFetches !== 1)
                    || ($requirePreparedReads && $statement->allFetches !== 1))
                : $statement->columnFetches !== 1)) {
                $valid = false;
            }
        }
        if ($requirePreparedReads && count(array_filter($pdo->reads,
            static fn (array $read): bool => $read['method'] !== 'prepare')) !== 0) {
            $valid = false;
        }
        echo $valid ? '[PASS] ' : '[FAIL] ', $name, PHP_EOL;
        $passed += (int) $valid;
    } catch (\Throwable $exception) {
        echo '[FAIL] ', $name, ': ', $exception->getMessage(), PHP_EOL;
    }
}
echo 'UC-011 silent-read boundary: ', $passed, '/', count($cases), ' passed; no DB/DDL/DML/ledger writes', PHP_EOL;
echo 'Ledger fetch protocol: all rows=', $ledgerAllReads,
    ', associative=', $ledgerAssocReads, ', legacy scalar=', $ledgerScalarReads, PHP_EOL;
exit($passed === count($cases) ? 0 : 1);
