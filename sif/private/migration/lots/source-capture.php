<?php
declare(strict_types=1);
// Independent production-side reader, no PAY bootstrap, no business workers.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require __DIR__.'/source-digest.php';
$lock=null;
try{
    $cfg=__DIR__.'/source.local.php';MigrationLiveAnalysis::check(is_file($cfg)&&!is_link($cfg),'SOURCE_CONFIG');$c=require $cfg;
    MigrationLiveAnalysis::check(is_array($c)&&($c['host_role']??null)==='pay.prisma.cat'&&in_array(getenv('SIF_ENV'),[false,'','production'],true),'SOURCE_ROLE');
    MigrationLiveAnalysis::check(MigrationLiveAnalysis::validRun($c['run']??null)&&is_int($c['batch_rows']??null)&&$c['batch_rows']>=1&&$c['batch_rows']<=500&&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=1&&$c['budget_seconds']<=20,'CONFIG');
    // Read the explicit credentials ONLY on the source host. They may be the
    // existing application account. No grant changes or writes are permitted here.
    $source=$c['source']??[];MigrationLiveAnalysis::sourceDsn($source);
    $dir=MigrationSourceDigest::directory('source-export',$c['run'],true);$work=MigrationSourceDigest::directory('source-state',$c['run'],true);
    MigrationLiveAnalysis::check(!is_link($work.'/capture.lock')&&!is_link($work.'/state.json'),'PATH');
    $lock=fopen($work.'/capture.lock','c');MigrationLiveAnalysis::check(is_resource($lock),'PATH');if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SOURCE_BUSY\n";exit;}
    $started=microtime(true);$map=MigrationLiveAnalysis::map();$statePath=$work.'/state.json';
    $state=is_file($statePath)?json_decode(file_get_contents($statePath),true,64,JSON_THROW_ON_ERROR):null;
    if($state!==null)MigrationLiveAnalysis::check(is_array($state)&&($state['run']??null)===$c['run']&&($state['format']??null)===MigrationLiveAnalysis::SOURCE_FORMAT&&($state['map_hash']??null)===hash('sha256',json_encode($map,JSON_THROW_ON_ERROR)),'PIN_CHANGED');
    MigrationLiveAnalysis::check(!is_link($dir.'/manifest.json')&&(!is_file($dir.'/manifest.json')||(is_array($state)&&is_string($state['finished']??null))),'SOURCE_MANIFEST');
    if(is_array($state)&&is_string($state['finished']??null)){
        if(!is_file($dir.'/manifest.json'))MigrationLiveAnalysis::atomic($dir.'/manifest.json',MigrationSourceDigest::manifest($state));echo "SOURCE_FINISHED\n";exit;
    }
    $db=MigrationAnalysisDb::connect($source,'gestio',(string)($c['source_ca']??''));$pin=MigrationAnalysisDb::prepareRead($db,'gestio');
    if($state===null)$state=MigrationSourceDigest::initial($c['run'],$map,MigrationAnalysisDb::inventory(['gestio'=>$db])['gestio'],$pin);
    else MigrationLiveAnalysis::check($state['pin']===$pin,'PIN_CHANGED');
    do{MigrationSourceDigest::captureStep($state,$db,$map,$dir,$c['batch_rows']);MigrationLiveAnalysis::atomic($statePath,$state);}
    while($state['finished']===null&&microtime(true)-$started<$c['budget_seconds']);
    if($state['finished']!==null)MigrationLiveAnalysis::atomic($dir.'/manifest.json',MigrationSourceDigest::manifest($state));
    echo $state['finished']!==null?"SOURCE_FINISHED\n":"SOURCE_IN_PROGRESS\n";
}catch(Throwable $e){fwrite(STDERR,MigrationAnalysisDb::error($e)."\n");exit(1);}
finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
