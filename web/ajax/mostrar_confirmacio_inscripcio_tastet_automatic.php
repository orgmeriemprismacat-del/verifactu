<?php
// The canonical UC-108 client sends confirmation credentials in the POST body.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$token = $_POST['keyEncr'] ?? null;
$urlTastet = $_POST['urlTastet'] ?? null;
if (!is_string($token) || $token === '' || strlen($token) > 4096
    || !is_string($urlTastet) || !preg_match('~^/tastets/[^/?#\\\\\x00-\x20]+$~D', $urlTastet)) {
    http_response_code(400);
    exit;
}

require_once __DIR__ . '/../Uc108ConfirmationToken.php';
require_once __DIR__ . '/../ConnexioBBDD_PreparedStatment.php';
require_once __DIR__ . '/../inc/buscarPaginaStmt.php';
require_once __DIR__ . '/../inc/missatgesError.php';
require_once __DIR__ . '/../Text.php';
require_once __DIR__ . '/../Numero.php';
require_once __DIR__ . '/../PaginaConfirmacioTastet.php';

$connexio = null;
try {
    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();
    $stmt = $connexio->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
        AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)');
    $tipusParam = 'keyEncriptar';
    $stmt->bind_param('s', $tipusParam);
    $stmt->execute();
    $stmt->bind_result($key);
    if (!$stmt->fetch() || !is_string($key) || $key === '') {
        // A missing server key is not evidence of a bad user token.
        throw new RuntimeException('UC108_CONFIRMATION_KEY_UNAVAILABLE');
    }
    $connexio->closeStmt();

    if (str_starts_with($token, Uc108ConfirmationToken::PREFIX)) {
        $payload = Uc108ConfirmationToken::verify($token, $urlTastet, $key);
        $id = $payload['id'] ?? null;
    } else {
        // Only the IV-authenticated legacy format remains readable; unsafe links need manual recovery.
        $id = Uc108ConfirmationToken::verifyLegacy($token, $key);
    }
    if ($id === null) {
        throw new RuntimeException('', 1401);
    }
    $pagina = new PaginaConfirmacioTastet($id);
    echo $pagina->mostrarPaginaConfirmacio();
} catch (Throwable $e) {
    // Invalid credentials / missing registration are different from a recoverable read failure.
    http_response_code(in_array($e->getCode(), [1401, 2502], true) ? 400 : 503);
    echo missatgeError('1401');
} finally {
    if ($connexio !== null) $connexio->desconectarBD();
}
