<?php
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); http_response_code(405); exit;
}
header('Cache-Control: no-store');
include("../ConnexioBBDD_PreparedStatment.php");
include('../Text.php');
include('../Url.php');
include('../Numero.php');
include('../DescompteGrup.php');
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

try {
    $csrf = $_POST['csrf_token'] ?? null;
    $expected = $_SESSION['group_enrollment_csrf'] ?? null;
    if (!is_string($csrf) || !is_string($expected) || !hash_equals($expected, $csrf)) {
        http_response_code(403);
        throw new RuntimeException('CSRF de grup invalid');
    }
	$nom = $_POST['nom'];
	$cog = $_POST['cog'];
	$dni = $_POST['dni'];
	$tel = $_POST['tel'];
	$email = $_POST['email'];
	$adreca = $_POST['adreca'];
	$cp = $_POST['cp'];
	$poble = $_POST['poble'];
	$perfil = $_POST['perfil'];
	$titulacio = $_POST['titulacio'];
	$comentaris = $_POST['comentaris'];

	$descompteGrup = unserialize($_SESSION['descompteGrup'] ?? 'N;', ['allowed_classes' => true]);

	$mostrar = $descompteGrup->afegirDadesAlumne($nom, $cog, $dni, $tel,
	$email, $adreca, $cp, $poble, $perfil, $titulacio, $comentaris);

	$_SESSION['descompteGrup'] = serialize($descompteGrup);

	echo $mostrar;
}
catch(Throwable $e) {
	if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
