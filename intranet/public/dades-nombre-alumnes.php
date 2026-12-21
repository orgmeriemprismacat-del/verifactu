<?php
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$target = $root . '/app/pages/dades-nombre-alumnes.php';
if (!is_file($target) || is_link($target)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $target;
