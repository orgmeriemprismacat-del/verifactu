<?php
declare(strict_types=1);
require dirname(__DIR__).'/SifInternalAeatClient.php';
$keys=['SIF_ENV','SIF_INTERNAL_API_ALLOW_HTTP'];
$original=[];foreach($keys as $key){$original[$key]=getenv($key);}
$secret=str_repeat('synthetic',4);
$passes=0;
function rejectsAeatBoundary(callable $fn):bool{try{$fn();}catch(RuntimeException $e){return true;}return false;}
try {
    putenv('SIF_ENV=development');putenv('SIF_INTERNAL_API_ALLOW_HTTP=0');
    $new=static fn(string $url,string $key)=>new SifInternalAeatClient($url,'/api/aeat/operations.php','test',$key);
    $cases=[
        ['DEV accepted',fn()=>$new('https://pay-dev.prisma.cat/api/aeat/operations.php',$secret) instanceof SifInternalAeatClient],
        ['external rejected',fn()=>rejectsAeatBoundary(fn()=>$new('https://outside.example/api/aeat/operations.php',$secret))],
        ['PROD from DEV rejected',fn()=>rejectsAeatBoundary(fn()=>$new('https://pay.prisma.cat/api/aeat/operations.php',$secret))],
        ['wrong path rejected',fn()=>rejectsAeatBoundary(fn()=>$new('https://pay-dev.prisma.cat/api/wrong.php',$secret))],
        ['query rejected',fn()=>rejectsAeatBoundary(fn()=>$new('https://pay-dev.prisma.cat/api/aeat/operations.php?q=1',$secret))],
        ['fragment rejected',fn()=>rejectsAeatBoundary(fn()=>$new('https://pay-dev.prisma.cat/api/aeat/operations.php#x',$secret))],
        ['userinfo rejected',fn()=>rejectsAeatBoundary(fn()=>$new('https://user@pay-dev.prisma.cat/api/aeat/operations.php',$secret))],
        ['custom port rejected',fn()=>rejectsAeatBoundary(fn()=>$new('https://pay-dev.prisma.cat:8443/api/aeat/operations.php',$secret))],
        ['weak key rejected',fn()=>rejectsAeatBoundary(fn()=>$new('https://pay-dev.prisma.cat/api/aeat/operations.php','x'))],
        ['remote HTTP rejected',fn()=>rejectsAeatBoundary(fn()=>$new('http://pay-dev.prisma.cat/api/aeat/operations.php',$secret))],
        ['localhost default rejected',fn()=>rejectsAeatBoundary(fn()=>$new('http://localhost/api/aeat/operations.php',$secret))],
    ];
    foreach($cases as [$name,$fn]){if(!$fn())throw new RuntimeException('FAIL: '.$name);echo "PASS: {$name}\n";++$passes;}
    foreach(['test'=>'pay-test.prisma.cat','preproduction'=>'pay-pre.prisma.cat','production'=>'pay.prisma.cat'] as $env=>$host){
        putenv('SIF_ENV='.$env);$new('https://'.$host.'/api/aeat/operations.php',$secret);++$passes;
    }
    putenv('SIF_ENV=unknown');
    if(!rejectsAeatBoundary(fn()=>$new('https://pay-dev.prisma.cat/api/aeat/operations.php',$secret)))throw new RuntimeException('Unknown env accepted');++$passes;
    putenv('SIF_ENV=development');putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
    $new('http://localhost/api/aeat/operations.php',$secret);++$passes;
    putenv('SIF_ENV=production');
    if(!rejectsAeatBoundary(fn()=>$new('http://localhost/api/aeat/operations.php',$secret)))throw new RuntimeException('PROD localhost accepted');++$passes;
} finally {foreach($original as $key=>$value){$value===false?putenv($key):putenv($key.'='.$value);}}
echo "UC009 boundary: {$passes} PASS / 0 FAIL; no HTTP/AEAT\n";
