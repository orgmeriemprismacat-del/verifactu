<?php
// Public HTTP gateway. The real page implementation stays outside DocumentRoot.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__);
if (!is_dir($intranetRoot) || !@chdir($intranetRoot)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $intranetRoot . '/app/pages/alumnes-genera-factura-abans-pagar.php';
