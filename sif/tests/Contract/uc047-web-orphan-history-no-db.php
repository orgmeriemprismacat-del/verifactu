<?php

declare(strict_types=1);

// UC-047 regression: legacy fallback is valid only before ANY structured
// history exists. Native-shaped mysqli_stmt doubles; no DB, secrets or flags.
require dirname(__DIR__, 3) . '/web/app/inc/SifLegacySummaryReader.php';

final class Uc047OrphanHistoryStatement
{
    public readonly int $num_rows;
    /** @var array<int, mixed> */
    private array $bound = [];

    public function __construct(
        private array $rows,
        private Uc047OrphanHistoryConnection $connection,
        private string $role,
        private string $failure = ''
    ) {
        $this->num_rows = count($rows);
    }

    private function succeed(string $method): bool
    {
        if ($this->failure === $method . 'Throw') {
            throw new RuntimeException('PRIVATE SQL HOST / USER MUST NOT LEAK');
        }
        return $this->failure !== $method . 'False';
    }

    public function bind_param(string $types, mixed &...$values): bool
    {
        $this->connection->bindings[] = ['role' => $this->role, 'types' => $types, 'params' => $values];
        return $this->succeed('bind');
    }
    public function execute(): bool { return $this->succeed('execute'); }
    public function store_result(): bool { return $this->succeed('store'); }
    public function bind_result(mixed &...$values): bool
    {
        foreach ($values as &$value) $this->bound[] =& $value;
        return true;
    }
    public function fetch(): bool
    {
        if ($this->rows === []) return false;
        foreach (array_values($this->rows[0]) as $index => $value) {
            if (array_key_exists($index, $this->bound)) $this->bound[$index] = $value;
        }
        return true;
    }
}

final class Uc047OrphanHistoryConnection
{
    public array $queries = [];
    public array $bindings = [];
    public function __construct(
        private bool $hasHistory,
        private bool $failHistory = false,
        private string $failure = '',
        private ?array $stateRow = null
    ) {}

    public function prepare(string $sql): Uc047OrphanHistoryStatement|false
    {
        $this->queries[] = $sql;
        if (str_contains($sql, 'sif_legacy_summary_state')) {
            return new Uc047OrphanHistoryStatement(
                $this->stateRow === null ? [] : [$this->stateRow], $this, 'state'
            );
        }
        if (str_contains($sql, 'sif_legacy_summary_history')) {
            if ($this->failure === 'prepareThrow') {
                throw new RuntimeException('PRIVATE SQL HOST / USER MUST NOT LEAK');
            }
            if ($this->failHistory || $this->failure === 'prepareFalse') return false;
            return new Uc047OrphanHistoryStatement($this->hasHistory ? [[1]] : [], $this, 'history', $this->failure);
        }
        throw new RuntimeException('Unexpected SQL from WEB reader');
    }
}

$passed = 0;
$failed = 0;
function uc047HistoryCheck(bool $ok, string $name): void
{
    global $passed, $failed;
    if ($ok) { $passed++; echo "[PASS] {$name}\n"; }
    else { $failed++; fwrite(STDERR, "[FAIL] {$name}\n"); }
}
function uc047HistoryExpectCode(Uc047OrphanHistoryConnection $connection, int $code, string $label, string $type = 'REGAL'): void
{
    try {
        SifLegacySummaryReader::read($connection, $type, 77);
        uc047HistoryCheck(false, $label . ' (reader incorrectly fell back to legacy)');
    } catch (RuntimeException $exception) {
        uc047HistoryCheck($exception->getCode() === $code
            && $exception->getMessage() !== 'PRIVATE SQL HOST / USER MUST NOT LEAK',
            $label . ' (HTTP ' . $code . ' without secret diagnostic)');
    }
}

$untracked = new Uc047OrphanHistoryConnection(false);
uc047HistoryCheck(SifLegacySummaryReader::read($untracked, 'REGAL', 77) === null,
    'No state + no immutable history keeps the legitimate historical fallback');
uc047HistoryCheck(count($untracked->queries) === 2,
    'Untracked gift requires explicit state and history reads before legacy fallback');
$orphan = new Uc047OrphanHistoryConnection(true);
uc047HistoryExpectCode($orphan, 409,
    'No current state + immutable REFUNDED history must fail closed');
uc047HistoryCheck(count($orphan->queries) === 2
    && str_contains($orphan->queries[1], 'sif_legacy_summary_history')
    && str_contains($orphan->queries[1], 'SOURCE_TYPE = ? AND SOURCE_ID = ?')
    && str_contains($orphan->queries[1], 'LIMIT 1'),
    'History inspection is bounded, parameterized and restricted to the same source');
uc047HistoryCheck(count($orphan->bindings) === 2
    && $orphan->bindings[1] === ['role' => 'history', 'types' => 'si', 'params' => ['REGAL', 77]],
    'History query binds source type and ID without interpolation');
uc047HistoryExpectCode(new Uc047OrphanHistoryConnection(true), 409,
    'Orphan INSCRIPCIO history also refuses historical fallback', 'INSCRIPCIO');
uc047HistoryExpectCode(new Uc047OrphanHistoryConnection(false, true), 503,
    'Unavailable history inspection cannot return to stale FACT_REL payment state');
foreach (['prepareFalse', 'prepareThrow', 'bindFalse', 'bindThrow',
    'executeFalse', 'executeThrow', 'storeFalse', 'storeThrow'] as $failure) {
    uc047HistoryExpectCode(new Uc047OrphanHistoryConnection(false, false, $failure), 503,
        'History mysqli ' . $failure . ' fails closed');
}

$number = 'A-2026/101';
$state = 'PAID';
$hash = hash('sha256', json_encode([$number, $state], JSON_THROW_ON_ERROR));
$existing = new Uc047OrphanHistoryConnection(false, true, '',
    ['11111111-1111-4111-8111-111111111111', '2', $number, $state, $hash]);
$summary = SifLegacySummaryReader::read($existing, 'REGAL', 77);
uc047HistoryCheck(is_array($summary) && $summary['estat_cobrament'] === $state
    && $summary['revision'] === 2, 'Valid current state is readable with existing hash');
uc047HistoryCheck(count($existing->queries) === 1,
    'Current state does not require a second historical query');
uc047HistoryExpectCode(new Uc047OrphanHistoryConnection(false), 422,
    'Unknown source type must be rejected before SQL', 'INVALID');

echo "UC-047 orphan history reader: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
