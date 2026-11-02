<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// The WEB DB adapter reads environment configuration.
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('CarousselPerfils.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
	$midaPantalla = $_GET['midaPantalla'];
	$dispositiu = $_GET['dispositiu'];
   $midaMin4=$_GET['limitPantallaTablet'];
   $midaMin2=$_GET['limitPantallaMovil'];

	$id = 'carouselPerfiles';
	$titol = "Perfils professionals";
	$ariaLabelGeneral = "Cursos que acrediten perfils professionals";
	$ariaLabelUnic = "Curs que acredita un perfil professional";
	$caroussel = new CarousselPerfils($dispositiu);
	$caroussel->setinfo($id, $titol, $ariaLabelGeneral, $ariaLabelUnic);
	$mostrar .= "<div class='container'>";
	$mostrar .= $caroussel->vista($midaPantalla, $midaMin4, $midaMin2);
	$mostrar .= "</div>";

	echo $mostrar;
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}
