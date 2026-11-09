<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php'
    : __DIR__ . '/../PrismaWebLayout.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Edicio.php');
include PrismaWebLayout::path('PagamentGrupAutomatic.php');
require_once PrismaWebLayout::path('inc/PackConfirmationToken.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$connexio = null;
try {
    $token = $_COOKIE['uc015_pack_confirmation'] ?? null;
    if (!is_string($token) || $token === '' || strlen($token) > 2048) {
        throw new RuntimeException('PACK_CONFIRMATION_TOKEN_MISSING', 400);
    }

    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();

    // Do not accept whichever active cryptographic key MySQL happens to return.
    // The invitation and confirmation readers must agree on one active key.
    $tipusParam = 'keyEncriptar';
    $stmt = $connexio->prepare(
        "SELECT VALOR FROM params WHERE TIPUS=?
         AND DATAI <= CURRENT_TIMESTAMP
         AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2"
    );
    if (!$stmt
        || !$stmt->bind_param('s', $tipusParam)
        || !$stmt->execute()
        || !$stmt->store_result()
        || $stmt->num_rows !== 1
        || !$stmt->bind_result($keyEncr)
        || $stmt->fetch() !== true
        || !is_string($keyEncr)
        || trim($keyEncr) === '') {
        throw new RuntimeException('PACK_CONFIRMATION_KEY_UNAVAILABLE', 503);
    }
    $connexio->closeStmt();

    try {
        // UC-015: v2 contains an enrollment ID (inscripcions.ID), NOT an IDPAG.
        $idInsc = PackConfirmationToken::decode($token, $keyEncr);
    } catch (Throwable) {
        throw new RuntimeException('PACK_CONFIRMATION_TOKEN_INVALID', 400);
    }

    // Resolve the persisted shared IDPAG before constructing the PACK reader.
    // Only the active source enrollment may be resolved here. IDPAG changes
    // and explicit link revocations remain subject to the separate UC-021 policy.
    $stmt = $connexio->prepare(
        "SELECT IDPAG FROM inscripcions
         WHERE ID = ? AND TIPUS_INSC = 'P'
         AND `INSC CURS` IN ('0', '1', 'M')
         LIMIT 2"
    );
    if (!$stmt
        || !$stmt->bind_param('i', $idInsc)
        || !$stmt->execute()
        || !$stmt->store_result()) {
        throw new RuntimeException('PACK_CONFIRMATION_ENROLLMENT_LOOKUP_UNAVAILABLE', 503);
    }
    if ($stmt->num_rows !== 1) {
        throw new RuntimeException('PACK_CONFIRMATION_ENROLLMENT_NOT_ACTIVE', 409);
    }
    if (!$stmt->bind_result($idPagRaw) || $stmt->fetch() !== true) {
        throw new RuntimeException('PACK_CONFIRMATION_ENROLLMENT_LOOKUP_UNAVAILABLE', 503);
    }
    $connexio->closeStmt();

    if ((!is_string($idPagRaw) && !is_int($idPagRaw))
        || preg_match('/^[1-9][0-9]*$/D', (string) $idPagRaw) !== 1
        || (string) (int) $idPagRaw !== (string) $idPagRaw) {
        throw new RuntimeException('PACK_CONFIRMATION_IDPAG_INVALID', 409);
    }
    $idPag = (int) $idPagRaw;
    $connexio->desconectarBD();
    $connexio = null;

    // Read-only display. The following fiscal confirmation and SIF/Redsys
    // intent require their own signed PAY scope and cannot be bypassed here.
    $pagament = new PagamentGrupAutomatic($idPag);
    echo $pagament->mostrarPaginaConfirmacio();
} catch (Throwable $error) {
    if ($connexio !== null) {
        try { $connexio->desconectarBD(); } catch (Throwable) {}
    }
    $status = in_array((int) $error->getCode(), [400, 409], true)
        ? (int) $error->getCode()
        : 503;
    http_response_code($status);
    // No token, URL, document, student, key or raw SQL exception in logs.
    error_log('UC015_PACK_CONFIRMATION_READ_DENIED status=' . $status
        . ' class=' . get_class($error));
    echo '<p role="alert">No podem carregar aquesta confirmació del pack. '
        . 'Torna a obrir el teu enllaç de confirmació o de pagament. '
        . 'Si ja has pagat, consulta abans l’estat amb Secretaria.</p>';
}
