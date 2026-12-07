<?php
// Historical PHP gateway. The canonical apartats entry is /notificacions/
// and the INTRANET dispatcher resolves it through index.php.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__);
require_once $intranetRoot . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
header('Cache-Control: private, no-store, max-age=0');
header('Location: /notificacions/', true, 308);
exit;
