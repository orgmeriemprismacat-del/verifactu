<?php
header('Cache-Control: no-store');
include("../ConnexioBBDD_PreparedStatment.php");
include('../Text.php');
include('../Url.php');
include('../DescompteGrup.php');
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

try {
	$hores = $_GET['hores'];
	$dispositiu = $_GET['dispositiu'];

	$descompteGrup = new DescompteGrup($dispositiu);
	$mostrar = $descompteGrup->mostraCursos($hores);

	$_SESSION['descompteGrup'] = serialize($descompteGrup);

	echo $mostrar;
}
catch(Throwable $e) {
	if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
