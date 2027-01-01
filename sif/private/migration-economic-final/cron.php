<?php
declare(strict_types=1);
// No HTTP. Default configuration is intentionally non-writing queue only.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$pay=dirname(__DIR__,2);$base=$pay.'/private/migration-economic-final-data';$lock=null;$out=null;$locked=false;
try{
    $old=$pay.'/private/migration';$cov=$pay.'/private/migration-coverage';$eco=$pay.'/private/migration-economics';
    require_once $old.'/lots/analysis-db.php';require_once $old.'/lots/initial-source.php';
    require_once $cov.'/audit-support.php';require_once $cov.'/coverage.php';
    require_once $eco.'/economic.php';require_once $eco.'/projection.php';require_once $eco.'/runtime.php';
    foreach(['batch','settlement','reconstruction','owners','schema','private-files','priority-documents','executor'] as $name)require_once __DIR__.'/'.$name.'.php';
    EconomicFinalFiles::dir($base,true);
    $cfg=EconomicFinalExecutor::config(__DIR__.'/economic-final.local.php');
    MigrationEconomic::keys($cfg,['operation','environment','run','census_run','review_batch_sha256','preview_sha256']);
    EconomicFinalBatch::need(in_array($cfg['operation'],['QUEUE','PREVIEW','APPLY','VERIFY'],true)
        &&in_array($cfg['environment'],['development','production'],true)
        &&MigrationLiveAnalysis::validRun($cfg['run'])&&MigrationLiveAnalysis::validRun($cfg['census_run']),'FINAL_CONFIG');
    // No implicit transition: QUEUE must have empty hashes, PREVIEW has no approval,
    // and APPLY needs an exact separate preview receipt from this run.
    $op=$cfg['operation'];EconomicFinalBatch::need(
        ($op==='QUEUE'&&$cfg['review_batch_sha256']===''&&$cfg['preview_sha256']==='')||
        ($op==='PREVIEW'&&MigrationEconomic::hex($cfg['review_batch_sha256'])&&$cfg['preview_sha256']==='')||
        (in_array($op,['APPLY','VERIFY'],true)&&MigrationEconomic::hex($cfg['review_batch_sha256'])&&MigrationEconomic::hex($cfg['preview_sha256'])),'FINAL_CONFIG_APPROVAL');
    $out=$base.'/'.$cfg['run'];EconomicFinalFiles::dir($out,true);
    EconomicFinalBatch::need(!is_link($base.'/lock'),'FINAL_LOCK');$lock=fopen($base.'/lock','c');
    EconomicFinalBatch::need(is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB),'FINAL_BUSY');$locked=true;
    $r=$op==='QUEUE'?EconomicFinalExecutor::queue($pay,$cfg,$out):EconomicFinalExecutor::run($pay,$cfg,$out);
    $r['run']=$cfg['run'];$h=EconomicFinalFiles::report($out,$r);echo 'ECONOMIC_FINAL_'.$r['status'].' '.$h.PHP_EOL;exit(0);
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():get_class($e);
    // Do not leak personal data, SQL values, credentials or misleading proof of rollback.
    if($out!==null&&$locked)try{EconomicFinalFiles::report($out,['format'=>'PRISMA_HISTORICAL_ECONOMIC_FINAL_V1',
        'status'=>'ERROR','code'=>$code,'operation'=>$cfg['operation']??null,'run'=>$cfg['run']??null,'environment'=>$cfg['environment']??null,'apply_authorized'=>false,
        'database_writes'=>($cfg['operation']??null)==='APPLY'?'VERIFY_JOURNAL_BEFORE_RETRY':0,'flags_changed'=>0,'time'=>time()]);}catch(Throwable){}
    fwrite(STDERR,'ECONOMIC_FINAL_ERROR '.$code.PHP_EOL);exit(1);
}

