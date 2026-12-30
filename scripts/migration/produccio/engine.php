<?php
declare(strict_types=1);
use Prisma\Sif\Database\{ConnectionFactory,TransactionRunner};
use Prisma\Sif\Service\FiscalRuntimeFlags;
if(PHP_SAPI!=='cli'&&!defined('PRISMA_BATCH_PRIVATE'))exit(1);
umask(0077);
require_once __DIR__.'/core.php';
require_once __DIR__.'/jobs.php';
require_once dirname(__DIR__).'/incremental-dev/panell/runner.php';
set_error_handler(static function(){throw new RuntimeException('RUNTIME');});

function prodConnections(array $c):array {
    $root=$c['sif_root'];
    require_once $root.'/src/autoload.php';
    $config=require $root.'/config/sif.php';
    guard(getenv('SIF_ENV')==='production'&&$config['env']==='production'
        &&!FiscalRuntimeFlags::aeatEnabled()&&!FiscalRuntimeFlags::qrEnabled()
        &&getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1','TRANSITIONAL_PRODUCTION_ONLY');
    $code=trim(str_replace("\r\n","\n",file_get_contents($root.'/src/Service/HistoricalInvoiceMigrationService.php')));
    guard(hash('sha256',$code)==='0cc91beb5fd2a7e6fcc06ab5c4d81ca7dff14d7145c6282d8e4663de56054218','SERVICE_VERSION');
    $db=['factures'=>ConnectionFactory::make($config)];
    foreach(['gestio','web','intranet_prisma'] as $name){
        $p=$c['connections'][$name];
        guard(str_starts_with($p['dsn'],'mysql:'),'DRIVER');
        $db[$name]=new PDO($p['dsn'],$p['user'],$p['password'],[PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,PDO::ATTR_PERSISTENT=>false]+($p['options']??[]));
    }
    foreach($db as $name=>$d){
        $d->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $d->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
        if($name!=='factures')$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);
        prodPin($name,single($d,'SELECT DATABASE() db,@@server_uuid AS `server`,CURRENT_USER() AS `account`,@@character_set_connection cs,@@foreign_key_checks fk,@@unique_checks uq,@@session.sql_mode modes'),$c['pins'][$name]);
        if(in_array($name,['gestio','intranet_prisma'],true))$d->exec('SET SESSION TRANSACTION READ ONLY');
        else guard((int)single($d,'SELECT GET_LOCK(?,0) l',['prisma.migration.prod.'.$name])['l']===1,'BUSY');
    }
    return $db;
}
function production(array $c,string $mode):string {
    $start=hrtime(true);
    guard(in_array($mode,['preview','apply','check'],true)&&preg_match('/^[0-9a-f]{40}$/D',$c['release'])
        &&preg_match('/^[0-9a-f]{64}$/D',$c['snapshot']),'MODE_OR_RELEASE');
    $dir=realpath($c['private']);
    guard($dir&&$dir===$c['private']&&!(fileperms($dir)&0077),'PRIVATE');
    $backup=prodEvidence($dir,$c['backup']);prodFreeze($backup,$c);
    $req=$c['request'];$apply=$mode==='apply';
    $plan=prodHash([$c['backup'],$req,$c['pins'],$c['release'],$c['snapshot']]);
    if($apply){
        $prior=prodEvidence($dir,$c['authorization']);prodApproval($prior,$plan);
    }
    $db=prodConnections($c);$sif=$db['factures'];$web=$db['web'];$src=$db['gestio'];
    $baseline=safety($sif);$results=[];
    if($apply)guard($baseline===$prior['safety'],'FISCAL_CHANGED');
    if($mode==='check'){
        $results[]=prodReconcile($src,$web,$req['table']);
    }else{
        if($req['kind']==='WEB')$entries=[$req];
        else{
            guard($req['kind']==='DOCUMENTS','REQUEST');
            $m=prodEvidence($dir,$req['manifest']);
            guard($m['environment']==='production'&&$m['snapshot']===$c['snapshot']&&$m['approved']===true,'MANIFEST');
            $entries=$m['entries'];
            if(isset($req['offset'])||isset($req['limit'])){
                guard(is_int($req['offset'])&&$req['offset']>=0&&is_int($req['limit'])&&$req['limit']>=1&&$req['limit']<=500&&array_is_list($entries),'DOCUMENT_RANGE');
                $entries=array_slice($entries,$req['offset'],$req['limit']);
            }
        }
        guard(array_is_list($entries)&&count($entries)>0&&count($entries)<=500,'SIZE');
        if($apply)guard(count($entries)===count($prior['results']),'LENGTH');
        foreach($entries as $i=>$entry){
            prodFreeze($backup,$c);
            if($apply)prodApproval($prior,$plan);
            $isWeb=$req['kind']==='WEB';
            $j=$isWeb?null:prodJob($db,$entry);
            if($j)verifyProofs($j,$dir);
            $d=$isWeb||in_array($j['kind'],['PRICE','BRIDGE'],true)||($j['event']['kind']??'')==='CHANGE'?$web:$sif;
            $run=static function(bool $write)use($isWeb,$src,$web,$entry,$plan,$sif,$d,$j,$c){
                if($isWeb)return prodWeb($src,$web,$entry,$write,$plan,$sif);
                $state=migrationUnit($d,$src,$web,$sif,$j,[],$write,$c['vault'],$plan);
                return ['digest'=>prodHash($j),'existing'=>$state==='ALREADY_COMMITTED'];
            };
            $expected=$apply?$prior['results'][$i]:null;
            if(!$apply){
                $d->beginTransaction();
                try{$results[]=$run(false);}finally{$d->rollBack();}
                continue;
            }
            $results[]=(new TransactionRunner($d))->run(static function()use($run,$expected,$sif,$baseline,$d,$backup,$c,$prior,$plan){
                $r=$run(false);
                guard($expected===$r,'PREVIEW_CHANGED');
                guard($run(true)===$r&&$d->inTransaction()&&safety($sif)===$baseline,'POSTFLIGHT');
                prodFreeze($backup,$c);
                prodApproval($prior,$plan);
                return $r;
            });
        }
    }
    guard($baseline===safety($sif),'FISCAL_DRIFT');
    $bytes=json_encode(['mode'=>$mode,'plan'=>$plan,'time'=>time(),'results'=>$results,'safety'=>$baseline,
        'elapsed_ms'=>round((hrtime(true)-$start)/1e6,2)],JSON_THROW_ON_ERROR);
    $hash=hash('sha256',$bytes);
    $tmp=tempnam($dir,'report-');
    guard(file_put_contents($tmp,$bytes)===strlen($bytes)&&rename($tmp,$dir.'/'.$hash),'REPORT');
    return $hash;
}
