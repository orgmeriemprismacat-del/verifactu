<?php

declare(strict_types=1);

/**
 * Execute the real writer with a deliberately network-free mysqli fixture.
 * Run with: php -n intranet/tests/uc111-legacy-decision-writer-runtime-test.php
 * This proves PHP control flow, NOT MySQL coercion, locking or atomicity.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (class_exists('mysqli', false)) {
    fwrite(STDERR, "[INFRASTRUCTURE] Run with PHP CLI -n without mysqli. No database test was executed.\n");
    exit(2);
}

// Conditional declaration keeps the native-extension guard above meaningful.
if (!class_exists('mysqli', false)) {
final class mysqli
{
    public int $begins = 0;
    public int $updates = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    public array $statements = [];
    private mixed $before;

    public function __construct(public mixed $current, public array $faults = [])
    {
        $this->before = $current;
    }
    public function begin_transaction(): bool
    {
        ++$this->begins;
        return !isset($this->faults['begin']);
    }
    public function prepare(string $sql): Uc111WriterStatement|false
    {
        $select = str_starts_with($sql, 'SELECT r.VALIDAT');
        if ((!$select && !str_starts_with($sql, 'UPDATE recent_titulat'))
            || !str_contains($sql, $select ? "i.CURS = 'JASOM'" : 'WHERE ID_INSC = ? AND VALIDAT = 0')
            || ($select && !str_contains($sql, 'LIMIT 2 FOR UPDATE'))
        ) {
            throw new LogicException('Unexpected SQL in writer fixture.');
        }
        if (isset($this->faults[$select ? 'prepare_select' : 'prepare_update'])) {
            return false;
        }
        $stmt = new Uc111WriterStatement($this, $select);
        $this->statements[] = $stmt;
        return $stmt;
    }
    public function commit(): bool
    {
        ++$this->commits;
        return !isset($this->faults['commit']);
    }
    public function rollback(): bool
    {
        ++$this->rollbacks;
        $this->current = $this->before;
        return true;
    }
}
}

final class Uc111WriterStatement
{
    public int $num_rows;
    public int $affected_rows;
    public bool $closed = false;
    private mixed $result;
    private array $params = [];

    public function __construct(private mysqli $db, private bool $select)
    {
        $this->num_rows = $db->faults['rows'] ?? 1;
        $this->affected_rows = $db->faults['affected'] ?? 1;
    }
    public function bind_param(string $types, mixed &...$params): bool
    {
        if ($types !== ($this->select ? 'i' : 'ii') || count($params) !== strlen($types)) {
            throw new LogicException('Unexpected prepared parameter contract.');
        }
        $this->params = &$params;
        return !isset($this->db->faults[$this->select ? 'bind_select' : 'bind_update']);
    }
    public function execute(): bool
    {
        if ($this->select) {
            return !isset($this->db->faults['execute_select']);
        }
        ++$this->db->updates;
        if (isset($this->db->faults['execute_update'])) {
            return false;
        }
        if ($this->affected_rows === 1) {
            $this->db->current = $this->params[0];
        }
        return true;
    }
    public function store_result(): bool { return !isset($this->db->faults['store_select']); }
    public function bind_result(mixed &$result): bool {
        $this->result = &$result;
        return !isset($this->db->faults['bind_result_select']);
    }
    public function fetch(): bool
    {
        if (isset($this->db->faults['fetch'])) { return false; }
        $this->result = $this->db->current;
        return true;
    }
    public function close(): bool { $this->closed = true; return true; }
}

require dirname(__DIR__) . '/LegacyNoviceDecisionWriter.php';
$writer = new LegacyNoviceDecisionWriter();
$passed = 0;
$failed = 0;
$check = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};
$closed = static function (mysqli $db) use ($check): void {
    foreach ($db->statements as $statement) {
        $check($statement->closed, 'Statement must be closed.');
    }
};
$test = static function (string $name, callable $case) use (&$passed, &$failed): void {
    try { $case(); ++$passed; echo "[PASS] {$name}\n"; }
    catch (Throwable $e) { ++$failed; echo "[FAIL] {$name}: {$e->getMessage()}\n"; }
};

foreach ([0, 1, 2, '0', '1', '2'] as $current) {
    foreach ([0, 1] as $decision) {
        $test('canonical ' . var_export($current, true) . ' decision=' . $decision,
            static function () use ($writer, $check, $closed, $current, $decision): void {
                $db = new mysqli($current);
                $desired = $decision === 1 ? 1 : 2;
                if ((int) $current !== 0 && (int) $current !== $desired) {
                    try { $writer->apply($db, 17, $decision); }
                    catch (DomainException $e) {
                        $check($e->getCode() === 409 && $db->updates === 0 && $db->commits === 0
                            && $db->rollbacks === 1, 'Opposite decision must conflict without writes.');
                        $closed($db);
                        return;
                    }
                    throw new RuntimeException('Opposite decision was accepted.');
                }
                $result = $writer->apply($db, 17, $decision);
                $check($result === ['status' => (int) $current === 0 ? 'UPDATED' : 'REUSED',
                    'legacy_status' => $desired], 'Unexpected result.');
                $check($db->begins === 1 && $db->commits === 1 && $db->rollbacks === 0
                    && $db->updates === ((int) $current === 0 ? 1 : 0), 'Wrong transaction effects.');
                $closed($db);
            });
    }
}

foreach ([null, false, true, '', 'invalid', '1invalid', '2invalid', '01', '+1', ' 1', '1 ',
    '1.0', '1e0', '0e0', 0.0, 1.5, 2.5, -1, 3, [], [1]] as $current) {
    $test('reject raw ' . var_export($current, true),
        static function () use ($writer, $check, $closed, $current): void {
            $db = new mysqli($current);
            try { $writer->apply($db, 17, 1); }
            catch (DomainException $e) {
                $check($e->getCode() === 409 && $e->getMessage() === 'Invalid legacy novice decision state.',
                    'Must reject invalid raw state, not a later CAS or opposite-decision conflict.');
                $check($db->updates === 0 && $db->commits === 0 && $db->rollbacks === 1,
                    'Invalid raw state must not reach UPDATE or commit.');
                $closed($db);
                return;
            }
            throw new RuntimeException('Corrupt raw state accepted; updates=' . $db->updates . ', commits=' . $db->commits);
        });
}

foreach ([['prepare_select' => true], ['bind_select' => true], ['execute_select' => true],
    ['store_select' => true], ['bind_result_select' => true], ['rows' => 0], ['rows' => 2],
    ['fetch' => true], ['prepare_update' => true], ['bind_update' => true],
    ['execute_update' => true], ['affected' => 0],
    ['affected' => 2], ['commit' => true]] as $faults) {
    $test('rollback ' . json_encode($faults), static function () use ($writer, $check, $closed, $faults): void {
        $db = new mysqli('0', $faults);
        try { $writer->apply($db, 17, 1); }
        catch (RuntimeException|DomainException $e) {
            $check($db->rollbacks === 1 && $db->current === '0', 'Failed transaction must roll back.');
            $check($db->commits === (isset($faults['commit']) ? 1 : 0), 'Premature commit.');
            $closed($db);
            return;
        }
        throw new RuntimeException('Injected failure was not rejected.');
    });
}

foreach ([[0, 1], [-1, 0], [17, 2]] as [$id, $decision]) {
    $test("invalid request {$id}/{$decision}", static function () use ($writer, $check, $id, $decision): void {
        $db = new mysqli(0);
        try { $writer->apply($db, $id, $decision); }
        catch (InvalidArgumentException $e) {
            $check($db->begins === 0 && $db->updates === 0 && $db->commits === 0, 'Invalid input reached database.');
            return;
        }
        throw new RuntimeException('Invalid input accepted.');
    });
}
$test('begin failure', static function () use ($writer, $check): void {
    $db = new mysqli(0, ['begin' => true]);
    try { $writer->apply($db, 17, 1); }
    catch (RuntimeException $e) {
        $check($db->updates === 0 && $db->commits === 0 && $db->statements === [], 'Work after failed begin.');
        return;
    }
    throw new RuntimeException('Failed begin accepted.');
});

echo "UC-111 writer runtime (mysqli fixture): {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
