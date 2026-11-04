<?php
// Fixed public route; the page implementation remains outside DocumentRoot.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__);
$privateFile = $intranetRoot . '/app/pages/administrar-descomptes-sensibles.php';
if (!is_dir($intranetRoot) || !is_file($privateFile)
    || is_link($privateFile) || !@chdir($intranetRoot)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $intranetRoot . '/app/pages/administrar-descomptes-sensibles.php';
