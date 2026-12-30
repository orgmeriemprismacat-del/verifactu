<?php
if(PHP_SAPI!=='cli')exit(1);
umask(0077);
ini_set('display_errors','0');
require_once __DIR__.'/runner.php';
try{runPanel(false);}catch(Throwable $x){
 file_put_contents(__DIR__.'/comprova-error.json',json_encode([date('c'),$x instanceof DomainException&&preg_match('/^[A-Za-z0-9_]+$/D',$x->getMessage())?$x->getMessage():get_class($x),basename($x->getFile()),$x->getLine()]));
 exit(1);
}
