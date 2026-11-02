<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// The WEB DB adapter reads environment configuration.
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Info.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('LlistatCursos.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
   $url_actual = $_GET['url'];
   $dispositiu = $_GET['dispositiu'];

   /* ########### BUSCAR INFO DE LA PÀGINA ########### */
   $id_url_actual = buscarPagina($url_actual);
   $url = new Url($id_url_actual);
   $info = new Info($url, $dispositiu);

   /* ########### OBTENIR CURSOS RELACIONATS ########### */
   $numero_cursos = $info->obtenirCursosRelacionats()->obtenirNumeroElements();
   $cnt = 0;

   /* ########### OBTENIR PACKS RELACIONATS ########### */
   $packsrel = $info->obtenirPacksRelacionats();
   if ( $packsrel != null ) $numero_packs_relacionats = $packsrel->obtenirNumeroElements();
   $cntPacks = 0;


   $mostrar = "<div class='prisma-course-details-1x'>";
   $mostrar .= $info->mostrarInfo();

   while ($cnt < $numero_cursos) {
      $curs = $info->obtenirCursRelacionat($cnt);
      $cnt++;
   }
   while ( $packsrel != null && $cntPacks < $numero_packs_relacionats) {
      $pack = $info->obtenirPackRelacionat($cntPacks);
      $cntPacks++;
   }
   $mostrar .= "</div>";

   /* ########### MOSTRAR CURSOS RELACIONATS ########### */
   $mostrarCursosRel = "";
   if ( $cnt > 0 ) {
      $mostrarCursosRel = "<div class='col-md-12'>
      <h2 class='h1'>Cursos que et poden interessar</h2>
      </div>".$info->mostrarCursosRelacionats()."</div>";
   }
   /* ########### MOSTRAR PACKS RELACIONATS ########### */
   $mostrarPacksRel = "";
   if ( $cntPacks > 0 ) {
      $mostrarPacksRel = "<div class='col-md-12'>
      <h2 class='h1'><em>Packs</em> que et poden interessar</h2>
      </div>".$info->mostrarPacksRelacionats()."</div>";
   }

   $mostrar .= "<div class='prisma-related-course-container mt-0 mt-md-4 separacio-peu'>";
   $mostrar .= "<div class='container'><div class='row'><div class='sticky-stopper'></div>";
   $mostrar .= $mostrarCursosRel.$mostrarPacksRel."</div></div></div>";

   echo $mostrar;
}
catch(Throwable $e) {
   // DEV-only diagnostics for the original failure; never expose SQL details
   // or a PHP stack trace in the public AJAX response.
   if (getenv('SIF_ENV') === 'development') {
      $message = preg_replace('/[\\x00-\\x1F\\x7F]+/', ' ', $e->getMessage());
      $source = basename(str_replace('\\\\', '/', $e->getFile()));
      $sqlState = $e instanceof mysqli_sql_exception ? $e->getSqlState() : '';
      error_log('WEB_COURSE_RENDER_FAILED ' . get_class($e)
         . ' code=' . (int) $e->getCode()
         . ' source=' . $source . ':' . (int) $e->getLine()
         . ($sqlState !== '' ? ' sqlstate=' . $sqlState : '')
         . ' detail=' . substr((string) $message, 0, 256));
   }
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else if ($e->getCode()==710)
      echo missatgeErrorCursNoDisponbile();
   else
      echo missatgeError($e->getCode());
}

?>
