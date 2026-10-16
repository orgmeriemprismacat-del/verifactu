<?php
declare(strict_types=1);
/**
 * Real legacy endpoint with a synthetic mysqli-like backend. No network/DB.
 * The fixture deliberately only provides mysqli_stmt::$num_rows (not num_rows()).
 */
$endpoint = realpath(__DIR__ . '/../ajax/inscripcioDuplicada.php');
if ($endpoint === false) {
    throw new RuntimeException('UC107_TEST_ENDPOINT_MISSING');
}
$tmp = sys_get_temp_dir() . '/uc107_precheck_' . bin2hex(random_bytes(6));
mkdir($tmp . '/ajax', 0700, true);
mkdir($tmp . '/inc', 0700, true);
$fixtureDb = <<<'PHP_DB'
<?php
final class TestUc107Statement {
    public int $num_rows = 0;
    public function bind_param(string $types, mixed &...$params): bool {
        if ($types !== 'ssds' || count($params) !== 4) {
            throw new RuntimeException('INVALID_BOUND_PARAMS');
        }
        return true;
    }
    public function execute(): bool {
        return getenv('UC107_FAKE_FAILURE') !== '1';
    }
    public function store_result(): bool {
        $this->num_rows = (int) getenv('UC107_FAKE_ROWS');
        return true;
    }
    public function close(): void {}
}
final class ConnexioBBDDSTMT {
    public function connectarBD(): void { $GLOBALS['connected'] = true; }
    public function prepare(string $sql): TestUc107Statement {
        if (!str_contains($sql, 'SELECT 1') || !str_contains($sql, 'LIMIT 1')
            || str_contains($sql, 'SELECT ID')) {
            throw new RuntimeException('LEAKS_ENROLLMENT_ID_OR_BAD_QUERY');
        }
        $GLOBALS['prepared_sql'] = $sql;
        return new TestUc107Statement();
    }
    public function closeStmt(): void {}
    public function desconectarBD(): void {}
}
PHP_DB;
$fixtureText = <<<'PHP_TEXT'
<?php
class Text {
    private string $data;
    public function __construct(mixed $value) { $this->data = (string) $value; }
    public function arreglarParaulaBD(string $mode): void {}
    public function obtenirText(): string { return $this->data; }
}
PHP_TEXT;
$fixtureNumber = <<<'PHP_NUM'
<?php
class Numero {
    public function __construct(private mixed $value) {}
    public function obtenirNumero(): float { return (float) $this->value; }
}
PHP_NUM;
$runner = '<?php ' . "\n" .
    '$_SERVER["REQUEST_METHOD"] = getenv("UC107_METHOD") ?: "GET";' . "\n" .
    'parse_str((string)getenv("UC107_INPUT"), $params);' . "\n" .
    '$_GET = $params; $_POST = $params;' . "\n" .
    'chdir(__DIR__ . "/ajax");' . "\n" .
    'ob_start();' . "\n" .
    'include ' . var_export($endpoint, true) . ';' . "\n" .
    '$output = ob_get_clean();' . "\n" .
    'echo json_encode(["code" => (http_response_code() ?: 200), "body" => $output, "db_used" => !empty($GLOBALS["connected"])], JSON_THROW_ON_ERROR);' . "\n";
file_put_contents($tmp . '/ConnexioBBDD_PreparedStatment.php', $fixtureDb);
file_put_contents($tmp . '/Text.php', $fixtureText);
file_put_contents($tmp . '/Numero.php', $fixtureNumber);
file_put_contents($tmp . '/inc/buscarPaginaStmt.php', "<?php\n");
file_put_contents($tmp . '/inc/missatgesError.php', "<?php\n");
file_put_contents($tmp . '/run.php', $runner);
$n = 0;
$check = static function (bool $ok, string $message) use (&$n): void {
    ++$n;
    if (!$ok) throw new RuntimeException('UC107_FAIL_' . $message);
};
$execute = static function (string $method, string $query, int $matches, bool $fail = false) use ($tmp): array {
    $env = array_merge($_ENV, [
        'UC107_METHOD' => $method,
        'UC107_INPUT' => $query,
        'UC107_FAKE_ROWS' => (string) $matches,
        'UC107_FAKE_FAILURE' => $fail ? '1' : '0',
    ]);
    $proc = proc_open([PHP_BINARY, $tmp . '/run.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $env);
    if (!is_resource($proc)) throw new RuntimeException('UC107_PROC_OPEN_FAILED');
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    if ($exit !== 0) throw new RuntimeException('UC107_CHILD_FAILED: ' . $err);
    return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
};
try {
    $query = 'dni=ABC1234&any=2026&edicio=10&codiCurs=TEA';
    $r = $execute('GET', $query, 1);
    $check($r['code'] === 200, 'get_status');
    $check($r['body'] === 'DUPLICATE', 'get_marker_not_id');
    $check($r['db_used'] === true, 'get_db');
    $r = $execute('GET', $query, 0);
    $check($r['code'] === 200 && $r['body'] === '', 'get_empty');
    $r = $execute('POST', $query, 3);
    $check($r['code'] === 200 && $r['body'] === 'DUPLICATE', 'post_duplicate');
    $r = $execute('POST', 'any=2026&edicio=10&codiCurs=TEA', 2);
    $check($r['code'] === 400 && !$r['db_used'], 'missing_document_before_db');
    $r = $execute('POST', 'dni%5B0%5D=ABC&any=2026&edicio=10&codiCurs=TEA', 2);
    $check($r['code'] === 400 && !$r['db_used'], 'malformed_document_before_db');
    // Les entrades fora del contracte WEB han de fallar abans d'obrir MySQL.
    $invalidCases = [
        'dni=ABC1234&any=20A6&edicio=10&codiCurs=TEA',
        'dni=ABC1234&any=2026.0&edicio=10&codiCurs=TEA',
        'dni=ABC123456789&any=2026&edicio=10&codiCurs=TEA',
        'dni=ABC1234&any=2026&edicio=123&codiCurs=TEA',
        'dni=ABC1234&any=2026&edicio=10&codiCurs=CURSDEMASIATLLARG',
        'dni=ABC%0A1234&any=2026&edicio=10&codiCurs=TEA',
    ];
    foreach ($invalidCases as $invalidQuery) {
        $r = $execute('POST', $invalidQuery, 2);
        $check($r['code'] === 400 && !$r['db_used'], 'reject_bad_query_before_db');
    }
    $r = $execute('PATCH', $query, 2);
    $check($r['code'] === 405 && !$r['db_used'], 'invalid_method_before_db');
    $r = $execute('POST', $query, 2, true);
    $check($r['code'] === 503 && !str_contains($r['body'], 'ABC1234'), 'database_error_not_leaked');
    $check(str_contains($r['body'], 'Error'), 'legacy_ui_error_contract');
    echo "UC107 duplicate precheck offline PASS {$n} assertions\n";
} finally {
    foreach (['run.php', 'ConnexioBBDD_PreparedStatment.php', 'Text.php', 'Numero.php', 'inc/buscarPaginaStmt.php', 'inc/missatgesError.php'] as $file) {
        @unlink($tmp . '/' . $file);
    }
    @rmdir($tmp . '/ajax');
    @rmdir($tmp . '/inc');
    @rmdir($tmp);
}
