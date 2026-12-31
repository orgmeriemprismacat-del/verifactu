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

/** Only DEV-transfer document manifests were sealed under explicit UTC
 * in sif-dev-transfer-cron.php. The direct original route keeps its clock. */
function prodInitialDocumentClock(array $manifest):string{
    return isset($manifest['dev_transfer_manifest'])?'UTC':'LEGACY';
}
/** Dedicated migration connections only. Keep the original session clock
 * for direct manifests even if the same locked PDO was reused for UTC. */
function prodSetDocumentClock(PDO $d,string $clock):void{
    guard(in_array($clock,['UTC','LEGACY'],true)&&!$d->inTransaction(),'INITIAL_DOCUMENT_CLOCK');
    static $original=null;$original??=new WeakMap();
    $current=$d->query('SELECT @@session.time_zone')->fetchColumn();
    guard(is_string($current)&&$current!=='','INITIAL_DOCUMENT_CLOCK');
    if(!isset($original[$d]))$original[$d]=$current;
    $desired=$clock==='UTC'?'+00:00':$original[$d];
    if($desired!==$current){
        $quoted=$d->quote($desired);
        guard(is_string($quoted)&&$d->exec('SET SESSION time_zone='.$quoted)!==false,'INITIAL_DOCUMENT_CLOCK');
    }
    guard($d->query('SELECT @@session.time_zone')->fetchColumn()===$desired&&!$d->inTransaction(),'INITIAL_DOCUMENT_CLOCK');
}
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
        if(($c['migration_scope']??null)==='INITIAL_DOCUMENTS')
            prodSetDocumentClock($d,$c['migration_document_clock']??'LEGACY');
        prodPin($name,single($d,'SELECT DATABASE() db,@@server_uuid AS `server`,CURRENT_USER() AS `account`,@@character_set_connection cs,@@foreign_key_checks fk,@@unique_checks uq,@@session.sql_mode modes'),$c['pins'][$name]);
        guard(!$d->inTransaction(),'TRANSACTION_LEAK');
        if(in_array($name,['gestio','intranet_prisma'],true))$d->exec('SET SESSION TRANSACTION READ ONLY');
        elseif($cached)guard((int)single($d,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() l',['prisma.migration.prod.'.$name])['l']===1,'BUSY');
        else guard((int)single($d,'SELECT GET_LOCK(?,0) l',['prisma.migration.prod.'.$name])['l']===1,'BUSY');
    }
    if($reuse)$pool[$key]=$db;
    return $db;
}
/** The existing verified backup path stays unchanged. An explicit private
 * operator waiver is available only for the two initial PROD scopes.
 * It is NOT a backup receipt, and cannot waive the frozen cutover or permit. */
