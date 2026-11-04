<?php
// Public AJAX gateway; keep the existing private controller's session, RBAC and CSRF checks.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__, 2);
require_once $intranetRoot . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$privateFile = $intranetRoot . '/app/ajax/uc090-liquidacio-devolucio.php';
if (!is_dir($intranetRoot) || !is_file($privateFile) || is_link($privateFile) || !@chdir($intranetRoot)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $intranetRoot . '/app/ajax/uc090-liquidacio-devolucio.php';
