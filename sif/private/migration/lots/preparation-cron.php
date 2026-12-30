<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
if(!defined('PRISMA_MIGRATION_ANALYSIS'))define('PRISMA_MIGRATION_ANALYSIS',true);
if(!defined('PRISMA_BATCH_PRIVATE'))define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$analysisLock=null;$lock=null;$baseLock=null;
$base=dirname(__DIR__,2).'/migration-data/preparation-live';
$stage='BOOTSTRAP';$run=null;$statusActive=false;$statusDone=false;
// All status fields are fixed operational codes, valid run identifiers and
// counts only, never raw exception text, SQL, keys, credentials or grants.
$status=static function(string $state,string $stage,?string $code=null,array $progress=[])use($base,&$run):void{
    MigrationLiveAnalysis::atomic($base.'/status.json',[
        'format'=>'MIGRATION_PREPARATION_STATUS_V1','status'=>$state,'stage'=>$stage,
        'code'=>$code,'run'=>$run,'updated'=>gmdate('c'),'progress'=>$progress,'go'=>'NO_GO'
    ]);
};
$progress=static function(array $s):array{return [
    'done_tables'=>count(array_filter($s['tables'],fn($t)=>$t['complete'])),
    'page_lots'=>count($s['pages']),'group_lots'=>count($s['group_files']),
    'shards'=>$s['shard'],'phase'=>$s['phase']
];};
// The last heartbeat remains available even if PHP/hosting kills the request.
// Catchable fatals after acquiring the global lock also get a fixed code.
register_shutdown_function(static function()use(&$statusActive,&$statusDone,&$stage,$status):void{
    if(!$statusActive||$statusDone)return;
    $last=error_get_last();
    if(is_array($last)&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true)){
        try{$status('ERROR',$stage,'PREPARATION_INTERRUPTED');}catch(Throwable){}
        error_log('MIGRATION_PREPARATION_ERROR code=PREPARATION_INTERRUPTED stage='.$stage);
    }
});
try{
    require_once __DIR__.'/analysis-core.php';
    // Establish a private diagnostic destination BEFORE any config, run or DB
    // checks; don't require the run-specific lock to record bootstrap failures.
    $stage='PRIVATE_DIRECTORY';
    $parent=dirname($base);
    MigrationLiveAnalysis::check(is_dir($parent)&&!is_link($parent)&&realpath($parent)===$parent&&!is_link($base),'PATH');
    if(!is_dir($base))MigrationLiveAnalysis::check(mkdir($base,0700),'PATH');
    clearstatcache(true,$base);$perms=fileperms($base);
    MigrationLiveAnalysis::check(realpath($base)===$base&&is_int($perms)&&($perms&0077)===0&&!is_link($base.'/preparation.lock'),'PATH');
    $baseLock=fopen($base.'/preparation.lock','c');MigrationLiveAnalysis::check(is_resource($baseLock),'PATH');
    if(!flock($baseLock,LOCK_EX|LOCK_NB)){echo "PREPARATION_BUSY\n";exit;}
    $statusActive=true;$stage='LOAD_PREPARATION';$status('RUNNING',$stage);
    $priorDiagnostic=MigrationLiveAnalysis::path().'/preparation-status.json';
    if(is_file($priorDiagnostic)&&!is_link($priorDiagnostic)&&realpath(dirname($priorDiagnostic))===dirname($priorDiagnostic))unlink($priorDiagnostic);
    require_once __DIR__.'/preparation.php';
    $stage='CONFIGURATION';$status('RUNNING',$stage);
    $config=__DIR__.'/analysis.local.php';
    MigrationPreparation::check(is_file($config)&&!is_link($config),'SOURCE_CONFIG');
    MigrationLiveAnalysis::sourceConfigPrivate($config);
    $c=require $config;MigrationLiveAnalysis::validate($c);
    $run=$c['run'];
    MigrationPreparation::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'SOURCE_CONFIG');
    $stage='ANALYSIS_LOCK';$status('RUNNING',$stage);
    $analysis=MigrationLiveAnalysis::path();
    MigrationPreparation::check(!is_link($analysis.'/analysis.lock')&&is_file($analysis.'/analysis.lock'),'PATH');
    $analysisLock=fopen($analysis.'/analysis.lock','c');
    MigrationPreparation::check(is_resource($analysisLock),'PATH');
    if(!flock($analysisLock,LOCK_EX|LOCK_NB)){$status('BUSY',$stage,'PREPARATION_BUSY');$statusDone=true;echo "PREPARATION_BUSY\n";exit;}
    $stage='VALIDATE_INVENTORY';$status('RUNNING',$stage);
    $report=MigrationLiveAnalysis::readReport();
    MigrationPreparation::check($report&&$report['complete']&&$report['run']===$c['run'],'ANALYSIS_REQUIRED');
    $old=MigrationPreparation::read($analysis.'/state.json');
    $map=MigrationLiveAnalysis::map();
    MigrationPreparation::check(($old['phase']??null)==='finished'&&$old['run']===$c['run']&&$old['map_hash']===MigrationPreparation::hash($map),'ANALYSIS_REQUIRED');
    $stage='RESUME_STATE';$status('RUNNING',$stage);
    $dir=$base.'/'.$c['run'];MigrationPreparation::privateDir($dir);
    MigrationPreparation::check(!is_link($dir.'/lock'),'PATH');$lock=fopen($dir.'/lock','c');
    MigrationPreparation::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){$status('BUSY',$stage,'PREPARATION_BUSY');$statusDone=true;echo "PREPARATION_BUSY\n";exit;}
    $path=$dir.'/state.json';
    MigrationPreparation::check(!is_link($path),'PATH');
    $s=is_file($path)?MigrationPreparation::read($path):null;
    if($s!==null)MigrationPreparation::check($s['format']===MigrationPreparation::FORMAT&&$s['version']===MigrationPreparation::VERSION
        &&$s['run']===$c['run']&&$s['map_hash']===MigrationPreparation::hash($map)&&$s['batch_rows']===$c['batch_rows']
        &&$s['source_mode']===MigrationLiveAnalysis::sourceMode($c)&&$s['pins']===$old['pins'],'PIN_CHANGED');
    if($s===null||$s['phase']!=='finished'){
        $started=microtime(true);
        $stage='CONNECT_READ_ONLY';$status('RUNNING',$stage,null,$s===null?[]:$progress($s));
        [$db,$pins]=MigrationAnalysisDb::open($c);
        MigrationPreparation::check($pins===$old['pins'],'PIN_CHANGED');
        $stage='CHECK_STRUCTURES';$status('RUNNING',$stage);
        $structures=MigrationPreparation::structures($db['web_dev']);
        if($s!==null)MigrationPreparation::check($s['structures']===$structures,'PIN_CHANGED');
        $s??=MigrationPreparation::init($c,$map,$pins,$structures);
        // Persist an aggregate even before the first database page; the panel
        // no longer says "no report" after the reading job has started.
        MigrationLiveAnalysis::atomic($path,$s);
        MigrationLiveAnalysis::atomic($base.'/report.json',MigrationPreparation::report($s,$c));
        $lastStage='';
        do{
            $stage=match($s['phase']){'scan'=>'SCAN','groups'=>'GROUPS','seal'=>'SEAL',default=>'PREPARATION_INVALID'};
            if($stage!==$lastStage){$status('RUNNING',$stage,null,$progress($s));$lastStage=$stage;}
            MigrationPreparation::advance($s,$db,$map,$dir);
            MigrationLiveAnalysis::atomic($path,$s);
        }while($s['phase']!=='finished'&&microtime(true)-$started<$c['budget_seconds']);
    }
    $stage='PUBLISH_REPORT';
    $summary=MigrationPreparation::report($s,$c);
    MigrationLiveAnalysis::atomic($base.'/report.json',$summary);
    if(is_file($base.'/error.json')&&!is_link($base.'/error.json'))unlink($base.'/error.json');
    $finished=$summary['phase']==='finished';
    $status($finished?'FINISHED':'IN_PROGRESS',$finished?'COMPLETE':strtoupper($summary['phase']),null,$progress($s));
    $statusDone=true;
    echo $finished?"PREPARATION_FINISHED\n":"PREPARATION_IN_PROGRESS\n";
}catch(Throwable $e){
    $allowed=['ANALYSIS_REQUIRED','PREPARATION_INVALID','PREPARATION_FILE','PREPARATION_HASH','PATH','CATALOG','STATE_WRITE'];
    $code=$e instanceof DomainException&&in_array($e->getMessage(),$allowed,true)?$e->getMessage():
        (class_exists('MigrationAnalysisDb',false)?MigrationAnalysisDb::error($e):'PREPARATION_BOOTSTRAP');
    $recorded=false;
    if($statusActive){
        try{
            MigrationLiveAnalysis::atomic($base.'/error.json',['code'=>$code,'stage'=>$stage,'run'=>$run,'updated'=>gmdate('c')]);
            $status('ERROR',$stage,$code);$recorded=true;
        }catch(Throwable){}
    }
    // If even preparation-live cannot be created or secured, the previous
    // analysis directory is a safe established diagnostic destination.
    if(!$recorded&&class_exists('MigrationLiveAnalysis',false)){
        try{
            $fallback=MigrationLiveAnalysis::path();
            MigrationLiveAnalysis::check(is_dir($fallback)&&!is_link($fallback)&&realpath($fallback)===$fallback,'PATH');
            MigrationLiveAnalysis::atomic($fallback.'/preparation-status.json',[
                'format'=>'MIGRATION_PREPARATION_STATUS_V1','status'=>'ERROR','stage'=>$stage,
                'code'=>$code,'run'=>$run,'updated'=>gmdate('c'),'progress'=>[],'go'=>'NO_GO'
            ]);
        }catch(Throwable){}
    }
    $statusDone=true;
    // Some hosting cron interfaces display stdout only.
    echo 'PREPARATION_ERROR '.$code.' '.$stage."\n";
    error_log('MIGRATION_PREPARATION_ERROR code='.$code.' stage='.$stage);
    exit(1);
}finally{
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
    if(is_resource($analysisLock)){flock($analysisLock,LOCK_UN);fclose($analysisLock);}
    if(is_resource($baseLock)){flock($baseLock,LOCK_UN);fclose($baseLock);}
}
