<?php

declare(strict_types=1);

// Executes the actual WEB calcularPreu.php with synthetic include files.
// No mysqli connection, SOAP, HTTP server or user records.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!class_exists('mysqli_sql_exception')) {
    final class mysqli_sql_exception extends RuntimeException {}
}

final class Uc020PreviewStmt
{
    public int $num_rows;
    public int $errno = 0;
    private array $variables = [];
    private int $next = 0;

    public function __construct(private string $kind)
    {
        $this->num_rows = $kind === 'discount' && ($GLOBALS['UC020_PREVIEW_TYPE'] ?? 0) !== 0 ? 1 : 0;
    }

    private function failed(string $mode): bool
    {
        return ($GLOBALS['UC020_PREVIEW_DB_FAIL'] ?? '') === $this->kind . '-' . $mode;
    }
    public function bind_param(string $types, mixed &...$params): bool
    {
        if ($this->failed('bind_throws')) throw new mysqli_sql_exception('SECRET_SQL_BIND');
        return !$this->failed('bind_false');
    }
    public function execute(): bool
    {
        if ($this->failed('execute_throws')) throw new mysqli_sql_exception('SECRET_SQL_EXECUTE');
        return !$this->failed('execute_false');
    }
    public function store_result(): bool
    {
        if ($this->failed('store_throws')) throw new mysqli_sql_exception('SECRET_SQL_STORE');
        return !$this->failed('store_false');
    }
    public function bind_result(mixed &...$values): bool
    {
        $this->variables = [];
        foreach ($values as &$value) $this->variables[] = &$value;
        if ($this->failed('result_throws')) throw new mysqli_sql_exception('SECRET_SQL_BIND_RESULT');
        return !$this->failed('result_false');
    }
    public function fetch(): bool
    {
        if ($this->failed('fetch_throws')) throw new mysqli_sql_exception('SECRET_SQL_FETCH');
        if ($this->failed('fetch_false')) { $this->errno = 2014; return false; }
        if ($this->next++ !== 0) return false;
        if ($this->kind === 'price') {
            $values = ['120.00'];
        } else {
            if ($this->num_rows === 0) return false;
            $values = [(int) $GLOBALS['UC020_PREVIEW_TYPE'], 'descompte prova', 'modal prova', '90.00'];
        }
        foreach ($values as $index => $value) $this->variables[$index] = $value;
        return true;
    }
}

final class ConnexioBBDDSTMT
{
    public function connectarBD(): void {
        if (($GLOBALS['UC020_PREVIEW_FAIL'] ?? '') === 'generic-exception') {
            throw new RuntimeException('SECRET_UNEXPECTED_PREVIEW_EXCEPTION');
        }
        if (($GLOBALS['UC020_PREVIEW_FAIL'] ?? '') === 'generic-error') {
            throw new Error('SECRET_UNEXPECTED_PHP_ERROR');
        }
        if (($GLOBALS['UC020_PREVIEW_FAIL'] ?? '') === 'not-found') {
            throw new RuntimeException('SECRET_PAGE_NOT_FOUND', 404);
        }
    }
    public function desconectarBD(): void {}
    public function closeStmt(): void {}
    public function prepare(string $query): Uc020PreviewStmt|false
    {
        $kind = str_contains($query, 'SELECT IMPORT FROM preu') ? 'price'
              : (str_contains($query, 'FROM descomptes') ? 'discount' : null);
        if ($kind === null) throw new LogicException('Unexpected query in preview mock');
        if (($GLOBALS['UC020_PREVIEW_DB_FAIL'] ?? '') === $kind . '-prepare_throws') {
            throw new mysqli_sql_exception('SECRET_SQL_PREPARE');
        }
        if (($GLOBALS['UC020_PREVIEW_DB_FAIL'] ?? '') === $kind . '-prepare_false') return false;
        return new Uc020PreviewStmt($kind);
    }
}

final class Numero
{
    public function __construct(private int $value) {}
    public function mostrarNumeroDecimalsSense0(): string { return (string) $this->value; }
}

function mostrarPagina404(): string { return 'NOT_FOUND'; }
function missatgeError(int $status): string {
    throw new LogicException('LEGACY_SMTP_LOG_HANDLER_MUST_NOT_RUN');
}

