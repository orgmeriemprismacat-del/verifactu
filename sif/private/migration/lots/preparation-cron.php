<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require __DIR__.'/preparation.php';
$analysisLock=null;$lock=null;$base=dirname(__DIR__,2).'/migration-data/preparation-live';
try{
    $config=__DIR__.'/analysis.local.php';
    MigrationPreparation::check(is_file($config)&&!is_link($config),'SOURCE_CONFIG');
    MigrationLiveAnalysis::sourceConfigPrivate($config);
    $c=require $config;MigrationLiveAnalysis::validate($c);
    MigrationPreparation::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'SOURCE_CONFIG');
    $analysis=MigrationLiveAnalysis::path();
    MigrationPreparation::check(!is_link($analysis.'/analysis.lock')&&is_file($analysis.'/analysis.lock'),'PATH');
    $analysisLock=fopen($analysis.'/analysis.lock','c');
    MigrationPreparation::check(is_resource($analysisLock),'PATH');
    if(!flock($analysisLock,LOCK_EX|LOCK_NB)){echo "PREPARATION_BUSY\n";exit;}
    $report=MigrationLiveAnalysis::readReport();
    MigrationPreparation::check($report&&$report['complete']&&$report['run']===$c['run'],'ANALYSIS_REQUIRED');
    $old=MigrationPreparation::read($analysis.'/state.json');
    $map=MigrationLiveAnalysis::map();
    MigrationPreparation::check(($old['phase']??null)==='finished'&&$old['run']===$c['run']&&$old['map_hash']===MigrationPreparation::hash($map),'ANALYSIS_REQUIRED');
    MigrationPreparation::privateDir($base);$dir=$base.'/'.$c['run'];MigrationPreparation::privateDir($dir);
    MigrationPreparation::check(!is_link($dir.'/lock'),'PATH');$lock=fopen($dir.'/lock','c');
    MigrationPreparation::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "PREPARATION_BUSY\n";exit;}
    $path=$dir.'/state.json';
    $s=is_file($path)?MigrationPreparation::read($path):null;
    if($s!==null)MigrationPreparation::check($s['format']===MigrationPreparation::FORMAT&&$s['version']===MigrationPreparation::VERSION
        &&$s['run']===$c['run']&&$s['map_hash']===MigrationPreparation::hash($map)&&$s['batch_rows']===$c['batch_rows']
        &&$s['source_mode']===MigrationLiveAnalysis::sourceMode($c)&&$s['pins']===$old['pins'],'PIN_CHANGED');
    if($s===null||$s['phase']!=='finished'){
        $started=microtime(true);
        // Existing connection/pin/read-only/TLS guards; no destination PROD connections.
        [$db,$pins]=MigrationAnalysisDb::open($c);
        MigrationPreparation::check($pins===$old['pins'],'PIN_CHANGED');
        $structures=MigrationPreparation::structures($db['web_dev']);
        if($s!==null)MigrationPreparation::check($s['structures']===$structures,'PIN_CHANGED');
        $s??=MigrationPreparation::init($c,$map,$pins,$structures);
        do{
            MigrationPreparation::advance($s,$db,$map,$dir);
            MigrationLiveAnalysis::atomic($path,$s);
        }while($s['phase']!=='finished'&&microtime(true)-$started<$c['budget_seconds']);
    }
    $summary=MigrationPreparation::report($s,$c);
    MigrationLiveAnalysis::atomic($base.'/report.json',$summary);
    if(is_file($base.'/error.json')&&!is_link($base.'/error.json'))unlink($base.'/error.json');
    echo $summary['phase']==='finished'?"PREPARATION_FINISHED\n":"PREPARATION_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&in_array($e->getMessage(),['ANALYSIS_REQUIRED','PREPARATION_INVALID','PREPARATION_FILE','PREPARATION_HASH'],true)?$e->getMessage():MigrationAnalysisDb::error($e);
    if(is_resource($lock)&&!is_link($base)&&is_dir($base)){try{MigrationLiveAnalysis::atomic($base.'/error.json',['code'=>$code,'updated'=>gmdate('c')]);}catch(Throwable){}}
    fwrite(STDERR,$code."\n");exit(1);
}finally{
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
    if(is_resource($analysisLock)){flock($analysisLock,LOCK_UN);fclose($analysisLock);}
}
