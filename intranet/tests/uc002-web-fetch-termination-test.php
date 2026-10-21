<?php
declare(strict_types=1);
/** UC-002: mysqli_stmt::fetch() false is an error; null is normal EOF. No real DB. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/Uc002PaymentWebLookup.php';

final class Uc002FetchStmt
{
    public int $num_rows;
    private array $bindings = [];
    private int $cursor = 0;
    public function __construct(private array $rows, private ?int $failAt = null)
    {
        $this->num_rows = count($rows);
    }
    public function bind_param(string $types, &...$args): bool { return true; }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function bind_result(&...$bindings): bool { $this->bindings = &$bindings; return true; }
    public function fetch(): ?bool
    {
        if ($this->cursor === $this->failAt) return false;
        if ($this->cursor >= count($this->rows)) return null;
        foreach ($this->rows[$this->cursor++] as $i => $value) $this->bindings[$i] = $value;
        return true;
    }
}
final class Uc002FetchDb
{
    public bool $closed = false;
    public function __construct(public Uc002FetchStmt $statement) {}
    public function connectarBD(): void {}
    public function prepare(string $sql): Uc002FetchStmt
    {
        if (!str_starts_with(trim($sql), 'SELECT ')) throw new RuntimeException('Not a read');
        return $this->statement;
    }
    public function desconectarBD(): void { $this->closed = true; }
}
$passed = $failed = 0;
function uc002FetchTest(string $label, callable $run): void
{
    global $passed, $failed;
    try { $run(); ++$passed; echo "PASS $label\n"; }
    catch (Throwable $error) { ++$failed; echo "FAIL $label: {$error->getMessage()}\n"; }
}
function uc002FetchExpect502(callable $run): void
{
    try { $run(); }
    catch (RuntimeException $error) {
        if ($error->getCode() === 502) return;
        throw $error;
    }
    throw new RuntimeException('Expected 502 on failed mysqli fetch, got success');
}
foreach ([
    ['normal two rows / null EOF', [['5'], ['6']], null, [5, 6]],
    ['normal empty / null EOF', [], null, []],
] as [$label, $rows, $failAt, $expected]) {
    uc002FetchTest($label, static function () use ($rows, $failAt, $expected): void {
        $db = new Uc002FetchDb(new Uc002FetchStmt($rows, $failAt));
        $result = (new Uc002PaymentWebLookup(fn () => $db))->enrollments('X');
        if ($result !== $expected || !$db->closed) throw new RuntimeException('Incorrect result or leaked DB');
    });
}
foreach ([
    ['error before reading first row', [['5']], 0],
    ['error after first of two rows', [['5'], ['6']], 1],
    ['error after all rows before EOF', [['5'], ['6']], 2],
    ['error immediately on empty result', [], 0],
] as [$label, $rows, $failAt]) {
    uc002FetchTest($label, static function () use ($rows, $failAt): void {
        $db = new Uc002FetchDb(new Uc002FetchStmt($rows, $failAt));
        uc002FetchExpect502(fn () => (new Uc002PaymentWebLookup(fn () => $db))->enrollments('X'));
        if (!$db->closed) throw new RuntimeException('Database connection not closed');
    });
}
uc002FetchTest('gift false fetch is 502', static function (): void {
    $db = new Uc002FetchDb(new Uc002FetchStmt([['3', '0']], 0));
    uc002FetchExpect502(fn () => (new Uc002PaymentWebLookup(fn () => $db))->gift('G'));
    if (!$db->closed) throw new RuntimeException('Database connection not closed');
});
uc002FetchTest('gift successful fetch', static function (): void {
    $db = new Uc002FetchDb(new Uc002FetchStmt([['3', '0']]));
    $result = (new Uc002PaymentWebLookup(fn () => $db))->gift('G');
    if ($result !== ['id' => 3, 'factura_relacionada' => null] || !$db->closed) {
        throw new RuntimeException('Gift valid read not preserved');
    }
});
echo "UC002 WEB fetch termination: $passed PASS / $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
