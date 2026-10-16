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


$root = dirname(__DIR__, 2);
chdir($root);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

ob_start();
require_once $root . '/inc/comprovarSessio.php';
ob_end_clean();

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'], $_SESSION['intranet'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Session not authorized']);
    return;
}

// The legacy session stores serialized Intranet instances; load their class
// definitions before decoding the legacy session in this AJAX request.
require_once $root . '/Date.php';
require_once $root . '/Intranet.php';
require_once $root . '/SifUc004SessionContext.php';
require_once $root . '/SifInvoiceBeforePaymentAccess.php';

$user = null;
$intranet = null;
$connection = null;

try {
    [$user, $intranet] = SifUc004SessionContext::decode($_SESSION);

    if (!is_object($user) || !is_object($intranet)) {
        throw new RuntimeException('Invalid authenticated session', 401);
    }

    SifInvoiceBeforePaymentAccess::resolve($user, $intranet);

    $connection = new ConnexioIntranet();
    $connection->connectarBD();

    $stmt = $connection->prepare(
        'SELECT DISTINCT e.ID, e.RAO, e.CIF
         FROM entitats AS e
         INNER JOIN entitats_resp AS r ON r.ID_RESP = e.ID_RESP
         WHERE r.DATAI <= CURRENT_TIMESTAMP
           AND (r.DATAF IS NULL OR r.DATAF >= CURRENT_TIMESTAMP)
         ORDER BY e.RAO, e.ID'
    );

    if (!$stmt) {
        throw new RuntimeException('Could not prepare billing entity query');
    }

    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($id, $name, $nif);

    $entities = [];
    while ($stmt->fetch()) {
        $entityId = (int) $id;
        $entityName = trim((string) $name);
        $entityNif = trim((string) $nif);

        // UC-087: the selection must not hide an otherwise authorized entity
        // whose historical CIF can be declared explicitly for THIS invoice.
        // The SIF issuer still rejects missing fiscal ID without signed
        // billing_document and a new accepted preview.
        if ($entityId <= 0 || $entityName === '') {
            continue;
        }

        $entities[] = [
            'id' => $entityId,
            'name' => $entityName,
            'nif' => $entityNif,
            'label' => $entityName . ' · '
                . ($entityNif === '' ? 'CIF pendent de confirmar' : $entityNif),
        ];
    }

    $connection->closeStmt();

    echo json_encode([
        'ok' => true,
        'entities' => $entities,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    if ($status < 400 || $status > 599) {
        $status = 500;
    }

    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status === 403 ? 'Invoice-before-payment access denied' : 'Could not load billing entities',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if (is_object($connection) && isset($connection->connexio) && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
    // Never reserialize legacy INTRANET strings with incomplete cached classes.
    if ($intranet instanceof Intranet && !is_string($_SESSION['intranet'] ?? null)) {
        $_SESSION['intranet'] = serialize($intranet);
    }
}
