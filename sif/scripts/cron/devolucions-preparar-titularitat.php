<?php
declare(strict_types=1);
// Private read-only scope export; no grant, signature, certificate or schedule.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
$argv=[dirname(__DIR__).'/process-fac044-course-owners.php','--prepare-roster'];
$argc=count($argv);
require $argv[0];
