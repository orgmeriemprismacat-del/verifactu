<?php

declare(strict_types=1);

/**
 * Isolated PHP -n fixture exercising the actual production helper's mysqli
 * paths without opening MySQL or writing data. Do NOT run with mysqli loaded.
 */
if (extension_loaded('mysqli')) {
    echo "UC111 fake mysqli fixture: SKIP (run with php -n); no tests executed.\n";
    exit(2);
}

final class Uc111FakeStatement
{
    public int $num_rows;
    public int $affected_rows;
    public bool $closed = false;
    public array $boundInput = [];
    private array $boundOutput = [];
    private int $cursor = 0;
    public function __construct(private array $plan)
    {
        $this->num_rows = count($plan['rows'] ?? []);
        $this->affected_rows = $plan['affected'] ?? 0;
    }
    public function bind_param(string $types, &...$values): bool
    {
        $this->boundInput = ['types' => $types, 'values' => $values];
        return $this->plan['bind_ok'] ?? true;
    }
    public function execute(): bool { return $this->plan['execute_ok'] ?? true; }
    public function store_result(): bool { return $this->plan['store_ok'] ?? true; }
    public function bind_result(&...$targets): bool
    {
        foreach ($targets as &$target) $this->boundOutput[] = &$target;
        return $this->plan['bind_result_ok'] ?? true;
    }
    public function fetch(): bool
    {
        if (!isset($this->plan['rows'][$this->cursor])) return false;
        $row = $this->plan['rows'][$this->cursor++];
        foreach ($row as $index => $value) $this->boundOutput[$index] = $value;
        return true;
    }
    public function close(): void { $this->closed = true; }
}

if (!class_exists('mysqli', false)) {
class mysqli
{
    public array $statements = [];
    public array $sqls = [];
    public function __construct(private array $plans) {}
    public function prepare(string $sql): Uc111FakeStatement|false
    {
        $plan = array_shift($this->plans);
        if (!is_array($plan)) throw new LogicException('Unexpected SQL in UC111 fixture');
        $this->sqls[] = $sql;
        if ($plan['prepare_ok'] ?? true) {
            $stmt = new Uc111FakeStatement($plan);
            $this->statements[] = $stmt;
            return $stmt;
        }
        return false;
    }
}
}

require dirname(__DIR__) . '/app/inc/Uc111JasomEnrollmentLink.php';
$passed = 0;
function uc111Check(bool $ok): void
{
    global $passed;
    if (!$ok) throw new RuntimeException('UC111 fake mysqli expectation failed');
    ++$passed;
}
function uc111ExpectFailure(callable $callback, string $code): void
{
    global $passed;
    try { $callback(); }
    catch (RuntimeException $e) {
        if ($e->getMessage() !== $code) throw $e;
        ++$passed;
        return;
    }
    throw new RuntimeException('UC111 fake mysqli accepted failure');
}

$valid = [['inscripcions','InnoDB'], ['recent_titulat','InnoDB']];
foreach ([$valid, array_reverse($valid)] as $rows) {
    $db = new mysqli([['rows' => $rows]]);
    Uc111JasomEnrollmentLink::assertTransactionalTables($db);
    uc111Check(count($db->sqls) === 1 && str_contains($db->sqls[0], 'information_schema.TABLES'));
    uc111Check($db->statements[0]->closed);
}
foreach ([[], [['inscripcions','InnoDB']], [['inscripcions','MyISAM'],['recent_titulat','InnoDB']]] as $rows) {
    $db = new mysqli([['rows' => $rows]]);
    uc111ExpectFailure(static fn () => Uc111JasomEnrollmentLink::assertTransactionalTables($db), 'UC111_JASOM_INNODB_REQUIRED');
    uc111Check($db->statements[0]->closed);
}
foreach ([['execute_ok'=>false], ['store_ok'=>false], ['bind_result_ok'=>false], ['prepare_ok'=>false]] as $fault) {
    $db = new mysqli([$fault + ['rows'=>$valid]]);
    uc111ExpectFailure(static fn () => Uc111JasomEnrollmentLink::assertTransactionalTables($db), 'UC111_JASOM_INNODB_REQUIRED');
    if ($db->statements !== []) uc111Check($db->statements[0]->closed);
}
foreach ([1, 0, 2] as $affected) {
    $db = new mysqli([['affected'=>$affected]]);
    if ($affected === 1) Uc111JasomEnrollmentLink::insertPending($db, 72);
    else uc111ExpectFailure(static fn () => Uc111JasomEnrollmentLink::insertPending($db, 72), 'UC111_JASOM_LINK_WRITE_FAILED');
    uc111Check($db->statements[0]->closed);
    uc111Check($db->statements[0]->boundInput['types'] === 'i');
    uc111Check($db->statements[0]->boundInput['values'] === [72]);
    uc111Check(str_contains($db->sqls[0], '(ID_INSC, VALIDAT) VALUES (?, 0)'));
}
foreach ([['execute_ok'=>false], ['bind_ok'=>false], ['prepare_ok'=>false]] as $fault) {
    $db = new mysqli([$fault + ['affected'=>1]]);
    uc111ExpectFailure(static fn () => Uc111JasomEnrollmentLink::insertPending($db, 72), 'UC111_JASOM_LINK_WRITE_FAILED');
    if ($db->statements !== []) uc111Check($db->statements[0]->closed);
}
uc111ExpectFailure(static fn () => Uc111JasomEnrollmentLink::insertPending(new mysqli([]), 0), 'UC111_JASOM_ENROLLMENT_ID_INVALID');
foreach ([[['0']], [[1]], [['2']]] as $rows) {
    $db = new mysqli([['rows'=>$rows]]);
    Uc111JasomEnrollmentLink::assertReplayLink($db, 44);
    uc111Check($db->statements[0]->closed);
    uc111Check($db->statements[0]->boundInput['types'] === 'i');
    uc111Check($db->statements[0]->boundInput['values'] === [44]);
    uc111Check(str_contains($db->sqls[0], 'LIMIT 2'));
}
foreach ([[], [[0],[0]], [[null]], [[false]], [['00']], [['3']], [[1.0]]] as $rows) {
    $db = new mysqli([['rows'=>$rows]]);
    uc111ExpectFailure(static fn () => Uc111JasomEnrollmentLink::assertReplayLink($db, 44), 'UC111_JASOM_REPLAY_REVIEW_REQUIRED');
    uc111Check($db->statements[0]->closed);
}
foreach ([['prepare_ok'=>false], ['execute_ok'=>false], ['store_ok'=>false], ['bind_result_ok'=>false]] as $fault) {
    $db = new mysqli([$fault + ['rows'=>[[0]]]]);
    uc111ExpectFailure(static fn () => Uc111JasomEnrollmentLink::assertReplayLink($db, 44), 'UC111_JASOM_REPLAY_REVIEW_REQUIRED');
    if ($db->statements !== []) uc111Check($db->statements[0]->closed);
}
uc111ExpectFailure(static fn () => Uc111JasomEnrollmentLink::assertReplayLink(new mysqli([]), 0), 'UC111_JASOM_REPLAY_REVIEW_REQUIRED');
echo "UC111 fake mysqli (PHP -n): {$passed} PASS / 0 FAIL; synthetic statements, no database.\n";
