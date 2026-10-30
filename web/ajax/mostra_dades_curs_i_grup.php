<?php
require_once __DIR__ . '/../inc/Uc118GroupFormTransport.php';
$preview = Uc118GroupFormTransport::authorizePreview([
    'codi', 'numAlumnes', 'nomCentre', 'nom', 'cognoms',
    'dni', 'telefon', 'email', 'adreca', 'cp', 'poblacio'
]);
include("../ConnexioBBDD_PreparedStatment.php");
include('../Text.php');
include('../Url.php');
include('../Numero.php');
include('../Edicio.php');
include('../DescompteGrup.php');
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");

try {
	$codi = $preview['codi'];
	$numAlumnes = $preview['numAlumnes'];
	$nomCentre = $preview['nomCentre'];
	$nom = $preview['nom'];
	$cognoms = $preview['cognoms'];
	$dni = $preview['dni'];
	$telefon = $preview['telefon'];
	$email = $preview['email'];
	$adreca = $preview['adreca'];
	$cp = $preview['cp'];
	$poblacio = $preview['poblacio'];

	$dadesContacte[0] = [$nomCentre, $nom, $cognoms, $dni, $telefon, $email, $adreca, $cp, $poblacio];

	$descompteGrup = unserialize($_SESSION['descompteGrup'] ?? 'N;', ['allowed_classes' => true]);

	if (!$descompteGrup instanceof DescompteGrup) {
        http_response_code(409);
        exit('Sessió de grup no disponible.');
    }

	// $descompteGrup = new DescompteGrup($dispositiu);
	$mostrar = $descompteGrup->mostraFormulariDadesCursIGrup($codi, $numAlumnes, $dadesContacte);
    // The token was already issued in step 1 and verified for this POST.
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
