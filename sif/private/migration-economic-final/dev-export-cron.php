<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$pay=dirname(__DIR__,2);$private=$pay.'/private';$old=$private.'/migration';$root=null;$lock=null;$locked=false;$db=[];$cfg=[];
try{
    require_once $old.'/lots/analysis-db.php';require_once $old.'/lots/initial-source.php';
    require_once $private.'/migration-coverage/audit-support.php';require_once $private.'/migration-coverage/coverage.php';
    foreach(['economic','runtime'] as $name)require_once $private.'/migration-economics/'.$name.'.php';
    foreach(['batch','private-files','executor','prepare'] as $name)require_once __DIR__.'/'.$name.'.php';
    $cfg=EconomicFinalExecutor::config(__DIR__.'/dev-export.local.php');
    MigrationEconomic::keys($cfg,['environment','run','budget_seconds']);
    EconomicLegacySource::need($cfg['environment']==='development'&&MigrationLiveAnalysis::validRun($cfg['run'])&&is_int($cfg['budget_seconds'])&&$cfg['budget_seconds']>=3&&$cfg['budget_seconds']<=20,'DEV_EXPORT_CONFIG');
    $base=$private.'/migration-economic-dev-export-data';EconomicFinalFiles::dir($base,true);
    $root=$base.'/'.$cfg['run'];EconomicFinalFiles::dir($root,true);
    EconomicLegacySource::need(!is_link($base.'/lock'),'DEV_EXPORT_LOCK');$lock=fopen($base.'/lock','c');
    EconomicLegacySource::need(is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB),'DEV_EXPORT_BUSY');$locked=true;
    [$db,$pins]=MigrationAnalysisDb::open(['source_mode'=>'import']);$d=$db['sif_dev'];
    EconomicLegacySource::need($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'DEV_EXPORT_READ_ONLY');
    $binding=MigrationEconomic::hash([$cfg,$pins,hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/legacy-source.php')]);
    // Two stable passes over the same bounded original claims. A changed
    // ledger requires a new run rather than an incomplete residual inference.
    $occupied=" FROM historical_invoice_legacy_coverage h WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND (EXISTS (SELECT 1 FROM payment_allocation a WHERE a.UUID_FACTURA=h.UUID_FACTURA) OR EXISTS (SELECT 1 FROM enrollment_fund_movement m WHERE m.UUID_FACTURA=h.UUID_FACTURA))";
    $ceiling=(int)$d->query("SELECT COALESCE(MAX(h.SOURCE_ID),0)".$occupied)->fetchColumn();
    $total=(int)$d->query("SELECT COUNT(DISTINCT h.SOURCE_ID)".$occupied)->fetchColumn();
    EconomicLegacySource::need($total<=MigrationEconomic::MAX_SOURCE,'DEV_EXPORT_LIMIT');
    // Unallocated historical payments can collide by IDPAG even without a
    // document edge. Preserve those families as residual exclusions.
    $orphans=EconomicLegacySource::read($d,"SELECT DISTINCT p.IDPAG FROM payment_transaction p WHERE p.IDPAG>0 AND NOT EXISTS (SELECT 1 FROM payment_allocation a JOIN historical_invoice_legacy_coverage h ON h.UUID_FACTURA=a.UUID_FACTURA AND h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' WHERE a.UUID_PAYMENT=p.UUID_PAYMENT) ORDER BY p.IDPAG");
    $orphans=array_map('intval',array_column($orphans,'IDPAG'));
    $file=$root.'/state.json';
    $s=is_file($file)?EconomicFinalFiles::json($file,67108864):['binding'=>$binding,'ceiling'=>$ceiling,'total'=>$total,'pass'=>1,'cursor'=>0,'processed'=>0,'graphs'=>[],'orphans'=>$orphans,'digest'=>str_repeat('0',64),'first'=>null,'finished'=>false];
    EconomicLegacySource::need($s['binding']===$binding&&$s['ceiling']===$ceiling&&$s['total']===$total&&$s['orphans']===$orphans,'DEV_EXPORT_CHANGED_NEW_RUN');
    $start=microtime(true);$steps=0;
    while(!$s['finished']&&$steps++<500&&microtime(true)-$start<$cfg['budget_seconds']){
        $rs=EconomicLegacySource::read($d,"SELECT DISTINCT h.SOURCE_ID".$occupied." AND h.SOURCE_ID>? AND h.SOURCE_ID<=? ORDER BY h.SOURCE_ID LIMIT 1",[$s['cursor'],$ceiling]);
        if(!$rs){
            EconomicLegacySource::need($s['processed']===$total,'DEV_EXPORT_COUNT');
            if($s['pass']===1){$s['first']=$s['digest'];$s['pass']=2;$s['cursor']=0;$s['processed']=0;$s['digest']=str_repeat('0',64);continue;}
            EconomicLegacySource::need($s['first']===$s['digest'],'DEV_EXPORT_CHANGED_NEW_RUN');
            $s['artifact']=EconomicFinalFiles::save($root,['format'=>EconomicLegacySource::FORMAT,'environment'=>'development','run'=>$cfg['run'],
                'stable_two_passes'=>true,'claim_ceiling'=>$ceiling,'claim_count'=>$total,'digest'=>$s['digest'],'graphs'=>$s['graphs'],'orphan_idpags'=>$orphans,
                'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false]);$s['finished']=true;break;
        }
        $id=MigrationEconomic::dbId($rs[0]['SOURCE_ID']);$claims=MigrationCoverageSupport::coverage($d,[$id])[$id]??[];
        try{$graph=count($claims)===1?EconomicLegacySource::devGraph($d,$id,$claims[0]):['hold'=>'DEV_DOCUMENT_CLAIM'];}
        catch(DomainException $e){$graph=['hold'=>EconomicFinalPreparation::code($e)];}
        $s['digest']=MigrationEconomic::hash([$s['digest'],$id,$graph]);
        if($s['pass']===1&&$graph!==null)$s['graphs'][$id]=$graph;
        $s['cursor']=$id;$s['processed']++;
    }
    MigrationLiveAnalysis::atomic($file,$s);
    EconomicFinalFiles::report($root,['format'=>EconomicLegacySource::FORMAT,'environment'=>'development','run'=>$cfg['run'],'status'=>$s['finished']?'FINISHED':'IN_PROGRESS',
        'processed'=>($s['pass']-1)*$total+$s['processed'],'total'=>2*$total,'phase'=>'PASS_'.$s['pass'],'graphs'=>count($s['graphs']),
        'holds'=>array_count_values(array_column($s['graphs'],'hold')),'artifact'=>$s['artifact']??null,'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false,'updated_utc'=>gmdate('c')]);
    echo 'ECONOMIC_DEV_EXPORT_'.($s['finished']?'FINISHED':'IN_PROGRESS').PHP_EOL;exit(0);
}catch(Throwable $e){
    $code=class_exists('EconomicFinalPreparation')?EconomicFinalPreparation::code($e):'DEV_EXPORT_BOOT';
    if($locked&&$root)try{EconomicFinalFiles::report($root,['format'=>'PRISMA_DEV_ECONOMIC_INCREMENT_V1','environment'=>'development','run'=>$cfg['run'],'status'=>'ERROR','code'=>$code,'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false]);}catch(Throwable){}
    fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
