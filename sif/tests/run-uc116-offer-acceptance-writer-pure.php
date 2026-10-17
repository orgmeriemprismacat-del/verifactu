<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Service/DiscountEvidenceOfferAcceptanceWebConnection.php';
use Prisma\Sif\Service\DiscountEvidenceOfferAcceptanceWebConnection;

$n=0;
function reject(string $environment,string $flag,string $why):void {
    global $n;
    putenv('SIF_ENV='.$environment);
    putenv('SIF_UC116_ACCEPTANCE_ENABLED='.$flag);
    try{DiscountEvidenceOfferAcceptanceWebConnection::make();}
    catch(RuntimeException $e){
        if(!in_array($e->getMessage(),['UC116_ACCEPTANCE_WRITER_DISABLED',
            'UC116_ACCEPTANCE_WRITER_NOT_CONFIGURED'],true))throw $e;
        ++$n;return;
    }
    throw new RuntimeException('FAIL accepted '.$why);
}
foreach(['','local','production','test','unknown'] as $env)
    reject($env,'1','environment '.$env);
foreach(['','0','false'] as $flag)
    reject('development',$flag,'flag '.$flag);
foreach(['development','preproduction'] as $env){
    putenv('SIF_UC116_WEB_ACCEPT_DSN');
    putenv('SIF_UC116_WEB_ACCEPT_USER');
    putenv('SIF_UC116_WEB_ACCEPT_PASSWORD');
    reject($env,'1','missing credentials '.$env);
}
putenv('SIF_UC116_WEB_ACCEPT_DSN=sqlite::memory:');
putenv('SIF_UC116_WEB_ACCEPT_USER=example');
putenv('SIF_UC116_WEB_ACCEPT_PASSWORD=placeholder');
reject('development','1','non-MySQL driver');
putenv('SIF_UC116_WEB_ACCEPT_DSN=mysql:host=example;dbname=web_dev');
reject('preproduction','1','missing charset');
echo "UC116 offer WEB writer fail-closed: {$n} PASS / 0 FAIL\n";