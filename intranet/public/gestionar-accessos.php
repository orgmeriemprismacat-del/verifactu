<?php
// Fixed public route; implementation stays outside DocumentRoot.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__);
require_once $intranetRoot . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
// Browser navigation uses the same clean URL convention as the other apartats.
// The legacy PHP entrypoint is retained only as a safe GET redirect.
$path = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if ($path === '/gestionar-accessos.php'
    || $path === '/superadministracio/gestionar-accessos'
    || $path === '/superadministracio/gestionar-accessos/') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        exit('Mètode no permès.');
    }
    header('Location: /developer/gestionar-accessos/', true, 302);
    exit;
}
$privateFile = $intranetRoot . '/app/pages/gestionar-accessos.php';
if (!is_dir($intranetRoot) || !is_file($privateFile)
    || is_link($privateFile) || !@chdir($intranetRoot)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $intranetRoot . '/app/pages/gestionar-accessos.php';
