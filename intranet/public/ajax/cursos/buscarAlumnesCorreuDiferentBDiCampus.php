<?php

declare(strict_types=1);

// Punt d'entrada públic per a l'ordenació dels cursos.
$intranetRoot = dirname(__DIR__, 3);

require_once $intranetRoot . '/app/IntranetPublicBoundary.php';

IntranetPublicBoundary::enforce(__FILE__);

// Localitzem el controlador privat.
$privateFile = $intranetRoot
    . '/app/ajax/cursos/buscarAlumnesCorreuDiferentBDiCampus.php';

if (
    !is_dir($intranetRoot)
    || !is_file($privateFile)
    || is_link($privateFile)
    || !@chdir($intranetRoot)
) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}

require $privateFile;


?>
