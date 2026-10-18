<?php
declare(strict_types=1);

// Real presenter with a fake read-only DB adapter, isolated in a temporary
// directory. No MySQL credentials, network, invoices, PDF or hosting writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$source = dirname(__DIR__) . '/Uc001LegacyInvoiceDetail.php';
$root = sys_get_temp_dir() . '/uc001-history-unit-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Temp fixture not available');
try {
    if (!copy($source, $root . '/Uc001LegacyInvoiceDetail.php')) throw new RuntimeException('Cannot copy source');
    file_put_contents($root . '/ConnexioGestio.php', <<<'FAKE'
<?php
class ConnexioGestio {
    public static ?array $row = null;
    public static string $sql = '';
    public static bool $connected = false;
    public function connectarBD(): void { self::$connected = true; }
    public function desconectarBD(): void { self::$connected = false; }
    public function prepare(string $sql): FakeInvoiceStmt {
        self::$sql = $sql;
        if (!str_starts_with(trim($sql), 'SELECT ')) throw new RuntimeException('Non-read SQL');
        return new FakeInvoiceStmt();
    }
}
class FakeInvoiceStmt {
    public int $num_rows = 0;
    private array $out = [];
    public function bind_param(string $types, &$id): void {}
    public function execute(): bool { return true; }
    public function store_result(): bool {
        $this->num_rows = ConnexioGestio::$row === null ? 0 : 1;
        return true;
    }
    public function bind_result(&...$variables): void { $this->out = &$variables; }
    public function fetch(): bool {
        if (ConnexioGestio::$row === null) return false;
        foreach (array_values(ConnexioGestio::$row) as $k => $v) $this->out[$k] = $v;
        return true;
    }
}
FAKE
);
    require $root . '/Uc001LegacyInvoiceDetail.php';
    require $root . '/ConnexioGestio.php';
    $passed = 0; $failed = [];
    $check = static function (string $label, bool $ok) use (&$passed, &$failed): void {
        if ($ok) { ++$passed; echo "PASS $label\n"; }
        else { $failed[] = $label; fwrite(STDERR, "FAIL $label\n"); }
    };
    $check('byte-exact tested production class',
        hash_file('sha256', $source) === hash_file('sha256', $root . '/Uc001LegacyInvoiceDetail.php'));
    ConnexioGestio::$row = [
        42, 12, 2024, 'A/000123',
        '<img src=x onerror=alert(1)>', 'Q123', 'Curs & Prova'
    ];
    $detail = Uc001LegacyInvoiceDetail::render(42, 'detail');
    $check('detail heading', str_contains($detail, 'Detall de factura històrica'));
    $check('XSS escaped', str_contains($detail, '&lt;img src=x onerror=alert(1)&gt;'));
    $check('no raw image markup', !str_contains($detail, '<img src=x onerror='));
    $check('course HTML escaped', str_contains($detail, 'Curs &amp; Prova'));
    $check('prepared historical read', str_contains(ConnexioGestio::$sql, 'FROM factures WHERE ID = ?'));
    $check('reader connection closed', !ConnexioGestio::$connected);
    $summary = Uc001LegacyInvoiceDetail::render(42, 'summary');
    $check('summary heading', str_contains($summary, 'Resum de factura històrica'));
    ConnexioGestio::$row = null;
    $missing = false;
    try { Uc001LegacyInvoiceDetail::render(42, 'detail'); }
    catch (RuntimeException $e) { $missing = $e->getCode() === 404; }
    $check('missing historical invoice is 404', $missing);
    foreach ([[-1, 'detail'], [0, 'detail'], [42, 'unexpected']] as [$id, $mode]) {
        $rejected = false;
        try { Uc001LegacyInvoiceDetail::render($id, $mode); }
        catch (InvalidArgumentException $e) { $rejected = $e->getCode() === 422; }
        $check('bad input rejected ' . $id . '/' . $mode, $rejected);
    }
    echo sprintf("UC001 historic presenter fake DB: %d PASS, %d FAIL\n", $passed, count($failed));
    $exitCode = $failed === [] ? 0 : 1;
} finally {
    @unlink($root . '/Uc001LegacyInvoiceDetail.php');
    @unlink($root . '/ConnexioGestio.php');
    @rmdir($root);
}
exit($exitCode);
