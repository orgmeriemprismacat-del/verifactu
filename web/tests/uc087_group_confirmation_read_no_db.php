<?php
declare(strict_types=1);
// Prepared for PHP -n only; native PHP execution is expressly deferred.
// All rows below are synthetic. No DB extension, connection or crypto operation.
class mysqli
{
    public array $journal = [];
    public array $responsible = [[77, 'marina@example.org']];
    public array $catalog = [['Nom sintètic del curs']];
    public array $edition = [['2026-01-02', '2026-02-03']];
    public array $members = [];
    public array $faults = [];
    public array $queries = [];
    public array $statements = [];
    public function prepare(string $sql): mysqli_stmt|false
    {
        $stage = str_contains($sql, 'group_enrollment_attempts') ? 'journal'
            : (str_contains($sql, 'respGrups') ? 'responsible'
            : (str_contains($sql, 'FROM informacio') ? 'catalog'
            : (str_contains($sql, 'FROM curs') ? 'edition' : 'members')));
        $this->queries[] = $sql;
        if (($this->faults[$stage]['prepare'] ?? true) === false) return false;
        $stmt = new mysqli_stmt($this, $stage);
        $this->statements[] = $stmt;
        return $stmt;
    }
}
class mysqli_stmt
{
    public int $num_rows = 0;
    public int $errno = 0;
    public bool $closed = false;
    private array $args = [];
    private array $outputs = [];
    private array $rows = [];
    private int $cursor = 0;
    public function __construct(private mysqli $db, private string $stage) {}
    private function fault(string $name, mixed $default = true): mixed
    {
        return $this->db->faults[$this->stage][$name] ?? $default;
    }
    public function bind_param(string $types, mixed &...$args): bool
    {
        $this->args = $args;
        return $this->fault('bind_param');
    }
    public function execute(): bool
    {
        $this->rows = $this->stage === 'journal'
            ? array_values(array_filter($this->db->journal, fn(array $row): bool => $row[3] === $this->args[0]))
            : ($this->stage === 'responsible' ? $this->db->responsible
            : ($this->stage === 'catalog' ? $this->db->catalog
            : ($this->stage === 'edition' ? $this->db->edition : $this->db->members)));
        $this->num_rows = $this->fault('num_rows', count($this->rows));
        return $this->fault('execute');
    }
    public function store_result(): bool { return $this->fault('store_result'); }
    public function bind_result(mixed &...$outputs): bool
    {
        $this->outputs = &$outputs;
        return $this->fault('bind_result');
    }
    public function fetch(): ?bool
    {
        if ($this->fault('false_at', -1) === $this->cursor) return false;
        if (!array_key_exists($this->cursor, $this->rows)) {
            $this->errno = $this->fault('eof_errno', 0);
            return null;
        }
        $row = $this->rows[$this->cursor++];
        foreach ($row as $index => $value) $this->outputs[$index] = $value;
        return true;
    }
    public function close(): void { $this->closed = true; }
}
require_once __DIR__ . '/../app/inc/GroupEnrollmentConfirmation.php';
$token = base64_encode(str_repeat('A', 64));
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
};
$fresh = static function () use ($token): mysqli {
    $db = new mysqli();
    $db->journal = [[str_repeat('a', 32), str_repeat('b', 64), '77', $token]];
    $db->members = [[1, 'G', '0', 'SYNTHETIC', 2026, '10'], [2, 'G', '1', 'SYNTHETIC', 2026, '10']];
    return $db;
};
$read = static function (mysqli $db, string $bearer) use ($check): array {
    try { return GroupEnrollmentConfirmation::read($db, $bearer); }
    finally {
        foreach ($db->statements as $stmt) $check($stmt->closed, 'every prepared statement closes');
        foreach ($db->queries as $sql) $check(str_starts_with($sql, 'SELECT '), 'read only SQL');
    }
};
$deny = static function (mysqli $db, string $bearer, string $label) use ($read, $check): void {
    try { $read($db, $bearer); }
    catch (RuntimeException $error) {
        $check($error->getMessage() === 'GROUP_CONFIRMATION_UNAVAILABLE', $label);
        return;
    }
    throw new RuntimeException('Unexpected receipt: ' . $label);
};
$result = $read($fresh(), $token);
$check($result === [
    'course' => 'Nom sintètic del curs', 'course_code' => 'SYNTHETIC',
    'year' => '2026', 'edition' => '10', 'participants' => 2,
    'dates' => 'Del 02/01/2026 al 03/02/2026',
    'contact_masked' => 'mar***@example.org',
], 'valid academic receipt with real catalog title and edition');
$check(array_keys($result) === ['course', 'course_code', 'year', 'edition', 'participants', 'dates', 'contact_masked'],
    'only academic details, masked contact and no fiscal amount');
