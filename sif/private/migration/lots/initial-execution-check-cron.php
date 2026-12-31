<?php
declare(strict_types=1);
// No arguments; deploy only in PAY-DEV, with previously configured private accounts.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/initial-execution-check.php';
require_once __DIR__.'/initial-reconciliation-report.php';
$base=dirname(__DIR__,2).'/migration-data/initial-source';$lock=null;$active=false;$stage='CONFIG';$run=null;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    MigrationInitialExecutionCheck::check(getenv('SIF_ENV')==='development','INITIAL_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $cfg=__DIR__.'/production-check.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$pc=require $cfg;MigrationProductionCheck::config($pc);
    $mode=MigrationLiveAnalysis::sourceMode($c);$run=$c['initial_run']??$c['run'];
    MigrationInitialExecutionCheck::check(in_array($mode,['direct','direct-existing-account'],true)&&MigrationLiveAnalysis::validRun($run),'SOURCE_CONFIG');
    $dir=$base.'/'.$run;foreach([$base,$dir] as $path)MigrationInitialExecutionCheck::check(is_dir($path)&&realpath($path)===$path&&!is_link($path)&&(fileperms($path)&0077)===0,'PATH');
    $work=$dir.'/execution-v2';MigrationPreparation::privateDir($work);MigrationInitialExecutionCheck::check(!is_link($work.'/lock'),'PATH');
    $lock=fopen($work.'/lock','c');MigrationInitialExecutionCheck::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "EXECUTION_CHECK_BUSY\n";exit;}
    $active=true;
    $stage='SEALED_SOURCE';$s=MigrationPreparation::read($dir.'/state.json',33554432);
    $manifest=array_intersect_key($s,array_flip(['format','source','server','page_size','map','finished','tables']));
    $hash=hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR));$manifestPath=$dir.'/web-'.$hash.'.json';
    MigrationInitialExecutionCheck::check(is_file($manifestPath)&&!is_link($manifestPath)&&hash_equals($hash,hash_file('sha256',$manifestPath))&&$s['run']===$run,'SEALED_SOURCE');
    $map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map(MigrationLiveAnalysis::map()));
    $stage='CONNECTIONS';$db=[];$privatePins=[];$ids=[];
    $db['gestio']=MigrationAnalysisDb::connect($c['source'],'gestio',(string)($c['source_ca']??''));
    $pin=MigrationAnalysisDb::prepareSource($db['gestio'],$mode);
    MigrationInitialExecutionCheck::check($s['pin']===$pin,'SOURCE_IDENTITY_CHANGED');
    $ids['gestio']=MigrationInitialExecutionCheck::identity($db['gestio'],'gestio');
    MigrationInitialSource::groups($manifest,$map,$ids['gestio']['pin']['server']);
    foreach(['web','factures'] as $name){
        $schema=MigrationProductionCheck::schema($pc,$name);[$db[$name],$fp]=MigrationAnalysisDb::productionRead($pc[$name],$schema,$pc[$name]['ca']);
        MigrationInitialExecutionCheck::check($pc[$name]['pin']===''||hash_equals($pc[$name]['pin'],$fp),'PROD_PIN_MISMATCH');
        $ids[$name]=MigrationInitialExecutionCheck::identity($db[$name],$schema);
    }
    foreach($ids as $name=>$v)$privatePins[$name]=$v['pin'];
    $stage='SEALED_EVIDENCE';$evDir=$dir.'/'.MigrationInitialEvidence::DIRECTORY;$ev=MigrationPreparation::read($evDir.'/state.json',8388608);
    $snapshot=MigrationInitialEvidence::hash([$manifest,$s['invoice_pages'],$s['invoice_count'],$pin]);
    MigrationInitialExecutionCheck::check($ev['format']===MigrationInitialEvidence::FORMAT&&$ev['snapshot']===$snapshot&&$ev['phase']==='finished'
        &&$ev['member_count']===$manifest['tables']['inscripcions']['count']&&$ev['invoice_count']===$s['invoice_count'],'EVIDENCE_REQUIRED');
    $statePath=$work.'/state.json';$state=is_file($statePath)?MigrationPreparation::read($statePath):null;
    $binding=MigrationInitialSource::hash([$hash,$snapshot,$privatePins,$ev['groups']]);
    if($state!==null)MigrationInitialExecutionCheck::check($state['binding']===$binding,'EXECUTION_INPUT_CHANGED');
    if($state===null){
        $stage='STRUCTURE_AND_SOURCE_SAMPLE';
        $probes=[];
        foreach(['web','factures'] as $name)$probes[$name]=MigrationInitialExecutionCheck::probe($pc[$name],$ids[$name]['pin']['schema'],$pc[$name]['ca'],$ids[$name]['pin']);
        try{$result=MigrationInitialExecutionCheck::inspect($db,$manifest,$map,$probes);}finally{unset($probes);}
        // Only a private candidate, never a runtime config or approval receipt.
        MigrationLiveAnalysis::atomic($work.'/pins-candidate.json',['approved'=>false,'pins'=>$privatePins,'manifest'=>$hash]);
        $state=['binding'=>$binding,'inspected_at'=>gmdate('c'),'inspection'=>$result,'index'=>0,'routes'=>[],'files'=>[],'read_seconds'=>0.0];
        MigrationLiveAnalysis::atomic($statePath,$state);
    }
    $stage='PRIORITY_PROJECTIONS';$start=microtime(true);
    if($state['index']<count($ev['groups'])){
        [$courses,$prices]=MigrationInitialExecutionCheck::catalogs($db['gestio'],$manifest,$map);
        do{
            $i=$state['index'];$f=$ev['groups'][$i];
            $groups=MigrationPreparation::read($evDir.'/'.$f['file'],16777216,$f['sha256']);
            $part=MigrationInitialExecutionCheck::groupShard($db['gestio'],$groups,$map['inscripcions'],$courses,$prices);
            $file=sprintf('priority-%02d.json',$i);
            MigrationLiveAnalysis::atomic($work.'/'.$file,['approved'=>false,'manifest'=>$hash,'groups'=>$part['groups']]);
            $state['files'][]=['file'=>$file,'sha256'=>hash_file('sha256',$work.'/'.$file)];
            foreach($part['counts'] as $k=>$n){$state['routes'][$k]??=['groups'=>0,'members'=>0];foreach($n as $field=>$v)$state['routes'][$k][$field]+=$v;}
            $state['index']++;MigrationLiveAnalysis::atomic($statePath,$state);
        }while($state['index']<count($ev['groups'])&&microtime(true)-$start<$c['budget_seconds']);
    }
    $state['read_seconds']+=microtime(true)-$start;MigrationLiveAnalysis::atomic($statePath,$state);
    $done=$state['index']===count($ev['groups']);$activeLane=$ev['lanes'][MigrationProductionCheck::LANES[0]];
    if($done){
        MigrationInitialExecutionCheck::check(MigrationInitialExecutionCheck::count($db['gestio'],'inscripcions')===$manifest['tables']['inscripcions']['count']
            &&MigrationInitialExecutionCheck::count($db['gestio'],'factures')===$s['invoice_count'],'SOURCE_COUNT_CHANGED');
        MigrationInitialExecutionCheck::check(array_sum(array_column($state['routes'],'groups'))===$activeLane['groups']
            &&array_sum(array_column($state['routes'],'members'))===$activeLane['members'],'PROJECTION_COUNT');
        MigrationLiveAnalysis::atomic($work.'/priority-index.json',['approved'=>false,'manifest'=>$hash,'routes'=>$state['routes'],'files'=>$state['files']]);
    }
    $connections=[];foreach($ids as $name=>$v)$connections[$name]=['schema'=>$v['pin']['schema'],'read_only'=>true,'session_compatible'=>$v['session_compatible'],'session_profile'=>$v['session_profile'],'candidate_pin_sha256'=>MigrationInitialSource::hash($v['pin'])];
    MigrationLiveAnalysis::atomic($base.'/execution-report.json',['format'=>MigrationInitialExecutionCheck::FORMAT,'status'=>$done?'FINISHED':'IN_PROGRESS','go'=>'NO_GO','run'=>$run,
        'updated'=>gmdate('c'),'inspected_at'=>$state['inspected_at'],'web_manifest'=>$hash,'connections'=>$connections,'inspection'=>$state['inspection'],'projection_shards'=>$state['index'],
        'projection_shards_total'=>count($ev['groups']),'priority_target'=>$activeLane,'projection_routes'=>$state['routes'],'projection_read_seconds'=>round($state['read_seconds'],3),
        'fiscal_priorities'=>$ev['fiscal_priorities'],'approved_invoices'=>0,'approved_payments'=>0,'approved_projections'=>0,
        'deadline_web_only'=>MigrationInitialExecutionCheck::deadline($state['inspection']['web_rows'],$state['inspection']['web_pages'],$c),
        'write_seconds'=>null,'authorizations'=>false,'intranet_required_for_executor'=>false,
        'pending'=>['INDEPENDENT_PRODUCTION_PINS','FROZEN_SOURCE_AND_RECHECK','BACKUP_RESTORE_AND_WRITERS_STOPPED','ORIGINAL_FISCAL_AND_PAYMENT_PROOF','RUNTIME_ACCEPTANCE','WRITE_RATE_MEASUREMENT']]);
    echo $done?"EXECUTION_CHECK_FINISHED\n":"EXECUTION_CHECK_IN_PROGRESS\n";
    // Reuse completed V2 evidence. No new cron/config and no fiscal recensus.
    // The separate report remains a read-only observation, never approval.
    if($done){
        try{
            $status=MigrationInitialReconciliationReport::observe($db,$map,$manifest,$privatePins,$hash,$base,$dir,$run,$c['budget_seconds']);
            echo "RECONCILIATION_".$status."\n";
        }catch(Throwable $e){
            $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
            MigrationLiveAnalysis::atomic($base.'/reconciliation-report.json',['format'=>MigrationInitialReconciliation::FORMAT,'status'=>'ERROR','go'=>'NO_GO','run'=>$run,'updated'=>gmdate('c'),'code'=>$code]);
            error_log('MIGRATION_RECONCILIATION '.$code);echo "RECONCILIATION_ERROR ".$code."\n";exit(1);
        }
    }
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    if($active)try{MigrationLiveAnalysis::atomic($base.'/execution-report.json',['format'=>MigrationInitialExecutionCheck::FORMAT,'status'=>'ERROR','go'=>'NO_GO','run'=>$run,'stage'=>$stage,'code'=>$code]);}catch(Throwable){}
    error_log('MIGRATION_EXECUTION_CHECK '.$stage.' '.$code);echo "EXECUTION_CHECK_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
