<?php


declare(strict_types=1);

// Punt d'entrada públic per a la cerca de cursos.
$intranetRoot = dirname(__DIR__, 3);

// Protecció comuna de la nova intranet.
require_once $intranetRoot . '/app/IntranetPublicBoundary.php';

IntranetPublicBoundary::enforce(__FILE__);

// Localitzem el controlador privat.
$privateFile = $intranetRoot
    . '/app/ajax/cursos/showMeContainerComunicateTancament.php';

// Comprovem que el controlador està disponible.
if (
    !is_dir($intranetRoot)
    || !is_file($privateFile)
    || is_link($privateFile)
    || !@chdir($intranetRoot)
) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}

// Executem el controlador privat.
require $privateFile;

?>