// A V2 gc2 bearer may be read only if its exact bytes were committed.
$v2 = 'gc2.' . str_repeat('c', 64);
$db = $fresh(); $db->journal[0][3] = $v2;
$check($read($db, $v2) === $result, 'v2 exact journal bearer reads academic receipt');
$db = $fresh(); $db->journal[0][3] = $v2;
$deny($db, 'gc2.' . str_repeat('d', 64), 'different valid gc2 hash cannot select journal');
$db = $fresh(); $db->journal[0][3] = $v2;
$deny($db, $token, 'v1 token cannot select v2 journal');

foreach (['', 'gp2.invalid', 'v2.invalid', ' ' . $token, $token . "\n", str_repeat('A', 516)] as $invalid) {
    $deny($fresh(), $invalid, 'invalid envelope rejected');
}
$raw = base64_decode($token, true);
$raw[0] = 'B'; // Same ciphertext/HMAC, altered legacy IV: no journal proof.
$deny($fresh(), base64_encode($raw), 'altered IV rejected without decryption');
$db = $fresh(); $db->journal = []; $deny($db, $token, 'missing journal');
$db = $fresh(); $db->journal[] = $db->journal[0]; $deny($db, $token, 'ambiguous journal');
$db = $fresh(); $db->responsible = []; $deny($db, $token, 'missing GRUP record');
$db = $fresh(); $db->responsible[] = [77, 'marina@example.org']; $deny($db, $token, 'duplicate GRUP record');
$db = $fresh(); $db->responsible = [[78, 'marina@example.org']]; $deny($db, $token, 'GRUP record linkage mismatch');
foreach ([0 => 'bad-request', 1 => 'bad-payload', 2 => '0'] as $index => $invalid) {
    $db = $fresh(); $db->journal[0][$index] = $invalid; $deny($db, $token, 'invalid journal metadata');
}
$db = $fresh(); $db->members[] = [3, 'P', 'B', 'SYNTHETIC', 2026, '10'];
$deny($db, $token, 'inactive PACK sibling rejects whole group');
$db = $fresh(); $db->members[] = $db->members[0]; $deny($db, $token, 'duplicate member');
$db = $fresh(); $db->members = []; $deny($db, $token, 'empty family');
$db = $fresh(); $db->members[0][5] = '11'; $deny($db, $token, 'mixed editions');
$db = $fresh(); $db->members[0][2] = 'B'; $db->members[1][2] = 'B'; $deny($db, $token, 'no active enrollments');
$db = $fresh(); $db->members[0][2] = 'B';
$check($read($db, $token)['participants'] === 1, 'inactive G sibling checked but not counted');
foreach (['journal', 'responsible', 'members'] as $stage) {
    foreach (['prepare', 'bind_param', 'execute', 'store_result', 'bind_result'] as $operation) {
        $db = $fresh(); $db->faults[$stage][$operation] = false;
        $deny($db, $token, $stage . ' ' . $operation . ' failure');
    }
    foreach ([0, 1, 3] as $count) {
        if (($stage !== 'members' && $count === 1) || ($stage === 'members' && $count === 2)) continue;
        $db = $fresh(); $db->faults[$stage]['num_rows'] = $count;
        $deny($db, $token, 'reported cardinality mismatch');
    }
    foreach (($stage !== 'members' ? [0, 1] : [0, 1, 2]) as $position) {
        $db = $fresh(); $db->faults[$stage]['false_at'] = $position;
        $deny($db, $token, 'false fetch before/after expected EOF');
    }
    $db = $fresh(); $db->faults[$stage]['eof_errno'] = 1265;
    $deny($db, $token, 'null EOF with reported error');
}
echo json_encode(['checks' => $checks, 'passed' => true, 'execution' => 'synthetic mysqli model; no actual DB or crypto']) . "\n";
