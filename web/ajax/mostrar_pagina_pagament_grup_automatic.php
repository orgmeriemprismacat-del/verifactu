<?php
require_once __DIR__ . '/../inc/PayBrowserAccess.php';
require_once __DIR__ . '/../inc/LegacyPaymentToken.php';

include("../ConnexioBBDD_PreparedStatment.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
include("../Text.php");
include("../Numero.php");
include("../Edicio.php");
include("../PagamentGrupAutomatic.php");

try {
	$encr = PayBrowserAccess::token('mostrar_pagina_pagament_grup_automatic.php');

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
	$original_idInsc = LegacyPaymentToken::decode($encr, (string) $keyEncr);
if ($original_idInsc > 0) {
		$pagament = new PagamentGrupAutomatic($original_idInsc);
		$mostrar = $pagament->mostrar();
   }
	else {
		$mostrar = missatgeError('1501');
	}

	$connexio->desconectarBD();

	echo $mostrar;
}
catch(Throwable $e) {
    if (isset($connexio) && is_object($connexio)) {
        try { $connexio->desconectarBD(); } catch (Throwable $ignored) {}
    }
    if ($e->getCode() === 404) echo mostrarPagina404();
    else echo missatgeError('1501');
}

?>
