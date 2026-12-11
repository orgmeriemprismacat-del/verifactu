<?php
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root.'/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { header('Allow: GET'); http_response_code(405); exit; }
$path = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if ($path !== '/developer/registre-accessos/') {
    header('Location: /developer/registre-accessos/',true,302); exit;
}
$file = $root.'/app/pages/registre-accessos.php';
if (!is_file($file) || is_link($file) || !@chdir($root)) { http_response_code(503); exit; }
require $file;
