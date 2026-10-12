<?php
// The WEB DB adapter reads environment configuration.
include("../ConnexioBBDD_PreparedStatment.php");
include("../Slideshow.php");
include("../Text.php");
include("../Url.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");

try {
	$slideshow = new Slideshow();
	$mostrar = $slideshow->mostrarSlideShow();
	echo $mostrar;
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}
