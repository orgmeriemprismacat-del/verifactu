<?php
declare(strict_types=1);
$root = dirname(__DIR__, 3);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$target = $root . '/app/ajax/dades/comprovarNombreAlumnes.php';
if (!is_file($target) || is_link($target)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $target;