$root = sys_get_temp_dir() . '/uc020-preview-' . bin2hex(random_bytes(8));
$ajax = $root . '/ajax';
$inc = $root . '/inc';
foreach ([$ajax, $inc] as $dir) {
    if (!mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create fixture');
}
$fixtureFiles = [
    'ConnexioBBDD_PreparedStatment.php' => '<?php // synthetic class defined in runner',
    'Numero.php' => '<?php // synthetic class defined in runner',
    'inc/buscarPaginaStmt.php' => '<?php // fixture',
    'inc/missatgesError.php' => '<?php // fixture',
    'inc/buscarAlumnePrisMa.php' => '<?php if (($GLOBALS["UC020_PREVIEW_FAIL"] ?? "") === "ap") throw new RuntimeException("COURSE_AP_HISTORY_QUERY_FAILED",503); $alumnePrisma = ($GLOBALS["UC020_PREVIEW_FAIL"] ?? "") !== "ap_false";',
    'inc/buscarAlumneJornada.php' => '<?php if (($GLOBALS["UC020_PREVIEW_FAIL"] ?? "") === "jornada") throw new RuntimeException("COURSE_JORNADA_HISTORY_QUERY_FAILED",503); $alumneJornada = ($GLOBALS["UC020_PREVIEW_FAIL"] ?? "") !== "jornada_false";',
];
foreach ($fixtureFiles as $name => $source) file_put_contents($root . '/' . $name, $source);
$source = file_get_contents(__DIR__ . '/../public/ajax/calcularPreu.php');
if (!is_string($source)) throw new RuntimeException('Missing canonical price preview');
file_put_contents($ajax . '/calcularPreu.php', $source);
$oldCwd = getcwd();
// Keep results buffered until all simulated HTTP statuses have been set.
ob_start();
$passed = $failed = 0;
$cases = [
    ['ap-history-sql-unavailable', 1, 'ap', 503, 'No s\'ha pogut verificar el dret al descompte.'],
    ['jornada-history-sql-unavailable', 3, 'jornada', 503, 'No s\'ha pogut verificar el dret al descompte.'],
    ['ap-eligible', 1, '', 200, '1|90.00|descompte prova|modal prova'],
    ['ap-ineligible', 1, 'ap_false', 200, '0|0|0|0'],
    ['jornada-eligible', 3, '', 200, '3|90.00|descompte prova|modal prova'],
    ['jornada-ineligible', 3, 'jornada_false', 200, '0|0|0|0'],
    ['ordinary-without-discount', 0, '', 200, '0|0|0|0'],
    ['carnet-jove-not-configured', 2, '', 503, 'No s\'ha pogut verificar el Carnet Jove.'],
    ['unexpected-exception', 1, 'generic-exception', 503, 'No s\'ha pogut verificar el preu del curs.'],
    ['unexpected-php-error', 1, 'generic-error', 503, 'No s\'ha pogut verificar el preu del curs.'],
    ['not-found-status', 1, 'not-found', 404, 'NOT_FOUND'],
];
// Faults are tested on the complete preview, not an extracted catch handler.
foreach (['price', 'discount'] as $queryKind) {
    $faults = ['prepare_false', 'prepare_throws', 'bind_false', 'bind_throws',
        'execute_false', 'execute_throws', 'result_false', 'result_throws',
        'fetch_false', 'fetch_throws'];
    if ($queryKind === 'discount') {
        $faults = ['prepare_false', 'prepare_throws', 'bind_false', 'bind_throws',
            'execute_false', 'execute_throws', 'store_false', 'store_throws',
            'result_false', 'result_throws', 'fetch_false', 'fetch_throws'];
    }
    foreach ($faults as $fault) {
        $cases[] = [$queryKind . '-' . $fault, 1, '', 503,
            'No s\'ha pogut verificar el preu del curs.'];
    }
}
try {
    chdir($ajax);
    putenv('WEB_CARNET_JOVE_ENABLED=0');
    // Execute the same real endpoint with both public POST and legacy GET.
    // Only the POST version will be used by the maintained WEB UI.
    foreach (['POST', 'GET'] as $method) {
    foreach ($cases as [$name, $type, $failure, $expectedStatus, $expectedPrefix]) {
        $GLOBALS['UC020_PREVIEW_TYPE'] = $type;
        $GLOBALS['UC020_PREVIEW_FAIL'] = $failure;
        $GLOBALS['UC020_PREVIEW_DB_FAIL'] = str_starts_with($name, 'price-') || str_starts_with($name, 'discount-') ? $name : '';
        $request = [
            'codi' => 'CURS-TEST', 'hores' => '30', 'idPreu' => '5', 'edicio' => '10',
            'checkCarnet' => $type === 2 ? 1 : 0, 'checkUSOC' => 0,
            'checkDiscapacitat' => 0, 'checkFamNum' => 0,
            'checkFamMono' => 0, 'checkVictViolencia' => 0,
            'doc' => 'DOC_SYNTHETIC',
        ];
        $_SERVER['REQUEST_METHOD'] = $method;
        $_POST = $method === 'POST' ? $request : [];
        $_GET = $method === 'GET' ? $request : [];
        http_response_code(200);
        ob_start();
        try {
            include $ajax . '/calcularPreu.php';
            $body = trim((string) ob_get_clean());
        } catch (Throwable $error) {
            ob_end_clean();
            $body = 'UNCAUGHT:' . $error->getMessage();
        }
        $ok = http_response_code() === $expectedStatus
            && str_starts_with($body, $expectedPrefix)
            && !str_contains($body, 'DOC_SYNTHETIC')
            && !str_contains($body, 'COURSE_AP_HISTORY_QUERY_FAILED')
            && !str_contains($body, 'COURSE_JORNADA_HISTORY_QUERY_FAILED')
            && !str_contains($body, 'SECRET_SQL_')
            && !str_contains($body, 'SECRET_UNEXPECTED_')
            && !str_contains($body, 'LEGACY_SMTP_LOG_HANDLER');
        echo ($ok ? 'PASS ' : 'FAIL ') . $method . '-' . $name . ($ok ? '' : " actualStatus=" . http_response_code() . ' body=' . $body) . PHP_EOL;
        $ok ? ++$passed : ++$failed;
    }
    }
} finally {
    chdir($oldCwd);
    putenv('WEB_CARNET_JOVE_ENABLED');
    foreach (array_keys($fixtureFiles) as $name) unlink($root . '/' . $name);
    unlink($ajax . '/calcularPreu.php');
    rmdir($ajax);
    rmdir($inc);
    rmdir($root);
}
$log = ob_get_clean();
echo $log;
printf('UC020 WEB preview technical fail-closed: %d PASS / %d FAIL' . PHP_EOL, $passed, $failed);
exit($failed === 0 && $passed === count($cases) * 2 ? 0 : 1);
