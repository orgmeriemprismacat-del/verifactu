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
	// Autorització de lectura de l'apartat.
    IntranetSectionAccess::authorize($configOk, '/comunicats/aules-obertes/');
} catch (Throwable $e) {
    $status = match ($e->getCode()) {
        401 => 401,
        403 => 403,
        default => 503,
    };
    http_response_code($status);
    echo match ($status) {
        401 => 'La sessió no és vàlida.',
        403 => 'No tens permís per visualitzar aquest apartat.',
        default => 'No s’ha pogut comprovar l’accés a l’apartat.',
    };
    return;
}

// Guardem els valors serialitzats per poder restaurar la sessió si hi ha un error.
$serializedUser = $_SESSION['usuari'];
$serializedIntranet = $_SESSION['intranet'];

try {
	$_SESSION['usuari'] = unserialize($_SESSION['usuari']);
	$_SESSION['intranet'] = unserialize($_SESSION['intranet']);

	// Filtres que rep el contenidor des de la petició AJAX.
	$year 	= $_GET['any'];
	$month 	= $_GET['mes'];
	$hours 	= $_GET['hores'];
	$orderBy = $_GET['orderBy'];
	$asc		= $_GET['asc'];

	$mostrar = 	$_SESSION['intranet']->viewCourses_Comunicate_AulesObertes(
        $year,
    	$month,
        $hours,
        $orderBy,
        $asc
    );

	// Preparem els dos valors abans de desar-los de nou a la sessió.
	[$updatedUser, $updatedIntranet] = [
		 serialize($_SESSION['usuari']),
		 serialize($_SESSION['intranet']),
	];
}
catch(Exception $e) {
	echo missatgeError($e->getCode()); return;
}
finally {
	// Tant si funciona com si falla, la sessió queda en format serialitzat.
    $_SESSION['usuari'] = $updatedUser ?? $serializedUser;
    $_SESSION['intranet'] = $updatedIntranet ?? $serializedIntranet;
}

echo $mostrar;

?>
