<?php
// Fixed public route; the page implementation remains outside DocumentRoot.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__);
require_once $intranetRoot . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$privateFile = $intranetRoot . '/app/pages/gestio-devolucions.php';
if (!is_dir($intranetRoot) || !is_file($privateFile)
    || is_link($privateFile) || !@chdir(__DIR__)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
// Keep the same working directory as public/index.php for session storage.
// This page uses absolute __DIR__ dependencies; do not enter the private root.
require $privateFile;
