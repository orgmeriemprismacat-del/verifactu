<?php
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow, noarchive');
require_once __DIR__ . '/../inc/PayBrowserAccess.php';
require_once __DIR__ . '/../inc/Uc107ConfirmationTokenV2.php';

include("../ConnexioBBDD_PreparedStatment.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
include("../Text.php");
include("../Numero.php");
include("../PagamentTallerAutomatic.php");

try {
	$encr = PayBrowserAccess::token('mostrar_confirmacio_taller_automatic.php');

	$connexio = new ConnexioBBDDSTMT();
	$connexio->connectarBD();

	$cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
					AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
	$stmt=$connexio->prepare($cnsParam);
	$stmt->bind_param("s", $tipusParam);
	$tipusParam = 'keyEncriptar';
	$stmt->execute();
	$stmt->bind_result($keyEncr);
	$stmt->fetch();
	$connexio->closeStmt();

	$mostrar = '';
	// Autenticar abans de desxifrar: rebutjar base64, MAC i ID invalids.
	$original_id = Uc107ConfirmationTokenV2::decode($encr, (string) $keyEncr, 'TALLER');
if ($original_id > 0) {
		$cnsInsc = "SELECT IDPAG FROM inscripcions WHERE ID=?";
		$stmt=$connexio->prepare($cnsInsc);
		$stmt->bind_param("i", $original_id);
		$stmt->execute();
		$stmt->store_result();
		if ( $stmt->num_rows > 0 ) {
			$stmt->bind_result($idPag);
			$stmt->fetch();
			$pagamentInscripcio= new PagamentTallerAutomatic($idPag);
			$mostrar = $pagamentInscripcio->mostrarPaginaConfirmacio();
		}
		$connexio->closeStmt();
   }
	else {
		$mostrar = missatgeError('1401');
	}

	$connexio->desconectarBD();

	echo $mostrar;
}
catch(Throwable $e) {
    // V1 CBC tokens cannot authenticate their IV: deny rather than reveal a
    // different enrollment selected by a modified IV. No token or ID is logged.
    $status = (int) $e->getCode();
    http_response_code($status === 404 ? 404 : ($status === 400 ? 400 : 503));
    if (isset($connexio) && is_object($connexio)) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
    if ($e->getCode() === 404) echo mostrarPagina404();
    else echo missatgeError('1401');
}

?>
