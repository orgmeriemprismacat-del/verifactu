<?php
declare(strict_types=1);
// Private Comvive cron candidate. Deployment does not schedule or enable it.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
$argv=[dirname(__DIR__, 2).'/reconcile-fac044-unallocated.php','--cron'];
$argc=count($argv);
require $argv[0];
