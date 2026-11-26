<?php
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$private = $root . '/app/pages/developer-assignar-factura-inscripcions.php';
if (!is_file($private) || is_link($private) || !chdir($root)) {
    http_response_code(503); exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $private;
