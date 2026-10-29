<?php
declare(strict_types=1);

/** Pure mysqli-style ACL policy read, no login, HTTP, DB or payment side effects. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/Uc002PaymentAccess.php';

final class Uc002AclReadStmt {
    public int $num_rows;
    public int $executeCalls = 0;
    public int $storeCalls = 0;
    public int $bindResultCalls = 0;
    public int $fetchCalls = 0;
    private array $vars = [];
    public function __construct(
        int $rows = 1,
        private bool $parameterOk = true,
        private bool $executeOk = true,
        private bool $storeOk = true,
        private bool $resultOk = true,
        private bool $fetchOk = true
    ) { $this->num_rows = $rows; }
    public function bind_param(string $types, &...$values): bool {
        if ($types !== 's' || $values !== [Uc002PaymentAccess::ROUTE]) {
            throw new RuntimeException('Wrong ACL query binding');
        }
        return $this->parameterOk;
    }
    public function execute(): bool { ++$this->executeCalls; return $this->executeOk; }
    public function store_result(): bool { ++$this->storeCalls; return $this->storeOk; }
    public function bind_result(&...$values): bool {
        ++$this->bindResultCalls;
        $this->vars = &$values;
        return $this->resultOk;
    }
    public function fetch(): ?bool {
        ++$this->fetchCalls;
        if (!$this->fetchOk) return false;
        $this->vars[0] = 'READ';
        $this->vars[1] = 'EDIT';
        return true;
    }
}
final class Uc002AclReadConnection {
    public string $sql = '';
    public function __construct(public Uc002AclReadStmt $stmt) {}
    public function prepare(string $sql): Uc002AclReadStmt {
        $this->sql = $sql;
        return $this->stmt;
    }
}
function uc002AclRead(Uc002AclReadConnection $db): array {
    $method = new ReflectionMethod(Uc002PaymentAccess::class, 'readRoutePolicy');
    return $method->invoke(null, $db);
}
function uc002AclExpectError(callable $fn, int $code): void {
    try { $fn(); }
    catch (RuntimeException $e) {
        if ($e->getCode() === $code) return;
        throw $e;
    }
    throw new RuntimeException("Expected denial $code");
}
$passed = 0;
$failed = 0;
function uc002AclCheck(string $name, callable $test): void {
    global $passed, $failed;
    try { $test(); ++$passed; echo "PASS $name\n"; }
    catch (Throwable $error) { ++$failed; echo "FAIL $name: {$error->getMessage()}\n"; }
}
uc002AclCheck('one complete ACL policy returns both current roles', static function (): void {
    $db = new Uc002AclReadConnection(new Uc002AclReadStmt());
    if (uc002AclRead($db) !== ['READ', 'EDIT']
        || !str_contains($db->sql, 'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2')
        || $db->stmt->executeCalls !== 1 || $db->stmt->fetchCalls !== 1
    ) throw new RuntimeException('Unverified policy read');
});
foreach ([0, 2] as $rows) {
    uc002AclCheck("ACL absent/ambiguous rows $rows = 403", static function () use ($rows): void {
        $db = new Uc002AclReadConnection(new Uc002AclReadStmt($rows));
        uc002AclExpectError(fn () => uc002AclRead($db), 403);
        if ($db->stmt->bindResultCalls !== 0) throw new RuntimeException('Bound an untrusted row');
    });
}
uc002AclCheck('failed parameter binding prevents execute', static function (): void {
    $stmt = new Uc002AclReadStmt(1, false);
    uc002AclExpectError(fn () => uc002AclRead(new Uc002AclReadConnection($stmt)), 503);
    if ($stmt->executeCalls !== 0) throw new RuntimeException('Query executed after failed input binding');
});
uc002AclCheck('failed execute prevents storing results', static function (): void {
    $stmt = new Uc002AclReadStmt(1, true, false);
    uc002AclExpectError(fn () => uc002AclRead(new Uc002AclReadConnection($stmt)), 503);
    if ($stmt->storeCalls !== 0) throw new RuntimeException('Buffered failed execution');
});
uc002AclCheck('failed store_result is a 503, not a missing role', static function (): void {
    $stmt = new Uc002AclReadStmt(1, true, true, false);
    uc002AclExpectError(fn () => uc002AclRead(new Uc002AclReadConnection($stmt)), 503);
    if ($stmt->bindResultCalls !== 0) throw new RuntimeException('Bound failed buffered results');
});
uc002AclCheck('failed result binding prevents fetch', static function (): void {
    $stmt = new Uc002AclReadStmt(1, true, true, true, false);
    uc002AclExpectError(fn () => uc002AclRead(new Uc002AclReadConnection($stmt)), 503);
    if ($stmt->fetchCalls !== 0) throw new RuntimeException('Fetched failed result binding');
});
uc002AclCheck('failed fetch cannot produce role grants', static function (): void {
    $stmt = new Uc002AclReadStmt(1, true, true, true, true, false);
    uc002AclExpectError(fn () => uc002AclRead(new Uc002AclReadConnection($stmt)), 503);
});
uc002AclCheck('a reader cannot register payments without edit role', static function (): void {
    $user = new class { public function tePermisVisualitzacio(string $csv): bool { return $csv === 'READ'; } };
    Uc002PaymentAccess::assertPermissions($user, 'READ', 'EDIT', false);
    uc002AclExpectError(fn () => Uc002PaymentAccess::assertPermissions($user, 'READ', 'EDIT', true), 403);
});
echo "UC002 ACL SQL read guard: $passed PASS / $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
