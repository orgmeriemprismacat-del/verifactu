<?php
declare(strict_types=1);
// Real canonical endpoint + token class; only database and page rendering are doubles.
// CLI subprocesses exercise early exits without opening sockets, a database or SMTP.
require_once __DIR__ . '/../Uc108ConfirmationToken.php';
if (!function_exists('proc_open')) throw new RuntimeException('proc_open required');
$root = sys_get_temp_dir() . '/uc108-confirmation-' . bin2hex(random_bytes(8));
mkdir($root . '/ajax', 0700, true);
mkdir($root . '/inc', 0700);
$files = [];
function fixture(string $path, string $content): void {
    global $files;
    if (file_put_contents($path, $content) === false) throw new RuntimeException('Fixture write failed');
    $files[] = $path;
}
$checks = 0;
try {
    foreach (['Uc108ConfirmationToken.php', 'ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php', 'ajax/enviarInscripcioTastet.php'] as $path) {
        $content = file_get_contents(__DIR__ . '/../' . $path);
        if ($content === false) throw new RuntimeException('Missing canonical source: ' . $path);
        fixture($root . '/' . $path, $content);
    }
    foreach (['Text.php', 'Numero.php', 'inc/buscarPaginaStmt.php'] as $path) fixture($root . '/' . $path, "<?php\n");
    fixture($root . '/inc/missatgesError.php', "<?php function missatgeError(\$code) { return '<p>CONFIRMATION_ERROR</p>'; }\n");
    fixture($root . '/ConnexioBBDD_PreparedStatment.php', <<<'STUB'
<?php
class ConnexioBBDDSTMT {
    function connectarBD() {
        ++$GLOBALS['reads'];
        if (($GLOBALS['request']['mode'] ?? '') === 'db-down') throw new RuntimeException('SYNTHETIC_SECRET_MUST_NOT_LEAK');
    }
    function prepare($sql) {
        if (!str_starts_with($sql, 'SELECT VALOR FROM params WHERE TIPUS=?')) throw new LogicException('Unexpected SQL');
        return new Uc108KeyStatementDouble();
    }
    function closeStmt() {}
    function desconectarBD() { ++$GLOBALS['closed']; }
}
class Uc108KeyStatementDouble {
    private $key;
    function bind_param($types, &$value) {
        if ($types !== 's' || $value !== 'keyEncriptar') throw new LogicException('Unexpected binding');
    }
    function execute() {}
    function bind_result(&$value) { $this->key =& $value; }
    function fetch() {
        if (($GLOBALS['request']['mode'] ?? '') === 'missing-key') return false;
        $this->key = 'uc108-endpoint-synthetic-key';
        return true;
    }
}
STUB);
    fixture($root . '/PaginaConfirmacioTastet.php', <<<'STUB'
<?php
class PaginaConfirmacioTastet {
    private $id;
    function __construct($id) {
        ++$GLOBALS['rendered'];
        $mode = $GLOBALS['request']['mode'] ?? '';
        if ($mode === 'missing-registration') throw new RuntimeException('', 2502);
        if ($mode === 'render-failure') throw new RuntimeException('SYNTHETIC_SECRET_MUST_NOT_LEAK', 2512);
        $this->id = $id;
    }
    function mostrarPaginaConfirmacio() { return '<p>REQUEST:' . $this->id . '</p>'; }
}
STUB);
    fixture($root . '/runner.php', <<<'RUNNER'
<?php
$request = json_decode(base64_decode($argv[1], true), true, 512, JSON_THROW_ON_ERROR);
$_SERVER['REQUEST_METHOD'] = $request['method'];
$_POST = $request['post'] ?? [];
$_GET = $request['get'] ?? [];
$reads = $closed = $rendered = 0;
ob_start();
register_shutdown_function(function () {
    $body = ob_get_clean();
    echo json_encode(['status' => http_response_code() ?: 200, 'body' => $body, 'reads' => $GLOBALS['reads'], 'closed' => $GLOBALS['closed'], 'rendered' => $GLOBALS['rendered']], JSON_THROW_ON_ERROR);
});
require __DIR__ . '/ajax/' . ($request['signup'] ?? false ? 'enviarInscripcioTastet.php' : 'mostrar_confirmacio_inscripcio_tastet_automatic.php');
RUNNER);
    $key = 'uc108-endpoint-synthetic-key';
    $route = '/tastets/demo';
    $v2 = Uc108ConfirmationToken::issue(1234, $route, $key, 1700000000);
    $iv = str_repeat("\x01", 16);
    $cipher = openssl_encrypt('1234', Uc108ConfirmationToken::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
    $unsafeRaw = $iv . hash_hmac('sha256', $cipher, $key, true) . $cipher;
    $forgedRaw = $unsafeRaw;
    $forgedRaw[0] = chr(ord($forgedRaw[0]) ^ ord('1') ^ ord('9'));
    $safe = base64_encode($iv . hash_hmac('sha256', $iv . $cipher, $key, true) . $cipher);
    $post = ['keyEncr' => $v2, 'urlTastet' => $route];
    // label, request, expected status, expected DB read attempts, expected renderer calls
    $cases = [
        ['GET token ignored', ['method' => 'GET', 'get' => $post], 405, 0, 0],
        ['HEAD refused', ['method' => 'HEAD'], 405, 0, 0],
        ['empty POST', ['method' => 'POST'], 400, 0, 0],
        ['array token', ['method' => 'POST', 'post' => ['keyEncr' => [], 'urlTastet' => $route]], 400, 0, 0],
        ['oversize token', ['method' => 'POST', 'post' => ['keyEncr' => str_repeat('A', 4097), 'urlTastet' => $route]], 400, 0, 0],
        ['invalid route', ['method' => 'POST', 'post' => array_replace($post, ['urlTastet' => '/other'])], 400, 0, 0],
        ['valid v2', ['method' => 'POST', 'post' => $post], 200, 1, 1],
        ['v2 reload is lookup only', ['method' => 'POST', 'post' => $post], 200, 1, 1],
        ['wrong v2 route', ['method' => 'POST', 'post' => array_replace($post, ['urlTastet' => '/tastets/other'])], 400, 1, 0],
        ['unsafe legacy refused before rendering', ['method' => 'POST', 'post' => array_replace($post, ['keyEncr' => base64_encode($unsafeRaw)])], 400, 1, 0],
        ['IV forgery refused before rendering', ['method' => 'POST', 'post' => array_replace($post, ['keyEncr' => base64_encode($forgedRaw)])], 400, 1, 0],
        ['authenticated legacy retained', ['method' => 'POST', 'post' => array_replace($post, ['keyEncr' => $safe])], 200, 1, 1],
        ['database unavailable is recoverable', ['method' => 'POST', 'post' => $post, 'mode' => 'db-down'], 503, 1, 0],
        ['missing server key is recoverable', ['method' => 'POST', 'post' => $post, 'mode' => 'missing-key'], 503, 1, 0],
        ['registration missing', ['method' => 'POST', 'post' => $post, 'mode' => 'missing-registration'], 400, 1, 1],
        ['render failure is recoverable', ['method' => 'POST', 'post' => $post, 'mode' => 'render-failure'], 503, 1, 1],
        ['new signup remains closed', ['method' => 'POST', 'post' => $post, 'signup' => true], 503, 0, 0],
    ];
    foreach ($cases as [$label, $request, $status, $reads, $rendered]) {
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=0', $root . '/runner.php', base64_encode(json_encode($request, JSON_THROW_ON_ERROR))], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot run endpoint fixture');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== 0 || $stderr !== '') throw new RuntimeException($label . ': endpoint fixture failed');
        $actual = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $expected = ['status' => $status, 'reads' => $reads, 'closed' => $reads, 'rendered' => $rendered];
        foreach ($expected as $field => $value) {
            ++$checks;
            if ($actual[$field] !== $value) throw new RuntimeException($label . ': mismatch ' . $field);
        }
        ++$checks;
        if (str_contains($actual['body'], 'SYNTHETIC_SECRET') || str_contains($actual['body'], $key) || str_contains($actual['body'], $v2)) throw new RuntimeException($label . ': sensitive diagnostic leaked');
        ++$checks;
        if ($status === 200 && $actual['body'] !== '<p>REQUEST:1234</p>') throw new RuntimeException($label . ': wrong registration');
        if ($status !== 200 && str_contains($actual['body'], 'REQUEST:')) throw new RuntimeException($label . ': registration exposed on error');
    }
    echo "UC-108 endpoint PASS: $checks/$checks (17 CLI scenarios; DB/render doubles)\n";
} finally {
    foreach (array_reverse($files) as $file) if (is_file($file)) unlink($file);
    rmdir($root . '/ajax'); rmdir($root . '/inc'); rmdir($root);
}
