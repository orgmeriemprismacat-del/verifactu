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

function prodConnections(array $c,bool $reuse=false):array {
    prodScopePins($c);$roles=prodRoles($c);
    static $pool=[];$key=prodHash([$roles,$c['connections'],$c['pins'],$c['release'],$c['snapshot']]);
    $root=$c['sif_root'];
    require_once $root.'/src/autoload.php';
    $config=require $root.'/config/sif.php';
    guard(getenv('SIF_ENV')==='production'&&$config['env']==='production'
        &&!FiscalRuntimeFlags::aeatEnabled()&&!FiscalRuntimeFlags::qrEnabled()
        &&getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1','TRANSITIONAL_PRODUCTION_ONLY');
    $code=trim(str_replace("\r\n","\n",file_get_contents($root.'/src/Service/HistoricalInvoiceMigrationService.php')));
    guard(hash('sha256',$code)==='0cc91beb5fd2a7e6fcc06ab5c4d81ca7dff14d7145c6282d8e4663de56054218','SERVICE_VERSION');
    $cached=$reuse&&isset($pool[$key]);
    $db=$cached?$pool[$key]:['factures'=>ConnectionFactory::make($config)];
    if(!$cached)foreach(array_diff($roles,['factures']) as $name){
        guard(isset($c['connections'][$name]),'PROD_CONNECTION_SCOPE');
        $p=$c['connections'][$name];
        guard(str_starts_with($p['dsn'],'mysql:'),'DRIVER');
        $db[$name]=new PDO($p['dsn'],$p['user'],$p['password'],[PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,PDO::ATTR_PERSISTENT=>false]+($p['options']??[]));
    }
    foreach($db as $name=>$d){
        $d->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $d->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
        if($name!=='factures')$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);
        guard(!$d->inTransaction(),'TRANSACTION_LEAK');
        // Explicit pins still bind the role, schema, server and account.
        // Initial migration connections alone adopt the strengthened session.
        if(count($roles)===3)MigrationInitialSource::prepareSession($d);
        prodPin($name,single($d,'SELECT DATABASE() db,@@server_uuid AS `server`,CURRENT_USER() AS `account`,@@character_set_connection cs,@@foreign_key_checks fk,@@unique_checks uq,@@session.sql_mode modes'),$c['pins'][$name]);
        guard(!$d->inTransaction(),'TRANSACTION_LEAK');
        if(in_array($name,['gestio','intranet_prisma'],true))$d->exec('SET SESSION TRANSACTION READ ONLY');
        elseif($cached)guard((int)single($d,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() l',['prisma.migration.prod.'.$name])['l']===1,'BUSY');
        else guard((int)single($d,'SELECT GET_LOCK(?,0) l',['prisma.migration.prod.'.$name])['l']===1,'BUSY');
    }
    if($reuse)$pool[$key]=$db;
    return $db;
}
function production(array $c,string $mode):string {
    $start=hrtime(true);
    guard(in_array($mode,['preview','apply','check'],true)&&preg_match('/^[0-9a-f]{40}$/D',$c['release'])
        &&preg_match('/^[0-9a-f]{64}$/D',$c['snapshot']),'MODE_OR_RELEASE');
    $dir=realpath($c['private']);
    guard($dir&&$dir===$c['private']&&!(fileperms($dir)&0077),'PRIVATE');
    prodScopePins($c);$backup=prodEvidence($dir,$c['backup']);prodFreeze($backup,$c);
    $req=$c['request'];$apply=$mode==='apply';
    $documentPlan=null;
    if(($req['kind']??null)==='INITIAL_DOCUMENTS'){
        $documentPlan=$c['document_plan']??'';$coordinated=prodCoordinatedDocumentPlan($c,$documentPlan);
        guard(in_array($req['manifest']??null,$coordinated['manifests'],true),'COORDINATED_MANIFEST_REQUIRED');
    }
    if(count(prodRoles($c))===3)guard(($c['migration_scope']==='CHECK'&&$mode==='check')
        ||$c['migration_scope']===($req['kind']??null),'PROD_REQUEST_SCOPE');
    $planParts=['production-batch-v5',$c['backup'],$req,$c['pins'],$c['release'],$c['snapshot'],prodRoles($c)];
    if($documentPlan!==null)$planParts[]=$documentPlan;
    $plan=prodHash($planParts);
    if($apply){
        $prior=prodEvidence($dir,$c['authorization']);prodApproval($prior,$plan);
    }
    $db=prodConnections($c,in_array($req['kind']??null,['INITIAL_WEB','INITIAL_DOCUMENTS'],true));$sif=$db['factures'];$web=$db['web'];$src=$db['gestio'];
    $baseline=safety($sif);$results=[];
    if($apply)guard($baseline===$prior['safety'],'FISCAL_CHANGED');
    if($mode==='check'){
        $results[]=prodReconcile($src,$web,$req['table']);
    }else{
        if(in_array($req['kind'],['WEB','INITIAL_WEB'],true))$entries=[$req];
        else{
            guard(in_array($req['kind'],['DOCUMENTS','INITIAL_DOCUMENTS'],true),'REQUEST');
            $m=prodEvidence($dir,$req['manifest']);
            guard($m['environment']==='production'&&$m['snapshot']===$c['snapshot']&&$m['approved']===true,'MANIFEST');
            $entries=$m['entries'];
            if($req['kind']==='INITIAL_DOCUMENTS')prodInitialDocumentManifest($m,$c);
            else guard(($m['format']??null)!=='GESTIO_INITIAL_DOCUMENTS_V1','INITIAL_DOCUMENT_SCOPE');
            if(isset($req['offset'])||isset($req['limit'])){
                guard(is_int($req['offset'])&&$req['offset']>=0&&is_int($req['limit'])&&$req['limit']>=1&&$req['limit']<=500&&array_is_list($entries),'DOCUMENT_RANGE');
                $entries=array_slice($entries,$req['offset'],$req['limit']);
            }
        }
        guard(array_is_list($entries)&&count($entries)>0&&count($entries)<=500,'SIZE');
        if($apply)guard(count($entries)===count($prior['results']),'LENGTH');
        $isWeb=in_array($req['kind'],['WEB','INITIAL_WEB'],true);
        foreach(prodDocumentWindows($entries,$isWeb,$req['kind']==='INITIAL_DOCUMENTS') as $window){
            prodFreeze($backup,$c);
            if($apply)prodApproval($prior,$plan);
            $jobs=$isWeb?[null]:prodJobWindow($db,array_map(fn($i)=>$entries[$i],$window),$req['kind']==='INITIAL_DOCUMENTS');
            foreach($jobs as $j)if($j)verifyProofs($j,$dir);
            $first=$jobs[0];
            $d=$isWeb||in_array($first['kind'],['PRICE','BRIDGE'],true)||($first['event']['kind']??'')==='CHANGE'?$web:$sif;
            // Each historical original keeps its canonical validation, reconciliation
            // and durable ledger; only connection reads and COMMITs are coalesced.
            $run=static function(int $index,bool $write)use($isWeb,$src,$web,$entries,$window,$jobs,$plan,$sif,$d,$c,$dir,$req){
                if($isWeb)return prodWeb($src,$web,$entries[$window[$index]],$write,$plan,$sif);
                $j=$jobs[$index];
                verifyProofs($j,$dir);
                $state=migrationUnit($d,$src,$web,$sif,$j,[],$write,$c['vault'],$plan,$req['kind']==='INITIAL_DOCUMENTS');
                return ['digest'=>prodHash($j),'existing'=>$state==='ALREADY_COMMITTED'];
            };
            if(!$apply){
                $d->beginTransaction();
                try{foreach($window as $k=>$i)$results[]=$run($k,false);}
                finally{if($d->inTransaction())$d->rollBack();}
                continue;
            }
            $done=(new TransactionRunner($d))->run(static function()use($run,$window,$sif,$baseline,$d,$backup,$c,$prior,$plan){
                $out=[];
                foreach($window as $k=>$i){
                    prodFreeze($backup,$c);prodApproval($prior,$plan);
                    $r=$run($k,false);
                    guard($prior['results'][$i]===$r,'PREVIEW_CHANGED');
                    guard($run($k,true)===$r&&$d->inTransaction()&&safety($sif)===$baseline,'POSTFLIGHT');
                    $out[]=$r;
                }
                prodFreeze($backup,$c);prodApproval($prior,$plan);
                return $out;
            });
            array_push($results,...$done);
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
