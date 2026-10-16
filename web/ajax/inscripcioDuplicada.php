<?php
/**
 * UC-107: consulta orientativa per a la UI; no protegeix per si sola un INSERT.
 * Respon buit si no hi ha coincidència, "DUPLICATE" si n'hi ha.
 * Mai exposa l'ID intern de la matrícula ni autoritza el reintent.
 */
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($requestMethod, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    echo 'Error: mètode no permès';
    return;
}
$input = $requestMethod === 'POST' ? $_POST : $_GET;
foreach (['dni', 'any', 'edicio', 'codiCurs'] as $field) {
    if (!isset($input[$field]) || !is_scalar($input[$field]) || trim((string) $input[$field]) === '') {
        http_response_code(400);
        echo 'Error: dades de consulta incompletes';
        return;
    }
}

// Els camps de cerca han de respectar l'esquema de WEB abans d'obrir la BD.
// Criteri de duplicat JA ACORDAT a DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01:
// DNI + CURS + ANY + MES + INSC CURS IN ('0','1').
// Titularitat i permisos de consulta són controls separats.
if (!preg_match('/^[0-9]{4}$/D', trim((string) $input['any']))) {
    http_response_code(400);
    echo 'Error: format de consulta invàlid';
    return;
}
foreach (['dni' => 10, 'edicio' => 2, 'codiCurs' => 10] as $field => $limit) {
    $value = trim((string) $input[$field]);
    if (strlen($value) > $limit || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
        http_response_code(400);
        echo 'Error: format de consulta invàlid';
        return;
    }
}

include('../ConnexioBBDD_PreparedStatment.php');
include('../inc/buscarPaginaStmt.php');
include('../inc/missatgesError.php');
include('../Text.php');
include('../Numero.php');

try {
    $documentacio = new Text($input['dni']);
    $any = new Numero($input['any']);
    $edicio = new Text($input['edicio']);
    $codiCurs = new Text($input['codiCurs']);

    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();

    $documentacio->arreglarParaulaBD('text');
    $edicio->arreglarParaulaBD('text');
    $codiCurs->arreglarParaulaBD('text');

    // No seleccionar ID_INSC: als consumidors actuals només els importa
    // si el resultat és buit o no. No és una prova de titularitat.
    $sql = "SELECT 1 FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=? AND MES=? " .
        "AND (`INSC CURS`='1' OR `INSC CURS`='0') LIMIT 1";
    $stmt = $connexio->prepare($sql);
    if ($stmt === false) {
        throw new RuntimeException('UC107_PRECHECK_PREPARE_FAILED');
    }
    $doc = $documentacio->obtenirText();
    $codi = $codiCurs->obtenirText();
    $year = $any->obtenirNumero();
    $edition = $edicio->obtenirText();
    if (!$stmt->bind_param('ssds', $doc, $codi, $year, $edition)
        || !$stmt->execute() || !$stmt->store_result()) {
        throw new RuntimeException('UC107_PRECHECK_QUERY_FAILED');
    }
    // mysqli_stmt exposes num_rows as a PROPERTY, not num_rows().
    $isDuplicate = $stmt->num_rows > 0;
    $connexio->closeStmt();
    $connexio->desconectarBD();
    echo $isDuplicate ? 'DUPLICATE' : '';
} catch (Throwable $e) {
    error_log('UC107_PRECHECK_UNAVAILABLE ' . get_class($e));
    http_response_code(503);
    echo 'Error: comprovació temporalment no disponible';
}
