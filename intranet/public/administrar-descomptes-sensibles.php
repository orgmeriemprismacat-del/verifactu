<?php
// Public gateway; private controller keeps its own authentication, ACL and CSRF.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__);
if (!is_dir($intranetRoot)
    || !is_file($intranetRoot . '/administrar-descomptes-sensibles.php')
    || is_link($intranetRoot . '/administrar-descomptes-sensibles.php')) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
// Never change cwd: every private dependency must resolve with an absolute path.
require $intranetRoot . '/administrar-descomptes-sensibles.php';
