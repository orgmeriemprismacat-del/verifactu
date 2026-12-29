<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


// The WEB DB adapter reads environment configuration.
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Curs.php');
include PrismaWebLayout::path('Pack.php');
include PrismaWebLayout::path('LlistatCursos.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
   $filtres = json_decode($_GET['filtres']);
   $idfrase = $_GET['idfrase'];
   $tipusParam = '';
   $frase = '';

   if ( explode('|', $filtres[0][0])[1] == '07' )
      $tipusParam = 'frase-nomenament-juliol';
   if ( explode('|', $filtres[0][0])[1] == '06' )
      $tipusParam = 'frase-nomenament-juliol-cursos-juny';


   if ( $tipusParam != '' || $idfrase != '') {
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      $cns="SELECT VALOR FROM params WHERE TIPUS=? AND
            DATAI<=CURRENT_TIME AND (DATAF IS NULL OR CURRENT_TIME<=DATAF) ";
      if ( $stmt = $connexio->prepare($cns) ) {
         $stmt->bind_param("s", $tipus);
         if ( $idfrase != '') {
            $tipus = $idfrase;
         	$stmt->execute();
         	$stmt->bind_result($valor);
            $stmt->fetch();
            $frase .= $valor;
         }
         if ( $tipusParam != '') {
            $tipus = $tipusParam;
         	$stmt->execute();
         	$stmt->bind_result($valor);
            $stmt->fetch();
            $frase .= $valor;

         }
      	$connexio->closeStmt();
      }
      $connexio->desconectarBD();
   }
   echo $frase;
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}
?>
