<?php

declare(strict_types=1);

// Punt d'entrada públic per registrar comunicats.
$intranetRoot = dirname(__DIR__, 3);

require_once $intranetRoot . '/app/IntranetPublicBoundary.php';

IntranetPublicBoundary::enforce(__FILE__);

// Només s'admeten peticions POST.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('METHOD_NOT_ALLOWED');
}

// Bloqueig temporal fins a validar el controlador privat.
http_response_code(503);

header('Content-Type: text/plain; charset=utf-8');

exit('REGISTRE_COMUNICATS_NO_DISPONIBLE');


?>
