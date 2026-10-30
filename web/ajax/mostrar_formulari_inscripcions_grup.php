<?php
require_once __DIR__ . '/../inc/Uc118GroupFormTransport.php';
$preview = Uc118GroupFormTransport::authorizePreview(['codi', 'tipusInsc']);
include("../ConnexioBBDD_PreparedStatment.php");
include('../Text.php');
include('../Url.php');
include('../Numero.php');
include('../Edicio.php');
include('../DescompteGrup.php');
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");

try {
    $codi = $preview['codi'];
    $tipusInsc = $preview['tipusInsc'];

	$descompteGrup = new DescompteGrup('ordinador');
	$mostrar = $descompteGrup->mostraFormulariInscripcionsGrup($codi, $tipusInsc);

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
