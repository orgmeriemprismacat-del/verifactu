<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
$argv=[$argv[0],'--cron'];$argc=2;
require dirname(__DIR__).'/reconcile-fac044-quarantine.php';
