<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
define('PRISMA_AMOUNT_RESIDUAL_MODE','PREVIEW');
require __DIR__.'/amount-residual-engine.php';
