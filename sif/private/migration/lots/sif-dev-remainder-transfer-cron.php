<?php
declare(strict_types=1);
// Same sealed supplemental scanner, independent remainder run. No DB writes.
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__||PHP_SAPI!=='cli'||$argc!==1)exit(1);
require __DIR__.'/sif-dev-relations-transfer-cron.php';
