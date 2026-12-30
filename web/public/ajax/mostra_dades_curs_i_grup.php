<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
$preview = Uc118GroupFormTransport::authorizePreview([
    'codi', 'numAlumnes', 'tipusInsc', 'nomCentre', 'nom', 'cognoms',
    'dni', 'tipus_document', 'pais_emissor_document',
    'telefon', 'email', 'adreca', 'cp', 'poblacio'
]);
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Edicio.php');
include PrismaWebLayout::path('DescompteGrup.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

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

    require_once PrismaWebLayout::path('inc/Uc118GroupContactDocument.php');
    $contactIdentity = Uc118GroupContactDocument::fromRequest(
        $preview['tipusInsc'], $dni,
        $preview['tipus_document'], $preview['pais_emissor_document']
    );
    // Preserve the nine legacy positions; append typed provenance only.
    // Contact identity is not inferred as payer or invoice recipient.
    $dadesContacte[0] = [
        $nomCentre, $nom, $cognoms, $contactIdentity['number'], $telefon,
        $email, $adreca, $cp, $poblacio,
        $contactIdentity['type'], $contactIdentity['country']
    ];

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

	$mostrar = $descompteGrup->mostraFormulariDadesCursIGrup($codi, $numAlumnes, $dadesContacte);
    // The token was already issued in step 1 and verified for this POST.
    $mostrar .= "<input type='hidden' id='grup-inscripcio-csrf' value='" .
        htmlspecialchars($_SESSION['group_enrollment_csrf'], ENT_QUOTES, 'UTF-8') . "'>";

	Uc118GroupFormTransport::persistDraft(serialize($descompteGrup));

	echo $mostrar;
}
catch (InvalidArgumentException $e) {
    // Never serialize a guessed document to the enrollment session.
    http_response_code(422);
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Prisma-Group-Error: UC118_CONTACT_DOCUMENT_INVALID');
    echo 'Revisa el tipus, el número i el país emissor del document de contacte.';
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
