<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/engine.php';
try{
    guard($argc===2&&is_file(__DIR__.'/local.php'),'CONFIG');
    echo production(require __DIR__.'/local.php',$argv[1]),PHP_EOL;
}catch(Throwable $e){
    fwrite(STDERR,($e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'BLOCKED').' '.basename($e->getFile()).'#'.$e->getLine().PHP_EOL);
    exit(1);
}
