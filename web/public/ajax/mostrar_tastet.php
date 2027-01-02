<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// Every explicit scope uses the validated reader, including malformed scopes.
// Untyped legacy HOME requests remain compatible on PRE/PROD.
$webDevHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === 'web-dev.prisma.cat';
if ($webDevHost || array_key_exists('scope', $_GET)) {
    // Lets us confirm from the Network tab that the correct FTP file runs.
    header('X-Prisma-Summary-Dispatch: shared');
    require_once PrismaWebLayout::path('inc/PublicPrismaSummary.php');
    PublicPrismaSummary::respondHtml();
}



// Connection configuration is resolved by the WEB DB adapter.
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Curs.php');
include PrismaWebLayout::path('Pack.php');

include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
   $dispositiu = $_GET['dispositiu'];
   $codiCurs = $_GET['codi'];$tipus = $_GET['tipus'];
   $tipus = $_GET['tipus'];

   if ( $tipus == 0 ) {
   	$curs = new Curs($codiCurs, $dispositiu);
   	$list = $curs->crearTastet();
   }
   else if  ( $tipus == 1 ) {
      $curs = new Pack($codiCurs, $dispositiu);
      $list = $curs->crearTastet();
   }

	echo $list;
}
catch (Throwable $e) {
    error_log(
        $e->getMessage().
        ' a '.$e->getFile().
        ':'.$e->getLine()
    );

    echo "ERROR: ".$e->getMessage();
}
catch(Exception $e) {
   if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}
?>
