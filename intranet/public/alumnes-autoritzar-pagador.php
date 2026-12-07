<?php
declare(strict_types=1);
// UC-1764 fixed public gateway. Private implementation keeps session/role/CSRF.
$root = dirname(__DIR__);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$private = $root . '/app/pages/alumnes-autoritzar-pagador.php';
if (!is_file($private) || !is_readable($private) || is_link($private) || !@chdir($root)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $private;
