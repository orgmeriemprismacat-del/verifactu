<?php
// Fixed public gateway: edits only academic observations, never emails.
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$privateFile = $root . '/app/ajax/avisos-cursos-pendents-observacions.php';
if (!is_file($privateFile) || is_link($privateFile) || !@chdir($root)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $privateFile;
