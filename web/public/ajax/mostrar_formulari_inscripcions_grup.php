<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
$preview = Uc118GroupFormTransport::authorizePreview(['codi', 'tipusInsc']);
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Edicio.php');
include PrismaWebLayout::path('DescompteGrup.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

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
