<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// The WEB DB adapter reads environment configuration.
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('FiltresPacks.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
   $filtres = new Filtres();
   $mostrar="<h1 class='flex-1-0-auto'>Els nostres <em>packs</em></h2>";
   $mostrar.= $filtres->mostrarFiltresSuperiors();

   echo $mostrar;
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}
?>
