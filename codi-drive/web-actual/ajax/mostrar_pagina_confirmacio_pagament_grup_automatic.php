<?php

include("../ConnexioBBDD_PreparedStatment.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
include("../Text.php");
include("../Numero.php");
include("../Edicio.php");
include("../PagamentGrupAutomatic.php");
require_once __DIR__ . '/../inc/PackConfirmationToken.php';
require_once __DIR__ . '/../inc/GroupedPaymentAccessToken.php';

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    $groupedToken = trim((string) ($_COOKIE['grouped_confirmation_access'] ?? ''));
    if ($groupedToken !== '') {
        if (strlen($groupedToken) > 2048) {
            http_response_code(400);
            echo missatgeError('1501');
            return;
        }

        $connexio = new ConnexioBBDDSTMT();
        $connexio->connectarBD();

        $cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                        AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
        $stmt = $connexio->prepare($cnsParam);
        $stmt->bind_param("s", $tipusParam);
        $tipusParam = 'keyEncriptar';
        $stmt->execute();
        $stmt->bind_result($keyEncr);
        $stmt->fetch();
        $connexio->closeStmt();

        try {
            $groupedIdPag = GroupedPaymentAccessToken::decode($groupedToken, $keyEncr);
        } catch (Throwable $tokenException) {
            $connexio->desconectarBD();
            http_response_code(400);
            echo missatgeError('1501');
            return;
        }

        $pagament = new PagamentGrupAutomatic($groupedIdPag);
        $mostrar = $pagament->mostrarPaginaConfirmacio();
        $connexio->desconectarBD();
        echo $mostrar;
        return;
    }

    $encr = trim((string) ($_COOKIE['uc015_pack_confirmation'] ?? ''));
    if ($encr === '' || strlen($encr) > 2048) {
        http_response_code(400);
        echo missatgeError('1501');
        return;
    }

    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();

    $cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                    AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
    $stmt = $connexio->prepare($cnsParam);
    $stmt->bind_param("s", $tipusParam);
    $tipusParam = 'keyEncriptar';
    $stmt->execute();
    $stmt->bind_result($keyEncr);
    $stmt->fetch();
    $connexio->closeStmt();

    try {
        // UC-015: el token v2 autentica IV + ciphertext abans de desxifrar.
        $original_idInsc = PackConfirmationToken::decode($encr, $keyEncr);
    } catch (Throwable $tokenException) {
        $connexio->desconectarBD();
        http_response_code(400);
        echo missatgeError('1501');
        return;
    }

    // PackConfirmationToken conté ID_INSC, mentre PagamentGrupAutomatic
    // treballa sempre amb IDPAG. Resoldre explícitament la frontera abans
    // de construir el model evita dependre d'excepcions laterals.
    $cnsInsc = "SELECT IDPAG
                FROM inscripcions
                WHERE ID=? AND TIPUS_INSC='P'
                LIMIT 2";
    $stmt = $connexio->prepare($cnsInsc);
    if (!$stmt) {
        throw new RuntimeException('PACK_CONFIRMATION_LOOKUP_FAILED', 1501);
    }
    $stmt->bind_param("d", $original_idInsc);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows() !== 1) {
        $connexio->closeStmt();
        $connexio->desconectarBD();
        http_response_code(400);
        echo missatgeError('1501');
        return;
    }

    $stmt->bind_result($packIdPag);
    $stmt->fetch();
    $connexio->closeStmt();

    if (!is_numeric($packIdPag) || (int) $packIdPag <= 0) {
        $connexio->desconectarBD();
        http_response_code(400);
        echo missatgeError('1501');
        return;
    }

    $pagament = new PagamentGrupAutomatic((int) $packIdPag);
    $mostrar = $pagament->mostrarPaginaConfirmacio();

    $connexio->desconectarBD();
    echo $mostrar;
}
catch(Throwable $e) {
    if (isset($connexio)) {
        try {
            $connexio->desconectarBD();
        }
        catch (Throwable $disconnectException) {
            // No ocultar l'error funcional original.
        }
    }

    if ((int) $e->getCode() === 404) {
        echo mostrarPagina404();
    }
    else {
        $code = (int) $e->getCode();
        echo missatgeError($code > 0 ? $code : 1501);
    }
}

?>
