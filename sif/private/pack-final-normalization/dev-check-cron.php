<?php
declare(strict_types=1);
// Only PAY DEV private CLI. No production config, permissions, DDL, APPLY,
// payment endpoints, commits or flag changes. Database data is read-only.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
ini_set('display_errors','0');umask(0077);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
$pay=dirname(__DIR__,2);$lots=dirname(__DIR__).'/migration/lots';
$base=$pay.'/private/pack-final-dev-check-data';$lock=null;$raw=[];$state=null;$stage='BOOT';$ownsLock=false;$runtimeChecks=[];
try{
    require_once $lots.'/analysis-db.php';
    require_once $lots.'/initial-source.php';
    require_once $lots.'/preparation.php';
    require_once __DIR__.'/dev-check.php';
    MigrationPreparation::privateDir($base);
    PackFinalPlan::check(!is_link($base.'/lock'),'DEV_CHECK_LOCK');
    $lock=fopen($base.'/lock','c');PackFinalPlan::check(is_resource($lock),'DEV_CHECK_LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "PACK_DEV_CHECK_BUSY\n";exit;}
    $ownsLock=true;$stage='RUNTIME_ENV';
    require_once $pay.'/config/load-runtime-secrets.php';
    $runtimeChecks['environment_is_development']=getenv('SIF_ENV')==='development';
    PackFinalPlan::check($runtimeChecks['environment_is_development'],'DEV_CHECK_ENV_NOT_DEVELOPMENT');
    $stage='RUNTIME_CONFIG';
    require_once $pay.'/src/autoload.php';
    require_once dirname(__DIR__).'/migration/incremental-dev/panell/web-scope.php';
    $cfg=(static function($root){return require $root.'/config/sif.php';})($pay);
    $runtimeChecks+=PackFinalDevCheck::runtimePolicy(getenv('SIF_ENV'),$cfg,getenv('SIF_AEAT_PRODUCTION_ENABLED'));
    $stage='DB_SCOPE';
    $bundles=PackFinalDevCheck::connectionBundles($cfg,MigrationAnalysisDb::bundle('SIF_LEGACY_HISTORY_DB_'));
    $pins=[];
    foreach($bundles as $schema=>$bundle){
        // No migration-owner open()/writer factory; local DEV identities only.
        $stage='DB_CONNECT_'.strtoupper($schema);
        $raw[$schema]=MigrationAnalysisDb::connect($bundle,$schema);
        $stage='DB_READ_ONLY_'.strtoupper($schema);
        $pins[$schema]=MigrationAnalysisDb::prepareRead($raw[$schema],$schema);
    }
    unset($bundles,$bundle,$cfg);
    $stage='DB_SNAPSHOT';$clock=null;
    foreach(['gestio_dev','web_dev','sif_dev'] as $schema){
        $d=$raw[$schema];
        PackFinalPlan::check($d->query('SELECT DATABASE()')->fetchColumn()===$schema&&!$d->inTransaction(),'DEV_CHECK_SCHEMA');
        $zone=$d->query("SELECT CONCAT(@@session.time_zone,'|',@@system_time_zone)")->fetchColumn();
        PackFinalPlan::check(is_string($zone)&&($clock===null||$clock===$zone),'DEV_CHECK_CLOCK');$clock=$zone;
        PackFinalPlan::check($d->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')!==false&&$d->inTransaction(),'DEV_CHECK_READ_ONLY');
    }
    $db=['gestio'=>$raw['gestio_dev'],'web'=>$raw['web_dev'],'factures'=>$raw['sif_dev']];
    $stage='SCHEMA';$tables=['inscripcions','curs','preu','packs','info_pack'];
    $source=true;
    foreach($tables as $t){
        PackFinalPlan::check(PackFinalReconciliation::table($db['web'],$t),'DEV_WEB_STRUCTURE_MISSING');
        if(!PackFinalReconciliation::table($db['gestio'],$t))$source=false;
    }
    $owner=PackFinalReconciliation::table($db['web'],'prisma_web_origin');
    $webJournal=PackFinalReconciliation::table($db['web'],'pack_final_normalization_journal');
    $sifJournal=PackFinalReconciliation::table($db['factures'],'pack_final_normalization_journal');
    $spec=MigrationLiveAnalysis::map()['inscripcions'];
    $files=[__FILE__,__DIR__.'/dev-check.php',__DIR__.'/reader.php',__DIR__.'/plan.php',__DIR__.'/executor.php',__DIR__.'/reconcile.php',
        dirname(__DIR__).'/checkout-release/inc/PackEnrollmentMoneyAllocator.php',dirname(__DIR__).'/checkout-release/inc/PackNormalizedCommercialSnapshot.php'];
    $binding=PackFinalPlan::hash([$pins,$spec,$source,$owner,$webJournal,$sifJournal,array_map(static fn($f)=>hash_file('sha256',$f),$files)]);
    $p=$base.'/state.json';
    $state=is_file($p)?MigrationPreparation::read($p):['binding'=>$binding,'cursor'=>0,'seen'=>0,'status_counts'=>[],'fiscal_counts'=>[],'checkout_counts'=>[],
        'source_counts'=>[],'claim_counts'=>[],'journal_counts'=>[],'reasons'=>[],'samples'=>[],'transfers'=>0,'finished'=>false];
    PackFinalPlan::check($state['binding']===$binding,'DEV_CHECK_NEW_RUN_REQUIRED');
    $stage='OBSERVE';$start=microtime(true);
    if(!$state['finished']){
        $ids=PackFinalReader::census($db['web'],$state['cursor']);
        foreach($ids as $id){
            $v=PackFinalDevCheck::observe($db,$id,$spec['cols'],$source,$owner);
            $v['journal']=PackFinalDevCheck::journals($db,$id,$webJournal,$sifJournal);
            foreach(['preview'=>'status_counts','fiscal'=>'fiscal_counts','checkout'=>'checkout_counts','source'=>'source_counts','original_claim'=>'claim_counts','journal'=>'journal_counts','reason'=>'reasons'] as $field=>$count){
                if(isset($v[$field])){$key=$v[$field];$state[$count][$key]=($state[$count][$key]??0)+1;}
            }
            if(isset($v['reason'])&&count($state['samples'])<30)$state['samples'][]=['idpag'=>$id,'reason'=>$v['reason']];
            $state['transfers']+=$v['transfers']??0;++$state['seen'];$state['cursor']=$id;
            if(microtime(true)-$start>=10)break;
        }
        if(!$ids)$state['finished']=true;
        MigrationLiveAnalysis::atomic($p,$state);
    }
    $report=$state;unset($report['binding']);
    $report+=['format'=>'PACK_FINAL_DEV_READ_ONLY_V1','status'=>$state['finished']?'FINISHED':'IN_PROGRESS',
        'environment'=>'development','runtime_checks'=>$runtimeChecks,'schemas'=>['gestio_dev','web_dev','sif_dev'],'source_catalog_available'=>$source,
        'legacy_session_clock'=>$clock,'web_origin_table'=>$owner,'web_normalization_journal'=>$webJournal,'sif_normalization_journal'=>$sifJournal,
        'no_idpag'=>PackFinalReader::noKey($db['web']),'database_writes'=>0,'flags_changed'=>0,'apply_executed'=>false,
        'reconciliation_scope'=>'IN_MEMORY_PROJECTION_OF_OBSERVED_DEV_GRAPH','go'=>'NO_GO','updated_utc'=>gmdate('c')];
    MigrationLiveAnalysis::atomic($base.'/report.json',$report);echo 'PACK_DEV_CHECK '.$report['status']."\n";
}catch(Throwable $e){
    $reason=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage())?$e->getMessage():($e instanceof PDOException?'PDO_'.(int)($e->errorInfo[1]??0):'DEV_CHECK_RUNTIME_ERROR');
    if($ownsLock)try{MigrationLiveAnalysis::atomic($base.'/report.json',['format'=>'PACK_FINAL_DEV_READ_ONLY_V1','status'=>'ERROR','stage'=>$stage,'reason'=>$reason,'runtime_checks'=>$runtimeChecks,'database_writes'=>0,'flags_changed'=>0,'apply_executed'=>false]);}catch(Throwable){}
    echo 'PACK_DEV_CHECK_ERROR '.$reason."\n";exit(1);
}finally{
    foreach($raw as $d)if($d->inTransaction())$d->rollBack();
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
