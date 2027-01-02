<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// The WEB DB adapter reads environment configuration.
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Slideshow.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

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
catch (Throwable $e) {
   error_log('WEB_SLIDESHOW_FAILED: ' . get_class($e));
   http_response_code(503);
   echo '<p role="status">No s’ha pogut carregar el carrusel.</p>';
}
