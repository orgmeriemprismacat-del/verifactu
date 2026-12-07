<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('BescanviaRegal.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
	$codiCurs = $_GET['codiCurs'];
	$modalitat = $_GET['modalitat'];
	$dispositiu = $_GET['dispositiu'];
	$midaPantalla = $_GET['midaPantalla'];
	if ($_GET['inici']==1) $inici=true;
	else $inici=false;

	$bescanvia = new BescanviaRegal($dispositiu);
	$mostrar = $bescanvia->mostrarFormulari($modalitat,$codiCurs,$inici,$midaPantalla);
	echo $mostrar;
}
catch(Exception $e) {
	if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
