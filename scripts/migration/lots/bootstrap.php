<?php
declare(strict_types=1);
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
ini_set('display_errors','0');
umask(0077);
require_once __DIR__.'/control.php';
function lotConfig():array{
    lotAssert(is_file(__DIR__.'/local.php'),'CONFIG');
    $cfg=require __DIR__.'/local.php';
    lotValidate($cfg);
    $root=realpath($cfg['config']['sif_root']);
    lotAssert($root&&$root===realpath(dirname(__DIR__,3)),'SIF_ROOT');
    require_once $root.'/config/load-runtime-secrets.php';
    lotAssert(getenv('SIF_ENV')===$cfg['environment'],'ENVIRONMENT');
    return $cfg;
}
function lotEngine(array $c):void{
    if($c['scope']==='DEV')require_once dirname(__DIR__).'/incremental-dev/panell/runner.php';
    else require_once dirname(__DIR__).'/produccio/engine.php';
}
function lotAccess(array $c,array $server,bool $cron):bool{
    $host=$c['environment']==='production'?'pay.prisma.cat':'pay-dev.prisma.cat';
    $user=$cron?'cron-migracio':$c['user'];
    $hash=$cron?($c['cron_hash']??''):$c['password_hash'];
    return ($server['HTTPS']??'')==='on'&&($server['HTTP_HOST']??'')===$host
        &&empty($server['QUERY_STRING'])&&$user!==''&&$hash!==''
        &&($server['PHP_AUTH_USER']??'')===$user&&strlen($server['PHP_AUTH_PW']??'')>=20
        &&password_verify($server['PHP_AUTH_PW'],$hash);
}
