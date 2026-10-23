<?php
declare(strict_types=1);

/** UC-002 WEB buffered SELECT errors: pure fake connection, no real SQL/HTTP/CHARGE. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/Uc002PaymentWebLookup.php';

final class Uc002BufferStmt {
    public int $num_rows;
    private array $output = [];
    private int $cursor = 0;
    public function __construct(private array $rows, private bool $storeOk = true, private bool $executeOk = true) {
        $this->num_rows = count($rows);
    }
    public function bind_param(string $types, &...$args): bool { return true; }
    public function execute(): bool { return $this->executeOk; }
    public function store_result(): bool {
        if (!$this->storeOk) $this->num_rows = 0;
        return $this->storeOk;
    }
    public function bind_result(&...$vars): bool { $this->output = &$vars; return true; }
    public function fetch(): ?bool {
        if ($this->cursor >= count($this->rows)) return null;
        foreach ($this->rows[$this->cursor++] as $i => $v) $this->output[$i] = $v;
        return true;
    }
}
final class Uc002BufferConnection {
    public bool $closed = false;
    public function __construct(public Uc002BufferStmt $stmt) {}
    public function connectarBD(): void {}
    public function prepare(string $sql): Uc002BufferStmt { return $this->stmt; }
    public function desconectarBD(): void { $this->closed = true; }
}
$pass = 0; $fail = 0;
function uc002BufferCheck(string $label, callable $fn): void {
    global $pass, $fail;
    try { $fn(); ++$pass; echo "PASS $label\n"; }
    catch (Throwable $e) { ++$fail; echo "FAIL $label: " . $e->getMessage() . "\n"; }
}
function uc002BufferError(callable $fn, int $expected): void {
    try { $fn(); }
    catch (RuntimeException $e) {
        if ($e->getCode() === $expected) return;
        throw $e;
    }
    throw new RuntimeException('Expected ' . $expected . ' error');
}
uc002BufferCheck('valid enrollments', static function (): void {
    $db = new Uc002BufferConnection(new Uc002BufferStmt([['5'], ['6']]));
    $out = (new Uc002PaymentWebLookup(fn () => $db))->enrollments('X');
    if ($out !== [5, 6] || !$db->closed) throw new RuntimeException('bad result');
});
uc002BufferCheck('legitimate empty enrollments', static function (): void {
    $db = new Uc002BufferConnection(new Uc002BufferStmt([]));
    $out = (new Uc002PaymentWebLookup(fn () => $db))->enrollments('X');
    if ($out !== [] || !$db->closed) throw new RuntimeException('bad result');
});
uc002BufferCheck('valid gift', static function (): void {
    $db = new Uc002BufferConnection(new Uc002BufferStmt([['3', '0']]));
    $out = (new Uc002PaymentWebLookup(fn () => $db))->gift('X');
    if ($out !== ['id' => 3, 'factura_relacionada' => null] || !$db->closed) throw new RuntimeException('bad result');
});
uc002BufferCheck('legitimate missing gift', static function (): void {
    $db = new Uc002BufferConnection(new Uc002BufferStmt([]));
    $out = (new Uc002PaymentWebLookup(fn () => $db))->gift('X');
    if ($out !== ['id' => null, 'factura_relacionada' => null] || !$db->closed) throw new RuntimeException('bad result');
});
foreach (['enrollments', 'gift'] as $type) {
    uc002BufferCheck("$type failed store_result gives 502", static function () use ($type): void {
        $db = new Uc002BufferConnection(new Uc002BufferStmt([], false));
        uc002BufferError(fn () => (new Uc002PaymentWebLookup(fn () => $db))->$type('X'), 502);
        if (!$db->closed) throw new RuntimeException('connection leak');
    });
    uc002BufferCheck("$type failed execute gives 502", static function () use ($type): void {
        $db = new Uc002BufferConnection(new Uc002BufferStmt([], true, false));
        uc002BufferError(fn () => (new Uc002PaymentWebLookup(fn () => $db))->$type('X'), 502);
        if (!$db->closed) throw new RuntimeException('connection leak');
    });
}
uc002BufferCheck('duplicate gift refuses 409', static function (): void {
    $db = new Uc002BufferConnection(new Uc002BufferStmt([[3, 0], [4, 0]]));
    uc002BufferError(fn () => (new Uc002PaymentWebLookup(fn () => $db))->gift('X'), 409);
    if (!$db->closed) throw new RuntimeException('connection leak');
});
uc002BufferCheck('overlong enrollment list refuses 422', static function (): void {
    $db = new Uc002BufferConnection(new Uc002BufferStmt(array_fill(0, 201, ['4'])));
    try { (new Uc002PaymentWebLookup(fn () => $db))->enrollments('X'); }
    catch (InvalidArgumentException $e) { if ($e->getCode() === 422 && $db->closed) return; }
    throw new RuntimeException('Expected 422 and closed connection');
});
echo "UC002 WEB buffer: $pass PASS / $fail FAIL\n";
exit($fail === 0 ? 0 : 1);

