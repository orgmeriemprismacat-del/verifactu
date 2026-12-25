<?php
declare(strict_types=1);
// Public fixed page gateway; all invoice and directory access lives in app/.
$root = dirname(__DIR__);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$private = $root . '/app/pages/facturacio-crear-factura-manual.php';
if (!is_file($private) || !is_readable($private) || is_link($private) || !@chdir($root)) {
    error_log('INTRA_MANUAL_PAGE stage=PRIVATE_PAGE_GATEWAY http=503');
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $private;
