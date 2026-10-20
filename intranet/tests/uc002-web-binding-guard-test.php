<?php
declare(strict_types=1);

/** No SQL connection: a mysqli_stmt test double exercises failed parameter/result bindings. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/Uc002PaymentWebLookup.php';

final class Uc002BindGuardStmt
{
    public int $num_rows;
    public int $executeCalls = 0;
    public int $fetchCalls = 0;
    private array $targets = [];
    private int $index = 0;

    public function __construct(
        private array $rows,
        private bool $parameterBindingOk = true,
        private bool $resultBindingOk = true
    ) { $this->num_rows = count($rows); }

    public function bind_param(string $types, &...$args): bool { return $this->parameterBindingOk; }
    public function execute(): bool { ++$this->executeCalls; return true; }
    public function store_result(): bool { return true; }
    public function bind_result(&...$vars): bool {
        $this->targets = &$vars;
        return $this->resultBindingOk;
    }
    public function fetch(): ?bool {
        ++$this->fetchCalls;
        if ($this->index >= count($this->rows)) return null;
        foreach ($this->rows[$this->index++] as $i => $value) $this->targets[$i] = $value;
        return true;
    }
}

final class Uc002BindGuardConnection
{
    public bool $closed = false;
    public function __construct(public Uc002BindGuardStmt $stmt) {}
    public function connectarBD(): void {}
    public function prepare(string $sql): Uc002BindGuardStmt { return $this->stmt; }
    public function desconectarBD(): void { $this->closed = true; }
}

$passed = 0; $failed = 0;
function uc002BindCase(string $name, callable $check): void {
    global $passed, $failed;
    try { $check(); ++$passed; echo "PASS $name\n"; }
    catch (Throwable $e) { ++$failed; echo "FAIL $name: {$e->getMessage()}\n"; }
}
function uc002BindExpectError(callable $run, int $code): void {
    try { $run(); }
    catch (RuntimeException $e) {
        if ($e->getCode() === $code) return;
        throw $e;
    }
    throw new RuntimeException("Expected runtime error $code");
}
foreach (['enrollments', 'gift'] as $method) {
    $resultRows = $method === 'enrollments' ? [['5']] : [['3', '0']];
    uc002BindCase("$method: valid binding", static function () use ($method, $resultRows): void {
        $stmt = new Uc002BindGuardStmt($resultRows);
        $db = new Uc002BindGuardConnection($stmt);
        $result = (new Uc002PaymentWebLookup(fn () => $db))->$method('X');
        $expected = $method === 'enrollments' ? [5] : ['id' => 3, 'factura_relacionada' => null];
        if ($result !== $expected || !$db->closed || $stmt->executeCalls !== 1) throw new RuntimeException('Invalid success/cleanup');
    });
    uc002BindCase("$method: legitimate empty read", static function () use ($method): void {
        $stmt = new Uc002BindGuardStmt([]);
        $db = new Uc002BindGuardConnection($stmt);
        $result = (new Uc002PaymentWebLookup(fn () => $db))->$method('X');
        $expected = $method === 'enrollments' ? [] : ['id' => null, 'factura_relacionada' => null];
        if ($result !== $expected || !$db->closed) throw new RuntimeException('Invalid empty/cleanup');
    });
    uc002BindCase("$method: failed bind_param must abort before execute", static function () use ($method, $resultRows): void {
        $stmt = new Uc002BindGuardStmt($resultRows, false, true);
        $db = new Uc002BindGuardConnection($stmt);
        uc002BindExpectError(fn () => (new Uc002PaymentWebLookup(fn () => $db))->$method('X'), 502);
        if ($stmt->executeCalls !== 0 || !$db->closed) throw new RuntimeException('Executed after failed binding or connection leak');
    });
    uc002BindCase("$method: failed bind_result must abort before fetch", static function () use ($method, $resultRows): void {
        $stmt = new Uc002BindGuardStmt($resultRows, true, false);
        $db = new Uc002BindGuardConnection($stmt);
        uc002BindExpectError(fn () => (new Uc002PaymentWebLookup(fn () => $db))->$method('X'), 502);
        if ($stmt->fetchCalls !== 0 || !$db->closed) throw new RuntimeException('Fetched after failed binding or connection leak');
    });
}
echo "UC002 WEB binding guard: $passed PASS / $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
