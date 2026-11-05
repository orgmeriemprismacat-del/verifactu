<?php
// Public HTTP gateway. The existing private controller retains its own auth, role and CSRF checks.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__, 3);
if (!is_dir($intranetRoot) || !@chdir($intranetRoot)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $intranetRoot . '/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php';
