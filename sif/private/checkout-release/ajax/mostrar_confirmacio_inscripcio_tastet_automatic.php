<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// The canonical UC-108 client sends confirmation credentials in the POST body.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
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

require_once PrismaWebLayout::path('Uc108ConfirmationToken.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('inc/buscarPaginaStmt.php');
require_once PrismaWebLayout::path('inc/missatgesError.php');
require_once PrismaWebLayout::path('Text.php');
require_once PrismaWebLayout::path('Numero.php');
require_once PrismaWebLayout::path('PaginaConfirmacioTastet.php');

$connexio = null;
try {
    $connexio = new ConnexioBBDDSTMT('READ_ONLY');
    $connexio->connectarBD();
    $stmt = $connexio->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
        AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)');
    $tipusParam = 'keyEncriptar';
    $stmt->bind_param('s', $tipusParam);
    $stmt->execute();
    $stmt->bind_result($key);
    if (!$stmt->fetch() || !is_string($key) || $key === '') {
        throw new RuntimeException('', 1401);
    }
    $connexio->closeStmt();

    if (str_starts_with($token, Uc108ConfirmationToken::PREFIX)) {
        $payload = Uc108ConfirmationToken::verify($token, $urlTastet, $key);
        $id = $payload['id'] ?? null;
    } else {
        // Compatibility with confirmation links issued before the domain move.
        $id = Uc108ConfirmationToken::verifyLegacy($token, $key);
    }
    if ($id === null) {
        throw new RuntimeException('', 1401);
    }
    $pagina = new PaginaConfirmacioTastet($id);
    echo $pagina->mostrarPaginaConfirmacio();
} catch (Throwable $e) {
    http_response_code(400);
    echo missatgeError('1401');
} finally {
    if ($connexio !== null) $connexio->desconectarBD();
}
