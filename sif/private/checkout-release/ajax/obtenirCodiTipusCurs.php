<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// Connection configuration is resolved by the WEB DB adapter.
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

/* Buscar la id a amigable a partir de la url obtinguda */
include PrismaWebLayout::path('inc/buscarPagina.php');

try {
	//Obtenir la url amigable de l'enllaç sencer
	$url_actual = $_GET['url'];
	$parts_link = explode('/',$url_actual);
	$nom_amigable = $parts_link[count($parts_link)-1];
	$url_consulta = "/cursos/".$nom_amigable;
	$id_url_consulta = buscarPagina($url_consulta);

	$connexio = new ConnexioBBDDSTMT('READ_ONLY');
	$connexio->connectarBD();

	$stmt = $connexio->prepare("SELECT CODI_CURS, TIPUS_CURS FROM informacio WHERE ID_AMIGABLE=? AND ESTAT = 1");
	$stmt->bind_param("i", $id_url_consulta);
	$stmt->execute();
	$codi_curs = null;
	$tipus_curs = null;
	$stmt->bind_result($codi_curs, $tipus_curs);
	$stmt->fetch();
	$connexio->closeStmt();
	$connexio->desconectarBD();

	echo $codi_curs."|".$tipus_curs;
}
catch(Exception $e) {
	echo "Url. Missatge: ". $e->getMessage();
}

?>
