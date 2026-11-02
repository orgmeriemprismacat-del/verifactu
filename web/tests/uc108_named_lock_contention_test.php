<?php
require_once dirname(__DIR__) . '/app/Uc108StrictReadSession.php';
final class Uc108LockOutcomeFakeStatement
{
    private array $refs = [];
    public bool $closed = false;
    public array $binding = [];
    public function __construct(private readonly Uc108LockOutcomeFakeDb $db) {}
    public function bind_param(string $types, &...$arguments): bool
    {
        $this->binding = [$types, array_values($arguments)];
        return $this->db->mode !== 'bind_false';
    }
    public function execute(): bool
    {
        if ($this->db->mode === 'sql_throw') throw new RuntimeException('synthetic SQL failure');
        return $this->db->mode !== 'execute_false';
    }
    public function bind_result(&...$values): bool
    {
        foreach ($values as &$value) $this->refs[] = &$value;
        unset($value);
        return true;
    }
    public function fetch(): ?bool
    {
        if ($this->db->mode === 'fetch_false') return false;
        foreach ($this->refs as &$ref) $ref = $this->db->value;
        unset($ref);
        return true;
    }
    public function close(): void { $this->closed = true; }
}
final class Uc108LockOutcomeFakeDb
{
    public ?Uc108LockOutcomeFakeStatement $stmt = null;
    public function __construct(public mixed $value, public string $mode = '') {}
    public function prepare(string $sql): object|false
    {
        if ($sql !== 'SELECT GET_LOCK(?, ?)') throw new LogicException('Unexpected SQL');
        if ($this->mode === 'prepare_false') return false;
        return $this->stmt = new Uc108LockOutcomeFakeStatement($this);
    }
    public function begin_transaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
}
$checks = [];
$check = static function(string $name, bool $ok) use (&$checks): void { $checks[] = [$name, $ok]; };
$key = 'UC108:' . str_repeat('a', 58);
$acquire = static function(mixed $value, string $mode='') use ($key): array {
    $native = new Uc108LockOutcomeFakeDb($value, $mode);
    try { (new Uc108StrictReadSession($native))->reserveNamedLock($key, 0); $error = null; }
    catch (Throwable $e) { $error = $e; }
    return [$native, $error];
};
[$native, $error] = $acquire(1);
$check('GET_LOCK=1 is a successful acquisition', $error === null);
$check('successful lock statement closed', $native->stmt?->closed === true);
$check('acquisition binds key and timeout zero', $native->stmt?->binding === ['si', [$key, 0]]);
foreach ([0, '0'] as $value) {
    [$native, $error] = $acquire($value);
    $check('GET_LOCK=0 classified as contention', $error instanceof Uc108NamedLockAcquisitionException && $error->reason === 'CONTENDED');
    $check('contended statement closed', $native->stmt?->closed === true);
}
[$native, $error] = $acquire(null);
$check('GET_LOCK=NULL classified as unknown, not contention', $error instanceof Uc108NamedLockAcquisitionException && $error->reason === 'UNKNOWN');
$check('NULL-result statement closed', $native->stmt?->closed === true);
foreach (['prepare_false', 'bind_false', 'execute_false', 'fetch_false', 'sql_throw'] as $failure) {
    [$native, $error] = $acquire(0, $failure);
    $check($failure.' is not interpreted as contention', $error instanceof RuntimeException && !($error instanceof Uc108NamedLockAcquisitionException));
    $check($failure.' closes created statement', $failure === 'prepare_false' ? $native->stmt === null : $native->stmt?->closed === true);
}
[$native, $error] = $acquire(99);
$check('invalid scalar rejected instead of contention', $error instanceof RuntimeException && !($error instanceof Uc108NamedLockAcquisitionException));
$check('invalid scalar statement closed', $native->stmt?->closed === true);
$probeCatch = static function(mixed $value, string $mode='') use ($acquire): bool {
    [, $error] = $acquire($value, $mode);
    if ($error === null) return false;
    if ($error instanceof Uc108NamedLockAcquisitionException && $error->reason === 'CONTENDED') return true;
    throw $error;
};
$check('probe recognizes only a real contended lock', $probeCatch(0) === true);
foreach ([null, 2] as $value) {
    $raised = false;
    try { $probeCatch($value); } catch (RuntimeException $e) { $raised = true; }
    $check('probe fails on unknown lock result', $raised);
}
$raised = false;
try { $probeCatch(0, 'sql_throw'); } catch (RuntimeException $e) { $raised = true; }
$check('probe fails on SQL errors, not a false PASS', $raised);
$bad = array_values(array_filter($checks, static fn($test) => !$test[1]));
foreach ($checks as [$name, $pass]) echo ($pass ? 'PASS ' : 'FAIL ').$name."\n";
echo 'UC-108 named-lock contention: '.(count($checks)-count($bad)).'/'.count($checks)." checks\n";
exit($bad ? 1 : 0);
