<?php
declare(strict_types=1);
// Fixed public gateway; no original legacy/controller write routes exposed.
$intranetRoot = dirname(__DIR__);
require_once $intranetRoot . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$privateFile = $intranetRoot . '/app/pages/curs-mostrar-curs.php';
if (!is_file($privateFile) || is_link($privateFile) || !@chdir($intranetRoot)) {
    http_response_code(503); exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $privateFile;
