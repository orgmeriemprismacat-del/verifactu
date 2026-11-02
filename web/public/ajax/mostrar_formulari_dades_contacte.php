<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
$preview = Uc118GroupFormTransport::authorizePreview([
    'codi', 'tipusInsc', 'dispositiu', 'nomCentre', 'nom',
    'cognoms', 'dni', 'telefon', 'email', 'adreca', 'cp', 'poblacio'
]);
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('DescompteGrup.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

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
