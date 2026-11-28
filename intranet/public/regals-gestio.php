<?php
declare(strict_types=1);
$root=dirname(__DIR__);
require_once $root.'/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$file=$root.'/app/pages/regals-gestio.php';
if (!is_file($file)||is_link($file)||!@chdir($root)) { http_response_code(503); exit; }
require $file;
