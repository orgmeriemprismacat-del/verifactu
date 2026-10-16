<?php
// UC-069: code can be staged without activating issuance or data access.
// A literal server-side release bit is required; absent/ambiguous values fail closed.
header('Cache-Control: private, no-store, max-age=0');
if (getenv('SIF_UC004_INTRANET_HTTP_ENABLED') !== '1') {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(503);
    echo json_encode(["ok"=>false,"status"=>"UNAVAILABLE","message"=>"Servei temporalment no disponible."]);
    return;
}


// UC-004 P06: read-only inscription search protected by the same edit role as
// invoice preview/confirmation. Historical original/ and codi-drive/ stay intact.
$root = dirname(__DIR__, 2);
chdir($root);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo 'Method not allowed';
    return;
}

ob_start();
require_once $root . '/inc/comprovarSessio.php';
ob_end_clean();

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'], $_SESSION['intranet'])) {
    http_response_code(401);
    echo 'Session not authorized';
    return;
}

// Intranet may be serialized in the session; its class must exist before
// unserialize(). The session bootstrap only loads Usuari, not Intranet.
require_once $root . '/Date.php';
require_once $root . '/Intranet.php';
require_once $root . '/SifInvoiceBeforePaymentAccess.php';
require_once $root . '/SifUc004InscriptionSearchInput.php';
require_once $root . '/SifUc004InscriptionSearchHtml.php';

$user = null;
$intranet = null;
$connection = null;
try {
    $user = is_string($_SESSION['usuari'])
        ? unserialize($_SESSION['usuari'], ['allowed_classes' => true])
        : $_SESSION['usuari'];
    $intranet = is_string($_SESSION['intranet'])
        ? unserialize($_SESSION['intranet'], ['allowed_classes' => true])
        : $_SESSION['intranet'];

    if (!is_object($user) || !is_object($intranet)) {
        throw new RuntimeException('Invalid authenticated session', 401);
    }

    SifInvoiceBeforePaymentAccess::resolve($user, $intranet);

    $dni = SifUc004InscriptionSearchInput::normalize($_GET['dni'] ?? null);

    // Use the legacy query's prepared SELECT, but escape all dynamic fields
    // instead of calling Intranet's HTML-concatenation XSS sink.
    $connection = new ConnexioWeb();
    $connection->connectarBD();
    $stmt = $connection->prepare(
        'SELECT i.ID, i.NOM, i.COGNOMS, i.CORREU, i.DNI, i.TELEFON,
                i.ADRECA, i.Codi_Postal, i.Poblacio, i.PERFIL, i.Titulacio,
                i.ANY, i.MES, i.CURS, c.NOM_CURS, c.HORES, i.`INSC CURS`,
                i.A_PAGAR, i.IDPAG
         FROM inscripcions AS i
         INNER JOIN curs AS c
           ON i.ANY = c.ANY AND i.MES = c.MES AND i.CURS = c.CURS
         WHERE i.DNI = ?
           AND (i.FACTURA_RELACIONADA IS NULL OR i.FACTURA_RELACIONADA = \'\')
         ORDER BY i.DATA_INSC DESC
         LIMIT 500'
    );
    if (!$stmt) {
        throw new RuntimeException('Could not prepare UC-004 inscription query', 503);
    }
    $stmt->bind_param('s', $dni);
    if (!$stmt->execute()) {
        throw new RuntimeException('Could not execute UC-004 inscription query', 503);
    }
    $stmt->store_result();
    $stmt->bind_result(
        $idInsc, $nom, $cognoms, $correu, $dniRow, $telefon,
        $adreca, $cp, $poblacio, $perfil, $titulacio,
        $any, $mes, $curs, $titol, $hores, $inscrit, $apagar, $idPag
    );

    $rows = [];
    while ($stmt->fetch()) {
        $id = (int) $idInsc;
        if ($id <= 0) {
            continue;
        }
        $rows[] = [
            'id' => $id,
            'any' => $any,
            'mes' => $mes,
            'curs' => $curs,
            'titol' => $titol,
            'hores' => $hores,
            'inscrit' => (string) $inscrit === '1',
            'nom' => $nom,
            'cognoms' => $cognoms,
            'dni' => $dniRow,
            'apagar' => $apagar,
            'idpag' => $idPag,
        ];
    }

    echo SifUc004InscriptionSearchHtml::render($rows);
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    if (!in_array($status, [401, 403, 422, 503], true)) {
        $status = 500;
    }
    http_response_code($status);
    echo match ($status) {
        401 => 'Session not authorized',
        403 => 'Invoice-before-payment access denied',
        422 => 'Invalid NIF/NIE search',
        default => 'Could not load inscription information',
    };
} finally {
    if (is_object($connection) && isset($connection->connexio)
        && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
    if (is_object($intranet)) {
        $_SESSION['intranet'] = serialize($intranet);
    }
}
