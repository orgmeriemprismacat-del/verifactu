<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

// The shared read-only summary is the ONLY renderer for scoped DEV
// requests (catalog, CDD, professional profiles and tastets).
// Older callers on the homepage passed "dispositiu=ordinador" to the legacy
// Curs::crearTastet() path; profile requests do not, so accidentally taking
// that path returned an empty HTTP 200 instead of a modal.
//
// Route a typed scope from a development environment to the common provider
// even if the virtual-host header is misconfigured. Its own assertAllowed()
// still requires SIF_ENV=development, the exact WEB-DEV host and scope flag.
// Production and PRE requests keep their original legacy behavior.
$scope = $_GET['scope'] ?? null;
$devScopedRequest = getenv('SIF_ENV') === 'development'
    && is_string($scope)
    && in_array($scope, ['catalog', 'cdd', 'profile', 'tastet'], true);
$webDevHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === 'web-dev.prisma.cat';
if ($webDevHost || $devScopedRequest) {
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
