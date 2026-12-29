<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


// The WEB DB adapter reads environment configuration.
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Video.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
   $mostrar = "";

   $connexio = new ConnexioBBDDSTMT('READ_ONLY');
   $connexio->connectarBD();

   $cnsParam = "SELECT VALOR FROM params WHERE TIPUS LIKE ? AND
               DATAI<=CURRENT_TIME AND (DATAF IS NULL OR CURRENT_TIME<=DATAF) ORDER BY VALOR DESC";
   $stmt = $connexio->prepare($cnsParam);
   $stmt->bind_param("s", $tipus);
   $tipus = "video-spot";
   $stmt->execute();
   $stmt->bind_result($idVideo);
   $stmt->store_result();
   if ($stmt->num_rows() > 0) {
     $stmt->fetch();
     $connexio->closeStmt();
     if ($idVideo!=null and $idVideo!='') {
        $video = new Video($idVideo);
        $mostrar = "<div class='container'><div class='row m-0'>";
        $mostrar .= $video->mostrarVideoInfo();
        $mostrar .= "</div></div>";
     }
   }
   $connexio->desconectarBD();

	echo $mostrar;
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}
?>
