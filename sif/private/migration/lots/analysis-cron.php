<?php
declare(strict_types=1);
// Cron manual/hosting, PHP sense arguments. Never loads local.php or an executor.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require __DIR__.'/analysis-db.php';
$lock=null;$directory=MigrationLiveAnalysis::path();
try{
    $parent=dirname($directory);
    foreach([$parent,$directory] as $d){
        MigrationLiveAnalysis::check(!is_link($d),'PATH');
        if(!is_dir($d))MigrationLiveAnalysis::check(mkdir($d,0700),'PATH');
    }
    MigrationLiveAnalysis::check(realpath($directory)===$directory&&!is_link($directory.'/analysis.lock'),'PATH');
    $lock=fopen($directory.'/analysis.lock','c');
    MigrationLiveAnalysis::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "ANALYSIS_BUSY\n";exit;}
    $started=microtime(true);
    $cfgFile=__DIR__.'/analysis.local.php';
    MigrationLiveAnalysis::check(is_file($cfgFile)&&!is_link($cfgFile),'SOURCE_CONFIG');
    $c=require $cfgFile;MigrationLiveAnalysis::validate($c);
    $map=MigrationLiveAnalysis::map();$mode=MigrationLiveAnalysis::sourceMode($c);$manifest=null;$importDir=null;
    if($mode==='direct-existing-account')MigrationLiveAnalysis::sourceConfigPrivate($cfgFile);
    $statePath=$directory.'/state.json';
    MigrationLiveAnalysis::check(!is_link($statePath),'PATH');
    $old=is_file($statePath)?json_decode(file_get_contents($statePath),true,64,JSON_THROW_ON_ERROR):null;
    $sameRun=is_array($old)&&($old['run']??null)===$c['run']&&($old['version']??null)===MigrationLiveAnalysis::VERSION;
    if($mode==='import'){
        require_once __DIR__.'/source-digest.php';
        $importDir=MigrationSourceDigest::directory('source-import',$c['source_run']);
        $manifest=MigrationSourceDigest::load($importDir,$c['source_run'],$map);
    }
    if($sameRun)MigrationLiveAnalysis::check(($old['source_mode']??'direct')===$mode&&($mode!=='import'||($old['pins']['source_manifest']??null)===$manifest['manifest_hash']),'PIN_CHANGED');
    // Keep an already completed report; no database connections on subsequent cron runs.
    if($sameRun)MigrationLiveAnalysis::check(($old['map_hash']??null)===hash('sha256',json_encode($map,JSON_THROW_ON_ERROR)),'PIN_CHANGED');
    if($sameRun&&($old['phase']??null)==='finished'){
        $finishedReport=MigrationLiveAnalysis::report($old,$c);
        MigrationLiveAnalysis::atomic($directory.'/report.json',$finishedReport);
        if(is_file($directory.'/error.json'))unlink($directory.'/error.json');
        // One existing cron is sufficient. Never double the reading budget of
        // the initial scan: preparation starts on the NEXT completed-run tick.
        // No executor, no grants or flags; the preparation cron reacquires the
        // analysis lock and independently checks run, pins and READ ONLY.
        $next=__DIR__.'/preparation-cron.php';
        if($finishedReport['complete']&&in_array($mode,['direct','direct-existing-account'],true)
            &&is_file($next)&&!is_link($next)){
            flock($lock,LOCK_UN);fclose($lock);$lock=null;
            (static function(int $argc,string $next):void{require $next;})($argc,$next);
            exit;
        }
        echo "ANALYSIS_FINISHED\n";exit;
    }
    [$db,$pins]=MigrationAnalysisDb::open($c);
    if($mode==='import')$pins['source_manifest']=$manifest['manifest_hash'];
    if($sameRun){$state=$old;MigrationLiveAnalysis::check($pins===$state['pins']&&array_keys($map)===array_keys($state['tables']),'PIN_CHANGED');}
    else{
        $inventory=MigrationAnalysisDb::inventory($db);
        if($mode==='import')$inventory=['gestio'=>$manifest['inventory']]+$inventory;
        $state=MigrationAnalysisDb::initial($c['run'],$map,$inventory,$pins);$state['source_mode']=$mode;
        if($mode==='import')$state['source_capture']=['run'=>$manifest['run'],'started'=>$manifest['started'],'finished'=>$manifest['finished']];
    }
    do{
        if($mode==='import')MigrationSourceDigest::advance($state,$db,$map,$importDir,$manifest,$c['batch_rows']);
        else MigrationAnalysisDb::advance($state,$db,$map,$c['batch_rows']);
        $state['observed_at']=gmdate('c');
        MigrationLiveAnalysis::atomic($statePath,$state);
    }while($state['phase']!=='finished'&&microtime(true)-$started<$c['budget_seconds']);
    MigrationLiveAnalysis::atomic($directory.'/report.json',MigrationLiveAnalysis::report($state,$c));
    if(is_file($directory.'/error.json'))unlink($directory.'/error.json');
    echo $state['phase']==='finished'?"ANALYSIS_FINISHED\n":"ANALYSIS_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=MigrationAnalysisDb::error($e);
    if(is_resource($lock)&&is_dir($directory)&&!is_link($directory)){
        try{MigrationLiveAnalysis::atomic($directory.'/error.json',['code'=>$code,'updated'=>gmdate('c')]);}catch(Throwable){}
    }
    fwrite(STDERR,$code."\n");exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
