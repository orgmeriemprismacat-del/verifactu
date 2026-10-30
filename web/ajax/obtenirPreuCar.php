<?php

// Validate before loading connection code or issuing any SQL. The GET
// contract is a canonical, positive decimal integer price identifier.
$idPreuRaw = $_GET['idPreu'] ?? null;
$idPreuValidat = is_string($idPreuRaw)
	&& preg_match('/^[1-9][0-9]*$/D', $idPreuRaw) === 1
	? filter_var($idPreuRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
	: false;
if ($idPreuValidat === false) {
	http_response_code(400);
	header('Content-Type: text/plain; charset=UTF-8');
	echo 'Identificador de preu no vàlid.';
	return;
}
$idPreu = $idPreuValidat;

include("../ConnexioBBDD_PreparedStatment.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
include("../Numero.php");

try {
	$connexio = new ConnexioBBDDSTMT();
	$connexio->connectarBD();
	$cnsPreu = "SELECT IMPORT FROM preu WHERE ID=? AND DATAI<=CURRENT_TIME AND
					(CURRENT_TIME<=DATAF OR DATAF IS NULL)";
   $stmtPreu = $connexio->prepare($cnsPreu);
   $stmtPreu->bind_param("i", $idPreu);
   $stmtPreu->execute();
   $stmtPreu->bind_result($import);
   $stmtPreu->fetch();
	$connexio->closeStmt();
	if ($import=='' or $import==null)
		throw new Exception('',1302);
	else {
		$objImport = new Numero($import);
		$preuFormatCorrecte = $objImport->mostrarNumeroDecimalsSense0();
		echo $preuFormatCorrecte;
	}
	$connexio->desconectarBD();
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
