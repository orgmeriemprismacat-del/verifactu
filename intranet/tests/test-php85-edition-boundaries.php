<?php
// CLI only, extracts exact candidate methods into a synthetic class. No DB/HTTP.
if (PHP_SAPI !== 'cli') { exit(2); }
error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
class EditionFakeStmt {
    private array $refs = [];
    public function __construct(private array $spec) {}
    public function bind_param($types, &...$args) { return true; }
    public function execute() { return $this->spec['execute'] ?? true; }
    public function store_result() { return $this->spec['store'] ?? true; }
    public function num_rows() { return $this->spec['rows'] ?? 0; }
    public function bind_result(&...$args) {
        $this->refs = $args;
        return $this->spec['bind'] ?? true;
    }
    public function fetch() {
        $result = array_key_exists('fetch', $this->spec) ? $this->spec['fetch'] : true;
        if ($result === true) {
            foreach ($this->refs as $i => &$ref) { $ref = $this->spec['values'][$i] ?? null; }
            unset($ref);
        }
        return $result;
    }
}
class LegacyConnexioWeb {
    public static array $queue = [];
    public static int $closed = 0;
    public static int $disconnected = 0;
    public function connectarBD() {}
    public function prepare($sql) {
        if (!self::$queue) { throw new RuntimeException('Unexpected query '.$sql); }
        return new EditionFakeStmt(array_shift(self::$queue));
    }
    public function closeStmt() { ++self::$closed; }
    public function desconectarBD() { ++self::$disconnected; }
}
$checks = 0;
function assertEdition($ok, $msg) {
    global $checks;
    if (!$ok) { throw new RuntimeException($msg); }
    ++$checks;
}
function runEdition($object, $method, $queue) {
    LegacyConnexioWeb::$queue = $queue;
    LegacyConnexioWeb::$closed = LegacyConnexioWeb::$disconnected = 0;
    $reflection = new ReflectionMethod($object, $method);
    return $reflection->invoke($object, 'TEST');
}
function expectEditionError($object, $method, $queue, $code) {
    try { runEdition($object, $method, $queue); }
    catch (Exception $e) {
        assertEdition($e->getCode() === $code, 'Unexpected error: '.$e->getMessage());
        assertEdition(LegacyConnexioWeb::$disconnected === 1, 'Expected disconnect');
        return;
    }
    throw new RuntimeException('Expected error '.$code);
}
$names = ['__mostrarDadesEstatInscrEdicioCurs_resultatCerca', '__mostrarDadesEdicioCurs_resultatCerca', 'buscarUrlPaginaWeb'];
foreach (['Intranet.php', 'IntranetProva.php'] as $index => $file) {
    $source = file_get_contents(__DIR__.'/../app/'.$file);
    token_get_all($source, TOKEN_PARSE);
    $class = 'EditionCandidate'.$index;
    $code = 'class '.$class.' { private $consultesBD_Web = ["buscarDadesEdCursByIdAntic"=>"old","buscarDadesEdCursById"=>"new","buscarCursUrlRel"=>"url"];';
    foreach ($names as $method) {
        $start = strpos($source, 'function '.$method.'(');
        $end = $start === false ? false : strpos($source, "\n\t}\n", $start);
        if ($start === false || $end === false) { throw new RuntimeException('Missing method '.$method); }
        $code .= 'public '.substr($source, $start, $end + 4 - $start);
    }
    // Source is the trusted local candidate under test, never a request parameter.
    eval($code.'}');
    $object = new $class();
    $old = ['values' => [2026,12,'C','Course']];
    $new = ['values' => [2026,12,'C','Course','2026-12-01',null]];
    foreach (array_slice($names, 0, 2) as $method) {
        foreach ([[['fetch'=>null],$new],[$old,['fetch'=>null]],[['fetch'=>null],['fetch'=>null]]] as $queue) {
            $html = runEdition($object,$method,$queue);
            assertEdition(str_contains($html,'manca informació'), "$file $method missing");
            assertEdition(!str_contains($html,'editar-apartat') && LegacyConnexioWeb::$closed === 2 && LegacyConnexioWeb::$disconnected === 1, 'Missing row must be read only');
        }
        expectEditionError($object,$method,[['fetch'=>false]],4303);
        expectEditionError($object,$method,[$old,['fetch'=>false]],4304);
        expectEditionError($object,$method,[['execute'=>false]],4303);
        expectEditionError($object,$method,[$old,['bind'=>false]],4304);
        expectEditionError($object,$method,[$old,$new,['execute'=>false]],4305);
        expectEditionError($object,$method,[$old,$new,['rows'=>1,'fetch'=>false]],4305);
    }
    foreach ([null,'','0000-00-00','invalid date input!'] as $date) {
        $row = $new;
        $row['values'][5] = $date;
        $html = runEdition($object,$names[0],[$old,$row,['rows'=>0]]);
        assertEdition(str_contains($html,'data de finalització'), "$file invalid date");
    }
    $method = $names[2];
    assertEdition(runEdition($object,$method,[['rows'=>0]]) === null, "$file no URL");
    assertEdition(LegacyConnexioWeb::$disconnected === 1, 'URL no row disconnect');
    assertEdition(runEdition($object,$method,[['rows'=>1,'values'=>['curs-test']]]) === 'curs-test', "$file valid URL");
    assertEdition(LegacyConnexioWeb::$disconnected === 1, 'URL success disconnect');
    expectEditionError($object,$method,[['rows'=>1,'fetch'=>false]],4312);
    expectEditionError($object,$method,[['store'=>false]],4312);
}
restore_error_handler();
echo "PASS $checks checks (extracted methods, simulated BD, not HTTP/real MySQL).\n";
