<?php
declare(strict_types=1);
// Provisional planning only. No canonical proofs, permits or writer calls.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$db=[];$cfg=[];$s=null;
try{
    require dirname(__DIR__).'/migration-dev-graph/bootstrap.php';
    require __DIR__.'/review.php';
    require $private.'/migration-economic-final/prepare.php';
    $cfg=devGraphConfig(__DIR__.'/stage.local.php','production');
    MigrationResidualReview::need(MigrationLiveAnalysis::validRun($cfg['queue_run']??null)&&MigrationEconomic::hex($cfg['queue_report_sha256']??null)&&is_array($cfg['ca']??null),'RESIDUAL_STAGE_CONFIG');
    [$root,$lock]=devGraphLock($private,'migration-residual-stage-data',$cfg['run']);
    [$queueDir,$queue,$census]=EconomicFinalPreparation::source($pay,$cfg);
    require_once $pay.'/config/load-runtime-secrets.php';
    MigrationLiveAnalysis::sourceConfigPrivate($old.'/produccio/config.php');$engine=require $old.'/produccio/config.php';
    $runtime=require $pay.'/config/sif.php';
    MigrationResidualReview::need(($engine['sif_root']??null)===$pay&&MigrationEconomic::hex($engine['snapshot']??null),'RESIDUAL_STAGE_PIN');
    [$db,$pins]=MigrationCoverageSupport::connect($engine,$runtime,$cfg,'LEGACY');
    $upper=MigrationEconomic::id($census['source_max_id']);
    $binding=DevHistoricalGraph::hash([$cfg,$engine['snapshot'],$pins,$upper,hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/review.php'),hash_file('sha256',$private.'/migration-economic-final/prepare.php')]);
    $file=$root.'/state.json';
    if(is_file($file)){
        $s=EconomicFinalFiles::json($file,67108864);MigrationResidualReview::need(($s['binding']??null)===$binding,'RESIDUAL_STAGE_NEW_RUN');
    }else{
        $total=(int)MigrationCoverageSupport::read($db['gestio'],'SELECT COUNT(*) AS n FROM factures WHERE id<=?',[$upper])[0]['n'];
        $s=['binding'=>$binding,'cursor'=>0,'processed'=>0,'total'=>$total,'counts'=>[],'priority_counts'=>[],'priority_actions'=>[],'pages'=>[],'finished'=>false];
    }
    $end=microtime(true)+$cfg['budget_seconds'];
    while(!$s['finished']&&microtime(true)<$end){
        $page=MigrationCoverageSupport::read($db['gestio'],'SELECT * FROM factures WHERE id>? AND id<=? ORDER BY id LIMIT 250',[$s['cursor'],$upper]);
        if(!$page){
            MigrationResidualReview::need($s['processed']===$s['total'],'RESIDUAL_STAGE_SOURCE_COUNT_CHANGED');
            $s['finished']=true;break;
        }
        $ids=array_map('intval',array_column($page,'id'));
        $coverage=MigrationCoverageSupport::coverage($db['factures'],$ids);
        $uuids=[];foreach($coverage as $rows)foreach($rows as $v)if(!empty($v['UUID_FACTURA']))$uuids[]=$v['UUID_FACTURA'];
        $allocated=array_fill_keys(array_column(MigrationCoverageSupport::in($db['factures'],'SELECT DISTINCT UUID_FACTURA FROM payment_allocation WHERE UUID_FACTURA IN',$uuids),'UUID_FACTURA'),true);
        $funded=array_fill_keys(array_column(MigrationCoverageSupport::in($db['factures'],'SELECT DISTINCT UUID_FACTURA FROM enrollment_fund_movement WHERE UUID_FACTURA IN',$uuids),'UUID_FACTURA'),true);
        $families=array_values(array_unique(array_filter(array_map('intval',array_column($page,'factura_relacionada')))));
        $ranks=[];
        foreach(['gestio','web'] as $role){
            $members=MigrationCoverageSupport::in($db[$role],'SELECT FACTURA_RELACIONADA,`INSC CURS` AS state,A_PAGAR,PAGAMENT FROM inscripcions WHERE FACTURA_RELACIONADA IN',$families);
            foreach(MigrationCoverageSupport::groups($members,'FACTURA_RELACIONADA') as $family=>$rows)$ranks[$family]=min($ranks[$family]??2,EconomicFinalPreparation::rank($rows));
        }
        $out=[];
        foreach($page as $r){
            $id=MigrationEconomic::dbId($r['id']);$family=(int)$r['factura_relacionada'];$c=$coverage[$id]??[];$u=$c[0]['UUID_FACTURA']??'';
            $class=MigrationResidualReview::classifyOriginal($r,$c,isset($allocated[$u]),isset($funded[$u]));
            $rank=$ranks[$family]??2;
            try{$digest=MigrationInitialSource::invoice($r);}catch(DomainException){$digest=null;$class='SOURCE_REVIEW';}
            $out[]=['original_id'=>$id,'family'=>$family,'priority'=>$rank,'class'=>$class,'source_digest'=>$digest];
            $s['counts'][$class]=($s['counts'][$class]??0)+1;
            $s['priority_counts'][$rank]=($s['priority_counts'][$rank]??0)+1;
            if($rank<2&&in_array($class,['DOCUMENT_PENDING','DOCUMENT_REVIEW','PROVISIONAL_CHARGE','PROVISIONAL_REFUND','BEFORE_PAYMENT_REVIEW','SOURCE_REVIEW'],true))
                $s['priority_actions'][$class]=($s['priority_actions'][$class]??0)+1;
            $s['cursor']=$id;$s['processed']++;
        }
        $s['pages'][]=EconomicFinalFiles::save($root,['format'=>'PRISMA_PROVISIONAL_RESIDUAL_PAGE_V1','binding'=>$binding,'rows'=>$out,'apply_authorized'=>false]);
        MigrationLiveAnalysis::atomic($file,$s);
    }
    MigrationLiveAnalysis::atomic($file,$s);
    $index=$s['finished']?EconomicFinalFiles::save($root,['format'=>'PRISMA_PROVISIONAL_RESIDUAL_INDEX_V1','binding'=>$binding,'queue_run'=>$cfg['queue_run'],
        'source_upper'=>$upper,'pages'=>$s['pages'],'scope_complete'=>false,'apply_authorized'=>false]):null;
    EconomicFinalFiles::report($root,['format'=>MigrationResidualReview::STAGE,'environment'=>'production','run'=>$cfg['run'],'queue_run'=>$cfg['queue_run'],
        'status'=>$s['finished']?'FINISHED':'IN_PROGRESS','phase'=>'STAGE','processed'=>$s['processed'],'total'=>$s['total'],'counts'=>$s['counts'],
        'priority_counts'=>$s['priority_counts'],'priority_actions'=>$s['priority_actions'],'pages'=>count($s['pages']),'stage_sha256'=>$index,
        'owner_routes'=>$queue['rebuild_routes']??[],'scope_complete'=>false,'waiting_for'=>'VERIFIED_DEV_EXCLUSION','apply_authorized'=>false,
        'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);exit(0);
}catch(Throwable $e){
    $code=function_exists('devGraphError')?devGraphError($e):'RESIDUAL_STAGE_BOOT';
    if($root&&$lock)try{EconomicFinalFiles::report($root,['format'=>'PRISMA_RESIDUAL_STAGE_V1','environment'=>'production','run'=>$cfg['run'],'status'=>'ERROR','code'=>$code,'scope_complete'=>false,'apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);}catch(Throwable){}
    fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_resource($lock))fclose($lock);}
