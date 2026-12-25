<?php

require_once __DIR__ . '/../../ConnexioIntranet.php';
require_once __DIR__ . '/../../ConnexioWeb.php';
require_once __DIR__ . '/../../Text.php';
require_once __DIR__ . '/../../Usuari.php';
require_once __DIR__ . '/../../Intranet.php';
require_once __DIR__ . '/../../inc/missatgesError.php';

// Aquest fitxer revalida la sessió, actualitza els rols i defineix $configOk.
require_once __DIR__ . '/../../inc/comprovarSessio.php';
require_once __DIR__ . '/../../IntranetSectionAccess.php';

// La ruta identifica la fila d'apartats. El permís per defecte és de lectura.
try {
	// Autorització per registrar el comunicat
    $user = IntranetSectionAccess::authorize($configOk, '/comunicats/a-punt-comencar/', IntranetSectionAccess::WRITE);
} catch (Throwable $e) {
    $status = match ($e->getCode()) {
        401 => 401,
        403 => 403,
        default => 503,
    };
    http_response_code($status);
    echo match ($status) {
        401 => 'La sessió no és vàlida.',
        403 => 'No tens permís per registrar aquest comunicat.',
        default => 'No s’ha pogut comprovar l’accés a l’apartat.',
    };
    return;
}

// Rebuild the legacy view from the current authenticated principal and fixed ACL route.
try {
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl('/comunicats/a-punt-comencar/');

	// Filtres que rep el contenidor des de la petició AJAX.

	$idCurs 	= $_POST['idCurs'];
	$aula 	= $_POST['aula'];

	$mostrar = 	$intranet->insertComunicate_PuntComencar($idCurs, $aula);
    echo $mostrar;
} catch (Exception $e) {
    echo missatgeError($e->getCode());
}
