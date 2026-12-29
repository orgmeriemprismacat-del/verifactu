<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Numero.php');

try {
	$idPreu = $_GET['idPreu'];

	$connexio = new ConnexioBBDDSTMT('READ_ONLY');
	$connexio->connectarBD();

	$cnsPreu = "SELECT IMPORT FROM preu WHERE ID=? AND DATAI<=CURRENT_TIME AND
					(CURRENT_TIME<=DATAF OR DATAF IS NULL)";

   if ( $stmt = $connexio->prepare($cnsPreu) ) {
	   $stmt->bind_param("d", $idPreu);
	   $stmt->execute();
		$stmt->store_result();
		if ($stmt->num_rows() > 0) {
		   $stmt->bind_result($import);
		   $stmt->fetch();
			$objImp = new Numero($import);
			$importFormatCorrecte = $objImp->mostrarNumeroDecimalsSense0();
		}
		$connexio->closeStmt();
	}
	else {
		throw new Exception('',2905);
	}

	echo $importFormatCorrecte;
	$connexio->desconectarBD();
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
