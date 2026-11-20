<?php
// Canonical old apartats.URL, with new private controller; no legacy mail mutation.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__);
require_once $intranetRoot . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$privateFile = $intranetRoot . '/app/pages/avisos-cursos-pendents.php';
if (!is_file($privateFile) || is_link($privateFile) || !@chdir($intranetRoot)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $privateFile;
