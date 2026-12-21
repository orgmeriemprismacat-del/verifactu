<?php
declare(strict_types=1);
$root = dirname(__DIR__, 3);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$file = $root . '/app/ajax/cursos/course-outcome.php';
if (!is_file($file) || is_link($file)) { http_response_code(503); exit('INTRANET_RUNTIME_UNAVAILABLE'); }
require $file;
