<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = $requestMethod === 'POST' ? $_POST : $_GET;
$doc = $input['doc'] ?? '';
$curs = $input['curs'] ?? '';

header('Cache-Control: no-store');
if (!is_string($doc) || !is_string($curs) || trim($doc) === '' || trim($curs) === '') {
    http_response_code(400);
    echo 'Error: dades de consulta incorrectes.';
    return;
}

// Old clients can only match unambiguous, unclassified legacy history.
// A partial or invalid classification must not fall back to the legacy path.
$historyNumber = strtoupper(trim($doc));
$historyType = null;
$historyIssuer = null;
if (array_key_exists('tipus_document', $input) || array_key_exists('pais_emissor_document', $input)) {
    require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');
    try {
        $identity = Uc087StudentDocument::fromRequest([
            'dni' => $doc,
            'tipus_document' => $input['tipus_document'] ?? null,
            'pais_emissor_document' => $input['pais_emissor_document'] ?? null,
        ]);
    } catch (InvalidArgumentException $invalidDocument) {
        http_response_code(400);
        echo 'Error: document identificatiu incorrecte.';
        return;
    }
    $historyNumber = $identity['number'];
    $historyType = $identity['type'];
    $historyIssuer = $identity['country'];
}

// UC-087/020: same typed history and REGAL reconciliation predicate as USOC.
// Keep the original completed-course criterion GENERAT=1, not AP eligibility.
$mostrar = '';
$connexio = null;
$connected = false;
$stmt = null;
try {
    $connexio = new ConnexioBBDDSTMT('READ_ONLY');
    $connexio->connectarBD();
    $connected = true;
    try {
        $cnsInsc = "SELECT i.ANY, i.MES FROM inscripcions i WHERE i.CURS=? AND i.GENERAT=1 AND BINARY UPPER(TRIM(i.DNI)) = BINARY ?
        AND (
            (BINARY i.TIPUS_DOCUMENT = BINARY ? AND BINARY i.PAIS_EMISSOR_DOCUMENT = BINARY ?)
            OR (i.TIPUS_DOCUMENT IS NULL AND i.PAIS_EMISSOR_DOCUMENT IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM inscripcions uc087_other
                    WHERE BINARY UPPER(TRIM(uc087_other.DNI)) = BINARY UPPER(TRIM(i.DNI))
                      AND NOT (uc087_other.TIPUS_DOCUMENT IS NULL AND uc087_other.PAIS_EMISSOR_DOCUMENT IS NULL)
                      AND NOT (BINARY uc087_other.TIPUS_DOCUMENT <=> BINARY ?
                               AND BINARY uc087_other.PAIS_EMISSOR_DOCUMENT <=> BINARY ?)
                ))
        ) AND (NOT (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R' OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R' OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%') OR (
            i.A_PAGAR = 0 AND
            (SELECT COUNT(*) = 1 AND COALESCE(SUM(CASE WHEN g.USAT = i.ID
                 AND g.FACT_REL <=> i.FACTURA_RELACIONADA THEN 1 ELSE 0 END), 0) = 1
             FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions)
        ))";
        $stmt = $connexio->prepare($cnsInsc);
        if (!$stmt
            || !$stmt->bind_param("ssssss", $curs, $historyNumber, $historyType, $historyIssuer, $historyType, $historyIssuer)
            || !$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('ACADEMIC_HISTORY_QUERY_FAILED', 503);
        }
        if ($stmt->num_rows > 0) {
            if (!$stmt->bind_result($any, $mes) || $stmt->fetch() !== true) {
                throw new RuntimeException('ACADEMIC_HISTORY_QUERY_FAILED', 503);
            }
            $connexio->closeStmt();
            $stmt = null;

            $cnsTitol = "SELECT NOM_CURS FROM curs WHERE CURS=? AND ANY=? AND MES=?";
            $stmt = $connexio->prepare($cnsTitol);
            if (!$stmt || !$stmt->bind_param("sds", $curs, $any, $mes)
                || !$stmt->execute() || !$stmt->bind_result($titol)
                || $stmt->fetch() !== true) {
                throw new RuntimeException('ACADEMIC_HISTORY_TITLE_QUERY_FAILED', 503);
            }
            $objMes = new Text($mes);
            $mostrar = $titol . "|" . $any . "|" . $objMes->obtenirMesLlarg();
        }
    } finally {
        try {
            if ($stmt !== null && $stmt !== false) {
                $connexio->closeStmt();
            }
        } finally {
            if ($connected) {
                $connexio->desconectarBD();
            }
        }
    }
    echo $mostrar;
} catch (Throwable $error) {
    // Never represent infrastructure failure as a legitimate history miss.
    http_response_code(503);
    echo 'Error: no s\'ha pogut consultar l\'historial acadèmic.';
}
