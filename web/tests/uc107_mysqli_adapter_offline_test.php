<?php
declare(strict_types=1);
// This exercises the adapter with a fake mysqli API only when mysqli is absent.
// It is NOT a MySQL integration test.
if (extension_loaded('mysqli')) {
    echo "UC107 mysqli adapter fake SKIP: native mysqli available; run MySQL integration\n";
    exit(0);
}
class mysqli
{
    public array $seen = [];
    public array $answers = ['scope' => 'web_dev', 'owner' => 0, 'lock' => 1, 'match' => 1, 'unlock' => 1];
    public function prepare(string $sql): mysqli_stmt
    {
        $op = str_contains($sql, 'SELECT DATABASE()') ? 'scope' : (str_contains($sql, 'IS_USED_LOCK') ? 'owner' : (str_contains($sql, 'GET_LOCK') ? 'lock' : (str_contains($sql, 'RELEASE_LOCK') ? 'unlock' : 'match')));
        $this->seen[] = ['sql' => $sql, 'op' => $op];
        return new mysqli_stmt($this, $op);
    }
}
class mysqli_stmt
{
    public int $num_rows = 0;
    private mixed $sink = null;
    public function __construct(private mysqli $db, private string $op) {}
    public function bind_param(string $types, mixed &...$params): bool
    {
        $i = count($this->db->seen) - 1;
        $this->db->seen[$i]['types'] = $types;
        $this->db->seen[$i]['params'] = $params;
        return true;
    }
    public function execute(): bool { return true; }
    public function bind_result(mixed &$value): bool { $this->sink = &$value; return true; }
    public function fetch(): bool
    {
        $this->sink = $this->db->answers[$this->op];
        return true;
    }
    public function store_result(): bool
    {
        $this->num_rows = (int) $this->db->answers[$this->op];
        return true;
    }
    public function close(): void {}
}
require_once __DIR__ . '/../app/inc/Uc107MysqliEnrollmentMutexStore.php';
$n = 0;
$check = static function (bool $ok, string $what) use (&$n): void {
    ++$n;
    if (!$ok) throw new RuntimeException($what);
};
$db = new mysqli();
$adapter = new Uc107MysqliEnrollmentMutexStore($db);
$check($adapter->databaseScope() === 'web_dev', 'selected WEB schema comes from mysqli');
$check($db->seen[0]['sql'] === 'SELECT DATABASE()', 'database scope query does not use client values');
$db->answers['scope'] = 'web_pre';
$check($adapter->databaseScope() === 'web_pre', 'same connection schema switch detected');
$db->answers['scope'] = null;
try { $adapter->databaseScope(); throw new LogicException('expected no selected DB'); }
catch (RuntimeException $expected) { $check($expected->getMessage() === 'UC107_DATABASE_NOT_SELECTED', 'no default schema fails closed'); }
$db->answers['scope'] = 'web_dev';
$lockName = 'uc107:reg:' . str_repeat('a', 54);
$check($adapter->acquire($lockName, 5), 'lock acquired');
$db->answers['owner'] = 1;
$adapter->assertOwned($lockName);
$check(true, 'ownership verified after acquire');
$check($adapter->hasMatchingEnrollment(['dni'=>'X123A','curs'=>'TEA','any'=>2026,'mes'=>'10']), 'matching active row');
$adapter->release($lockName);
$check(array_slice(array_column($db->seen, 'op'), -5) === ['owner','lock','owner','match','unlock'], 'preflight and ownership query order');
$check($db->seen[3]['types'] === 's' && str_contains($db->seen[3]['sql'], 'IS_USED_LOCK'), 'owner preflight uses a prepared query');
$check($db->seen[6]['types'] === 'ssis', 'prepared argument types');
$check(str_contains($db->seen[6]['sql'], 'FOR UPDATE') && str_contains($db->seen[6]['sql'], '`INSC CURS`'), 'current read and backticks');
$check(!str_contains($db->seen[6]['sql'], 'X123A'), 'no PII in query SQL');
$prior = count($db->seen);
try { $adapter->acquire($lockName, 0); throw new LogicException('expected reentrance failure'); }
catch (RuntimeException $expected) { $check($expected->getMessage() === 'UC107_REENTRANT_LOCK_FORBIDDEN', 'same connection reentrance prohibited'); }
$check(count($db->seen) === $prior + 1 && $db->seen[$prior]['op'] === 'owner', 'same connection never repeats GET_LOCK');
$db->answers['owner'] = 0;
try { $adapter->assertOwned($lockName); throw new LogicException('expected lost ownership'); }
catch (RuntimeException $expected) { $check($expected->getMessage() === 'UC107_LOCK_OWNERSHIP_LOST', 'lost ownership recognized'); }
$db->answers['lock'] = 0;
$check(!$adapter->acquire('uc107:reg:' . str_repeat('b',54), 0), 'timeout');
$db->answers['lock'] = null;
try { $adapter->acquire('uc107:reg:' . str_repeat('c',54), 0); throw new LogicException('expected error'); }
catch (RuntimeException $expected) { $check($expected->getMessage() === 'UC107_LOCK_DB_ERROR', 'DB error fail closed'); }
$db->answers['owner'] = null;
try { $adapter->assertOwned($lockName); throw new LogicException('expected owner query error'); }
catch (RuntimeException $expected) { $check($expected->getMessage() === 'UC107_LOCK_OWNER_UNCERTAIN', 'unknown ownership fails closed'); }
$db->answers['owner'] = 0;
$db->answers['match'] = 0;
$check(!$adapter->hasMatchingEnrollment(['dni'=>'X','curs'=>'Y','any'=>2026,'mes'=>'10']), 'absent row');
$db->answers['unlock'] = 0;
try { $adapter->release('uc107:reg:' . str_repeat('d',54)); throw new LogicException('expected error'); }
catch (RuntimeException $expected) { $check($expected->getMessage() === 'UC107_UNLOCK_UNCERTAIN', 'unlock uncertainty'); }
echo "UC107 mysqli adapter offline PASS $n assertions\n";
