<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

header('Cache-Control: no-store');
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('DescompteGrup.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
	$hores = $_GET['hores'];
	$dispositiu = $_GET['dispositiu'];

	$descompteGrup = new DescompteGrup($dispositiu);
	$mostrar = $descompteGrup->mostraCursos($hores);

    // This catalog GET is read-only: never replace the in-progress group
    // persisted by mostrar_formulari_inscripcions_grup.php.

	echo $mostrar;
}
catch(Throwable $e) {
	if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
