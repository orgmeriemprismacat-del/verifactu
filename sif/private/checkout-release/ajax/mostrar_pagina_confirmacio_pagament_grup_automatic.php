<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php'
    : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('PagamentGrupAutomatic.php');
require_once PrismaWebLayout::path('inc/PackConfirmationToken.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

$connexio = null;
$stmt = null;
try {
    // This scoped cookie was issued only by pagina_confirmacio_grup_automatic.php.
    // The bearer remains out of the AJAX URL and must never reach logs/email.
    $token = $_COOKIE['uc015_pack_confirmation'] ?? null;
    if (!is_string($token) || $token === '' || strlen($token) > 2048) {
        throw new RuntimeException('PACK_CONFIRMATION_TOKEN_INVALID', 400);
    }

    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();

    // A missing or overlapping active encryption key is a service failure,
    // not evidence that the customer's signed confirmation link is invalid.
    $stmt = $connexio->prepare("SELECT VALOR FROM params
        WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
          AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
    $tipus = 'keyEncriptar';
    if (!$stmt || !$stmt->bind_param('s', $tipus) || !$stmt->execute()
        || !$stmt->bind_result($keyEncr)) {
        throw new RuntimeException('PACK_CONFIRMATION_KEY_UNAVAILABLE', 503);
    }
    $firstKeyRow = $stmt->fetch();
    $secondKeyRow = $firstKeyRow === true ? $stmt->fetch() : null;
    $stmt->close();
    $stmt = null;
    if ($firstKeyRow !== true || $secondKeyRow !== null
        || !is_string($keyEncr) || trim($keyEncr) === '') {
        throw new RuntimeException('PACK_CONFIRMATION_KEY_UNAVAILABLE', 503);
    }

    try {
        // The V2 token contains an enrollment ID, NOT an IDPAG.
        $idInscripcio = PackConfirmationToken::decode($token, $keyEncr);
    } catch (Throwable $ignored) {
        throw new RuntimeException('PACK_CONFIRMATION_TOKEN_INVALID', 400);
    }
    unset($token, $keyEncr);

    // Resolve the authenticated enrollment to the exact PACK receipt before
    // rendering anything. Using $idInscripcio directly as IDPAG could display
    // another payer's data when unrelated numeric identifiers coincide.
    $stmt = $connexio->prepare("SELECT IDPAG FROM inscripcions
        WHERE ID=? AND TIPUS_INSC='P'
          AND \`INSC CURS\` IN ('0','1','M') LIMIT 2");
    if (!$stmt || !$stmt->bind_param('i', $idInscripcio)
        || !$stmt->execute() || !$stmt->store_result()) {
        throw new RuntimeException('PACK_CONFIRMATION_SCOPE_UNAVAILABLE', 503);
    }
    if ($stmt->num_rows !== 1) {
        throw new RuntimeException('PACK_CONFIRMATION_SCOPE_NOT_FOUND', 404);
    }
    $idPag = null;
    if (!$stmt->bind_result($idPag) || $stmt->fetch() !== true
        || !is_numeric($idPag) || (int) $idPag < 1) {
        throw new RuntimeException('PACK_CONFIRMATION_SCOPE_UNAVAILABLE', 503);
    }
    $stmt->close();
    $stmt = null;
    $connexio->desconectarBD();
    $connexio = null;

    $pagament = new PagamentGrupAutomatic((int) $idPag);
    echo $pagament->mostrarPaginaConfirmacio();
} catch (Throwable $error) {
    $code = $error instanceof RuntimeException ? (int) $error->getCode() : 503;
    if (!in_array($code, [400, 404, 503], true)) $code = 503;
    http_response_code($code);
    // Fixed, secret-free diagnostics. Never email a bearer path or log the token.
    $reason = $error->getMessage();
    if (!in_array($reason, [
        'PACK_CONFIRMATION_TOKEN_INVALID',
        'PACK_CONFIRMATION_KEY_UNAVAILABLE',
        'PACK_CONFIRMATION_SCOPE_UNAVAILABLE',
        'PACK_CONFIRMATION_SCOPE_NOT_FOUND',
    ], true)) $reason = 'PACK_CONFIRMATION_RENDER_UNAVAILABLE';
    error_log('PAY_PACK_CONFIRMATION_FAILURE reason=' . $reason);
    echo "No podem mostrar aquesta confirmació ara mateix. Contacta amb secretaria. "
        . "Si ja has pagat, no tornis a pagar fins a comprovar-ne l'estat.";
} finally {
    if ($stmt instanceof mysqli_stmt) {
        try { $stmt->close(); } catch (Throwable $ignored) {}
    }
    if ($connexio instanceof ConnexioBBDDSTMT) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
}
