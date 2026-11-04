<?php
// Public gateway; private controller keeps its own authentication, ACL and CSRF.
declare(strict_types=1);
$intranetRoot = dirname(__DIR__, 2);
if (!is_dir($intranetRoot)
    || !is_file($intranetRoot . '/ajax/uc090-liquidacio-devolucio.php')
    || is_link($intranetRoot . '/ajax/uc090-liquidacio-devolucio.php')) {
    http_response_code(503);
    exit('INTRANET_RUNTIME_UNAVAILABLE');
}
// Never change cwd: every private dependency must resolve with an absolute path.
require $intranetRoot . '/ajax/uc090-liquidacio-devolucio.php';
