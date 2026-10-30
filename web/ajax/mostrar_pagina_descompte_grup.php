<?php
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || array_keys($_GET) !== ['dispositiu']
    || !in_array($_GET['dispositiu'], ['mobil', 'ordinador'], true)) {
    header('Allow: GET');
    http_response_code(405);
    exit('Sol·licitud de grup no disponible.');
}
require_once __DIR__ . '/../inc/Uc118GroupFormTransport.php';
$groupPreviewCsrf = Uc118GroupFormTransport::issueToken();
include("../ConnexioBBDD_PreparedStatment.php");
include('../Text.php');
include('../Url.php');
include('../Numero.php');
include('../DescompteGrup.php');
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");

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
