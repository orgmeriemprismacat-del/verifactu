<?php
declare(strict_types=1);
// Public fixed AJAX gateway; session, ACL, CSRF and writes remain private.
$root = dirname(__DIR__, 3);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$private = $root . '/app/ajax/facturacio/facturaManual.php';
if (!is_file($private) || is_link($private) || !@chdir($root)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $private;
