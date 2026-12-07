<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('InscripcioCursAfiliat.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
	$urlAct = $_GET['url'];
	$tipus = $_GET['tipus'];
	$dispositiu = $_GET['dispositiu'];
	$edicio = $_GET['edicio'];
	$any = $_GET['any'];

	$idUrlAct = buscarPagina($urlAct);
	$url = new Url($idUrlAct);

	$partsLink = explode('/',$url->obtenirLink());
	$nomAmig = $partsLink[count($partsLink)-1];

	if ($tipus==0) {
		$urlCons = '/cursos/'.$nomAmig;
		$idUrlCons = buscarPagina($urlCons);
		$inscripcio = new InscripcioCurs($idUrlCons, $tipus, $dispositiu, $edicio, $any);
	}
	$mostrar = $inscripcio->mostrar();

	echo $mostrar;
}
catch(Exception $e) {
	if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
