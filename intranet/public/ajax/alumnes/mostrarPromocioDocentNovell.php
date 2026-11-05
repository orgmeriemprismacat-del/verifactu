<?php
declare(strict_types=1);
// Public gateway: private SIF student controller, never legacy AJAX implementation.
$intranetRoot = dirname(__DIR__, 3);
require_once $intranetRoot . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$privateFile = $intranetRoot . '/app/ajax/alumnes/mostrarPromocioDocentNovell.php';
if (!is_file($privateFile) || is_link($privateFile) || !@chdir($intranetRoot)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $intranetRoot . '/app/ajax/alumnes/mostrarPromocioDocentNovell.php';
