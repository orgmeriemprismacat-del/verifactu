<?php
header('Cache-Control: no-store');
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
include("../ConnexioBBDD_PreparedStatment.php");
include('../Text.php');
include('../Url.php');
include('../Numero.php');
include('../Edicio.php');
include('../DescompteGrup.php');
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");

try {
	$codi = $_GET['codi'];
	$numAlumnes = $_GET['numAlumnes'];
	$nomCentre = $_GET['nomCentre'];
	$nom = $_GET['nom'];
	$cognoms = $_GET['cognoms'];
	$dni = $_GET['dni'];
	$telefon = $_GET['telefon'];
	$email = $_GET['email'];
	$adreca = $_GET['adreca'];
	$cp = $_GET['cp'];
	$poblacio = $_GET['poblacio'];

	$dadesContacte[0] = [$nomCentre, $nom, $cognoms, $dni, $telefon, $email, $adreca, $cp, $poblacio];

	$descompteGrup = unserialize($_SESSION['descompteGrup'] ?? 'N;', ['allowed_classes' => true]);

	// $descompteGrup = new DescompteGrup($dispositiu);
	$mostrar = $descompteGrup->mostraFormulariDadesCursIGrup($codi, $numAlumnes, $dadesContacte);
    if (!isset($_SESSION['group_enrollment_csrf']) || !is_string($_SESSION['group_enrollment_csrf'])) {
        $_SESSION['group_enrollment_csrf'] = bin2hex(random_bytes(32));
    }
    $mostrar .= "<input type='hidden' id='grup-inscripcio-csrf' value='" .
        htmlspecialchars($_SESSION['group_enrollment_csrf'], ENT_QUOTES, 'UTF-8') . "'>";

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
