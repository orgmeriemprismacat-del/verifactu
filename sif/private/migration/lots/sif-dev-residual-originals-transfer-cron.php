<?php
declare(strict_types=1);
// Explicit new read-only parent + rectifier recovery run; no flags.
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__)||PHP_SAPI!=='cli'||$argc!==1)exit(1);
require __DIR__.'/sif-dev-residual-rectifications-cron.php';
