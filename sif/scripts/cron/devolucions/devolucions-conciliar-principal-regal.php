<?php
declare(strict_types=1);
// Private candidate only: no deployment, scheduling or flag activation.
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
$argv=[dirname(__DIR__, 2).'/reconcile-fac044-gift-principal.php','--cron'];
$argc=count($argv);
require $argv[0];
