<?php
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$page = $root . '/app/pages/cursos-ultimes-tasques-fer-informes-educacio.php';
if (!is_file($page) || is_link($page) || !@chdir($root)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $page;
