<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
	$codiCurs = $_GET['codiCurs'];

	$connexio = new ConnexioBBDDSTMT('READ_ONLY');
	$connexio->connectarBD();

	$cnsIdPreu = "SELECT ID_PREU FROM info_taller WHERE
	 	CODI_CURS LIKE ? AND ESTAT=1 AND DATAI >= CURRENT_DATE";
	$stmtIdPreu=$connexio->prepare($cnsIdPreu);
	$stmtIdPreu->bind_param("s", $codiCurs);
	$stmtIdPreu->execute();
	$stmtIdPreu->store_result();
	if ( $stmtIdPreu->num_rows() > 0 ) {
		$stmtIdPreu->bind_result($idPreu);
		$stmtIdPreu->fetch();
		$connexio->closeStmt();
	}

	echo $idPreu;

	$connexio->desconectarBD();
}
catch(Exception $e) {
if ($e->getCode()==404)
	echo mostrarPagina404();
else
	echo missatgeError($e->getCode());
}

?>
