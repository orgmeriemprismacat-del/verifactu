<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || array_keys($_GET) !== ['dispositiu']
    || !in_array($_GET['dispositiu'], ['mobil', 'ordinador'], true)) {
    header('Allow: GET');
    http_response_code(405);
    exit('Sol·licitud de grup no disponible.');
}
require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
$groupPreviewCsrf = Uc118GroupFormTransport::issueToken();
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('DescompteGrup.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

// if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
// echo session_id();
try {

	$dispositiu = $_GET['dispositiu'];

	$descompteGrup = new DescompteGrup($dispositiu);
	$mostrar = $descompteGrup->retornarPaginaInicialDescompte();
    $mostrar .= "<input type='hidden' id='grup-form-preview-csrf' value='" .
        htmlspecialchars($groupPreviewCsrf, ENT_QUOTES, 'UTF-8') . "'>";

	// $_SESSION['descompteGrup'] = serialize($descompteGrup);

	// var_dump($_SESSION['descompteGrup']);

	echo $mostrar;
}
catch(Throwable $e) {
	if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
