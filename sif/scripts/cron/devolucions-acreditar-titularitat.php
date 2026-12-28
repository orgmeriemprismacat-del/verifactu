<?php
declare(strict_types=1);
// Private Comvive cron candidate; deploy does not schedule or enable it.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
$argv=[dirname(__DIR__).'/process-fac044-course-owners.php','--cron'];
$argc=count($argv);
require $argv[0];
