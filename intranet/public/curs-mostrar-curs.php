<?php
declare(strict_types=1);
// Fixed public gateway; no generic legacy dispatcher.
$root = dirname(__DIR__);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$private = $root . '/app/pages/curs-mostrar-curs.php';
$resolved = realpath($private);
$expected = realpath($root . '/app/pages');
$public = realpath($root . '/public');
$canonicalRoot = realpath($root);
if ($expected === false || $public === false || $canonicalRoot === false
    || $expected !== $canonicalRoot . '/app/pages'
    || str_starts_with($expected . '/', $public . '/')
    || $resolved === false || !is_file($resolved)
    || is_link($private) || $resolved !== $expected . '/curs-mostrar-curs.php'
    || !@chdir($root)) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
require $resolved;
