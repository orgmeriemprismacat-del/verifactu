<?php
declare(strict_types=1);
// Private Comvive cron candidate. No scheduling or activation on deployment.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
$argv=[dirname(__DIR__).'/publish-fac044-intake.php','--cron'];
$argc=count($argv);
require $argv[0];
