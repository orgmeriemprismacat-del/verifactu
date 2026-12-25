<?php
declare(strict_types=1);

// Real UC-001 historic listing code in a temporary fake SELECT-only context.
// No DB driver, network, production credentials, fiscal issue or PDF is used.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if (!defined('MYSQLI_ASSOC')) define('MYSQLI_ASSOC', 1);
$source = dirname(__DIR__) . '/app/Uc001LegacyInvoiceLookup.php';
$tmp = sys_get_temp_dir() . '/uc001-historic-list-' . bin2hex(random_bytes(8));
if (!mkdir($tmp, 0700)) throw new RuntimeException('Cannot prepare isolated test');
$fake = <<<'PHP'
<?php
class FakeLegacySelect {
    public static bool $empty = false;
    public static string $id = '42';
    public function connectarBD(): void {}
    public function desconectarBD(): void {}
    public function prepare(string $sql): FakeLegacyStatement {
        if (preg_match('/^\s*SELECT\b/i', $sql) !== 1) throw new RuntimeException('Write not allowed');
        if (str_contains($sql, 'FROM factures') && !($this instanceof ConnexioGestio)) throw new RuntimeException('Wrong owner: GESTIO');
        if (str_contains($sql, 'FROM inscripcions') && !($this instanceof ConnexioWeb)) throw new RuntimeException('Wrong owner: WEB');
        return new FakeLegacyStatement($sql);
    }
}
class ConnexioWeb extends FakeLegacySelect {}
class ConnexioGestio extends FakeLegacySelect {}
class FakeLegacyStatement {
    public function __construct(private string $sql) {}
    public function bind_param(string $format, mixed ...$params): void {}
    public function execute(): bool { return true; }
    public function get_result(): FakeLegacyResult { return new FakeLegacyResult($this->sql); }
}
class FakeLegacyResult {
    public function __construct(private string $sql) {}
    public function fetch_all(int $mode): array {
        if (str_contains($this->sql, 'SELECT DISTINCT FACTURA_RELACIONADA AS relation_id FROM inscripcions')) {
            return [['relation_id' => 12]];
        }
        if (str_contains($this->sql, 'SELECT DISTINCT factura_relacionada AS relation_id FROM factures')) {
            return [['relation_id' => 12]];
        }
        if (str_contains($this->sql, 'SELECT f.ID, f.factura_relacionada')) {
            if (FakeLegacySelect::$empty) return [];
            return [[
                'ID'=>FakeLegacySelect::$id,
                'factura_relacionada'=>12, 'any'=>2024,
                'num'=>'A/000123', 'rao'=>'Empresa Error <script>alert(1)</script>',
                'cif'=>'Q12345678', 'curs'=>'Curs Error de Mostreig'
            ]];
        }
        throw new RuntimeException('Unexpected SQL query (test is fail-closed)');
    }
}
PHP;
try {
    if (!copy($source, $tmp . '/Uc001LegacyInvoiceLookup.php')) {
        throw new RuntimeException('Could not copy exact source');
    }
    if (file_put_contents($tmp . '/ConnexioWeb.php', $fake) === false
        || file_put_contents($tmp . '/ConnexioGestio.php', "<?php require_once __DIR__ . '/ConnexioWeb.php';\n") === false) {
        throw new RuntimeException('Could not set up fake connections');
    }
    require $tmp . '/Uc001LegacyInvoiceLookup.php';
    require_once $tmp . '/ConnexioWeb.php';
    $passed = 0;
    $failed = [];
    $check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
        if ($ok) { ++$passed; echo "PASS $name\n"; }
        else { $failed[] = $name; fwrite(STDERR, "FAIL $name\n"); }
    };
    $check('byte-exact class copy',
        hash_file('sha256', $source) === hash_file('sha256', $tmp . '/Uc001LegacyInvoiceLookup.php'));
    $html = Uc001LegacyInvoiceLookup::renderInvoices([
        'dni'=>'Q12345678', 'cercaPer'=>'Cerca històrica'
    ]);
    $check('historic invoice button with true invoice ID',
        str_contains($html, 'class="btn btn-default btn-sm cns-informacio" id="info-42"'));
    $check('historic summary button with true invoice ID',
        str_contains($html, 'class="btn btn-default btn-sm prev-factura" id="preview-42"'));
    $check('normal word Error remains visible',
        str_contains($html, 'Curs Error de Mostreig'));
    $check('HTML XSS escaped',
        str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;')
        && !str_contains($html, '<script>alert(1)</script>'));
    $check('no mutating or re-render PDF link',
        !str_contains($html, 'anularFactura') && !str_contains($html, 'descarregaFactura.php'));
    FakeLegacySelect::$empty = true;
    $empty = Uc001LegacyInvoiceLookup::renderInvoices([
        'dni'=>'Q12345678','cercaPer'=>'Cerca històrica'
    ]);
    $check('zero rows has no fake invoice controls',
        str_contains($empty, "No s'han trobat resultats") && !str_contains($empty, 'info-42'));
    FakeLegacySelect::$empty = false;
    FakeLegacySelect::$id = '0';
    $rejected = false;
    try { Uc001LegacyInvoiceLookup::renderInvoices(['dni'=>'Q12345678']); }
    catch (RuntimeException $e) { $rejected = $e->getCode() === 503; }
    $check('invalid fiscal history ID cannot become a button', $rejected);
    echo 'UC001 historic list actions: ' . $passed . ' PASS, ' . count($failed) . " FAIL\n";
    $exit = $failed === [] ? 0 : 1;
} finally {
    @unlink($tmp . '/Uc001LegacyInvoiceLookup.php');
    @unlink($tmp . '/ConnexioWeb.php');
    @unlink($tmp . '/ConnexioGestio.php');
    @rmdir($tmp);
}
exit($exit);
