<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_BATCH_PRIVATE',true);
require __DIR__.'/bootstrap.php';
try{
    $c=lotConfig();lotEngine($c);lotControl($c,'cron');
    echo "OK\n";
}catch(Throwable){fwrite(STDERR,"STOP\n");exit(1);}
