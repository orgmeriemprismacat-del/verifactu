<?php
declare(strict_types=1);
// Only fourth sealed cohort; no database writes or financial operations.
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__||PHP_SAPI!=='cli'||$argc!==1)exit(1);
require __DIR__.'/sif-dev-relations-transfer-cron.php';
