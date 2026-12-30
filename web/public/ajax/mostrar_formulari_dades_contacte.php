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

    // The CSRF token was already checked by authorizePreview; do not
    // recreate a missing group from client fields or overwrite participant data.
    $groupState = Uc118GroupFormTransport::readDraft($_SESSION);
    if (!is_string($groupState) || $groupState === '') {
        http_response_code(409);
        header('X-Prisma-Group-Error: UC118_GROUP_SESSION_MISSING');
        exit('La sessió de la inscripció ha caducat. Torna al primer pas.');
    }
    try {
        $descompteGrup = @unserialize($groupState, ['allowed_classes' => true]);
    } catch (Throwable $restoreError) {
        $descompteGrup = null;
    }
    if (!$descompteGrup instanceof DescompteGrup) {
        http_response_code(409);
        header('X-Prisma-Group-Error: UC118_GROUP_SESSION_INVALID');
        exit('No es pot recuperar la sessió de la inscripció. Torna al primer pas.');
    }

	$mostrar = $descompteGrup->mostraFormulariDadesContacte($codi, $tipusInsc, $nomCentre,
					$nom, $cognoms, $dni, $telefon, $email, $adreca, $cp, $poblacio);

	Uc118GroupFormTransport::persistDraft(serialize($descompteGrup));

	echo $mostrar;
}
catch(Throwable $e) {
    if ($e->getMessage() === 'UC118_GROUP_SESSION_SAVE_FAILED') {
        http_response_code(503);
        header('X-Prisma-Group-Error: UC118_GROUP_SESSION_SAVE_FAILED');
        exit('No s’ha pogut conservar la sessió del grup.');
    }
	if ($e->getCode()==404)
      echo mostrarPagina404();
   else
      echo missatgeError($e->getCode());
}

?>
