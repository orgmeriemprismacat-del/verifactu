<?php
declare(strict_types=1);
$root = dirname(__DIR__, 3);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
header('Content-Type: text/plain; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('METHOD_NOT_ALLOWED');
}
// Bloqueig explícit: no executar el controlador privat encara.
http_response_code(503);
exit('ENVIAMENT_CERTIFICAT_NO_DISPONIBLE');
