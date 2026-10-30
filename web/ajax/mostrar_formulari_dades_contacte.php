<?php
require_once __DIR__ . '/../inc/Uc118GroupFormTransport.php';
$preview = Uc118GroupFormTransport::authorizePreview([
    'codi', 'tipusInsc', 'dispositiu', 'nomCentre', 'nom',
    'cognoms', 'dni', 'telefon', 'email', 'adreca', 'cp', 'poblacio'
]);
include("../ConnexioBBDD_PreparedStatment.php");
include('../Text.php');
include('../Url.php');
include('../Numero.php');
include('../DescompteGrup.php');
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");

try {
	$codi = $preview['codi'];
	$tipusInsc = $preview['tipusInsc'];
	$dispositiu = $preview['dispositiu'];
	$nomCentre = $preview['nomCentre'];
	$nom = $preview['nom'];
	$cognoms = $preview['cognoms'];
	$dni = $preview['dni'];
	$telefon = $preview['telefon'];
	$email = $preview['email'];
	$adreca = $preview['adreca'];
	$cp = $preview['cp'];
	$poblacio = $preview['poblacio'];

	$descompteGrup = unserialize($_SESSION['descompteGrup'] ?? 'N;', ['allowed_classes' => true]);

	if (!$descompteGrup instanceof DescompteGrup) {
        http_response_code(409);
        exit('Sessió de grup no disponible.');
    }

	// $descompteGrup = new DescompteGrup($dispositiu);
	$mostrar = $descompteGrup->mostraFormulariDadesContacte($codi, $tipusInsc, $nomCentre,
					$nom, $cognoms, $dni, $telefon, $email, $adreca, $cp, $poblacio);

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