function prodInitialCutoverWaiver(array $c):array {
    $waiver=$c['cutover']??null;
    $scope=$c['migration_scope']??null;$req=$c['request']??[];
    $initial=($scope==='INITIAL_DOCUMENTS'&&($req['kind']??null)==='INITIAL_DOCUMENTS')
        ||($scope==='INITIAL_WEB'&&($req['kind']??null)==='INITIAL_WEB'&&($req['table']??null)==='inscripcions'
            &&($req['catalogue_mode']??null)==='PREIMPORTED_READ_ONLY');
    guard($initial&&($c['backup']??'')===''&&is_array($waiver)
        &&($waiver['backup_waived']??null)===true,'BACKUP_OR_WAIVER');
    guard(($waiver['frozen']??null)===true&&($waiver['writers_stopped']??null)===true
        &&is_int($waiver['expires']??null)&&$waiver['expires']>time()
        &&$waiver['expires']<=time()+86400,'CUTOVER_NOT_FROZEN');
    // Bind the exact private decision, original snapshot, installed release,
    // database identities and scope. No synthetic evidence or restoration claim.
    return ['binding'=>prodHash(['initial-cutover-backup-waived-v1',$c['migration_scope'],
        $c['release'],$c['snapshot'],$c['pins'],$waiver]),'policy'=>'BACKUP_WAIVED','waiver'=>$waiver];
}
function prodCutoverPolicy(array $c,string $dir):array {
    $backup=$c['backup']??'';
    guard(is_string($backup),'PROOF_FORMAT');
    if($backup==='')return prodInitialCutoverWaiver($c);
    // A configured but invalid/missing backup is always an error, never a waiver.
    $receipt=prodEvidence($dir,$backup);prodFreeze($receipt,$c);
    return ['binding'=>$backup,'policy'=>'BACKUP_VERIFIED','receipt'=>$receipt];
}
function prodCheckCutover(array $policy,array $c):void {
    if($policy['policy']==='BACKUP_VERIFIED'){
        guard(($c['backup']??null)===$policy['binding'],'BACKUP_OR_FREEZE');
        prodFreeze($policy['receipt'],$c);return;
    }
    guard($policy['policy']==='BACKUP_WAIVED'&&prodInitialCutoverWaiver($c)===$policy,'CUTOVER_CHANGED');
}
function production(array $c,string $mode):string {
    $start=hrtime(true);
    guard(in_array($mode,['preview','apply','check'],true)&&preg_match('/^[0-9a-f]{40}$/D',$c['release'])
        &&preg_match('/^[0-9a-f]{64}$/D',$c['snapshot']),'MODE_OR_RELEASE');
    $dir=realpath($c['private']);
    guard($dir&&$dir===$c['private']&&!(fileperms($dir)&0077),'PRIVATE');
    prodScopePins($c);$cutover=prodCutoverPolicy($c,$dir);
    $req=$c['request'];$apply=$mode==='apply';
    $documentPlan=null;$documentManifest=null;$documentClock='LEGACY';
    if(($req['kind']??null)==='INITIAL_DOCUMENTS'){
        $documentPlan=$c['document_plan']??'';$coordinated=prodCoordinatedDocumentPlan($c,$documentPlan);
        guard(in_array($req['manifest']??null,$coordinated['manifests'],true),'COORDINATED_MANIFEST_REQUIRED');
        // Validate the sealed manifest before opening/reusing a connection:
        // the compiler's clock contract cannot come from an operator setting.
        $documentManifest=prodEvidence($dir,$req['manifest']);
        prodInitialDocumentManifest($documentManifest,$c);
        $documentClock=prodInitialDocumentClock($documentManifest);
        $c['migration_document_clock']=$documentClock;
    }
    if(count(prodRoles($c))===3)guard(($c['migration_scope']==='CHECK'&&$mode==='check')
        ||$c['migration_scope']===($req['kind']??null),'PROD_REQUEST_SCOPE');
    $planParts=['production-batch-v5',$cutover['binding'],$req,$c['pins'],$c['release'],$c['snapshot'],prodRoles($c)];
    if($documentPlan!==null)$planParts[]=$documentPlan;
    if($documentClock==='UTC')$planParts[]='DOC_CLOCK_UTC_V1';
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
            $m=$documentManifest??prodEvidence($dir,$req['manifest']);
            guard($m['environment']==='production'&&$m['snapshot']===$c['snapshot']&&$m['approved']===true,'MANIFEST');
            $entries=$m['entries'];
            if($req['kind']!=='INITIAL_DOCUMENTS')guard(($m['format']??null)!=='GESTIO_INITIAL_DOCUMENTS_V1','INITIAL_DOCUMENT_SCOPE');
            if(isset($req['offset'])||isset($req['limit'])){
                guard(is_int($req['offset'])&&$req['offset']>=0&&is_int($req['limit'])&&$req['limit']>=1&&$req['limit']<=500&&array_is_list($entries),'DOCUMENT_RANGE');
                $entries=array_slice($entries,$req['offset'],$req['limit']);
            }
        }
        guard(array_is_list($entries)&&count($entries)>0&&count($entries)<=500,'SIZE');
        if($apply)guard(count($entries)===count($prior['results']),'LENGTH');
        $isWeb=in_array($req['kind'],['WEB','INITIAL_WEB'],true);
        foreach(prodDocumentWindows($entries,$isWeb,$req['kind']==='INITIAL_DOCUMENTS') as $window){
            prodCheckCutover($cutover,$c);
            if($apply)prodApproval($prior,$plan);
            try{
                $jobs=$isWeb?[null]:prodJobWindow($db,array_map(fn($i)=>$entries[$i],$window),$req['kind']==='INITIAL_DOCUMENTS');
            }catch(DomainException $e){
                if($e->getMessage()==='INITIAL_MEMBER_SOURCE_CHANGED'&&$documentManifest!==null)
                    error_log('MIGRATION_MEMBER_SOURCE_CHANGED clock='.$documentClock.' manifest='.$req['manifest']
                        .' offset='.(($req['offset']??0)+$window[0]).' limit='.count($window));
                throw $e;
            }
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
            $done=(new TransactionRunner($d))->run(static function()use($run,$window,$sif,$baseline,$d,$cutover,$c,$prior,$plan){
                $out=[];
                foreach($window as $k=>$i){
                    prodCheckCutover($cutover,$c);prodApproval($prior,$plan);
                    $r=$run($k,false);
                    guard($prior['results'][$i]===$r,'PREVIEW_CHANGED');
                    guard($run($k,true)===$r&&$d->inTransaction()&&safety($sif)===$baseline,'POSTFLIGHT');
                    $out[]=$r;
                }
                prodCheckCutover($cutover,$c);prodApproval($prior,$plan);
                return $out;
            });
            array_push($results,...$done);
        }
    }
    guard($baseline===safety($sif),'FISCAL_DRIFT');
    // A private report states the actual policy, not a fictional backup hash.
    $report=['mode'=>$mode,'plan'=>$plan,'time'=>time(),'results'=>$results,'safety'=>$baseline,
        'elapsed_ms'=>round((hrtime(true)-$start)/1e6,2)];
    if($documentClock==='UTC')$report['document_clock']='UTC';
    if($cutover['policy']==='BACKUP_WAIVED')$report+=['backup_policy'=>'BACKUP_WAIVED',
        'cutover_binding'=>$cutover['binding'],'cutover_expires'=>$cutover['waiver']['expires']];
    $bytes=json_encode($report,JSON_THROW_ON_ERROR);
    $hash=hash('sha256',$bytes);
    $tmp=tempnam($dir,'report-');
    guard(file_put_contents($tmp,$bytes)===strlen($bytes)&&rename($tmp,$dir.'/'.$hash),'REPORT');
    return $hash;
}
