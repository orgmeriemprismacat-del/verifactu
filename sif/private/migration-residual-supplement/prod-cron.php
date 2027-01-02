<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$db=[];$cfg=[];$s=null;
try{
    require dirname(__DIR__).'/migration-dev-graph/bootstrap.php';require dirname(__DIR__).'/migration-dev-graph/target.php';require dirname(__DIR__).'/migration-supplement/supplement.php';require dirname(__DIR__).'/migration-residual-stage/review.php';require __DIR__.'/remaining.php';
    $cfg=devGraphConfig(__DIR__.'/prod.local.php','production');
    DevHistoricalGraph::need(in_array($cfg['mode']??null,['PREVIEW','APPLY','VERIFY'],true)&&MigrationEconomic::hex($cfg['manifest_sha256']??null)&&MigrationLiveAnalysis::validRun($cfg['source_run']??null),'GRAPH_CONFIG');
    $mode=$cfg['mode'];$report=strtolower($mode).'-report.json';
    [$root,$lock]=devGraphLock($private,'migration-residual-supplement-prod-data',$cfg['run']);
    $source=$private.'/migration-residual-supplement-import/'.$cfg['source_run'];EconomicFinalFiles::dir($source);
    $manifest=EconomicFinalFiles::json($source.'/'.$cfg['manifest_sha256'],67108864,$cfg['manifest_sha256']);
    DevHistoricalGraph::need(MigrationRemainingSupplement::manifest($manifest,$cfg['source_run'],$private),'GRAPH_MANIFEST');
    $transport=new DevHistoricalGraphTransport($source,$manifest);
    require_once $pay.'/config/load-runtime-secrets.php';
    require_once $old.'/produccio/engine.php';
    MigrationLiveAnalysis::sourceConfigPrivate($old.'/produccio/config.php');$c=require $old.'/produccio/config.php';
    $c['migration_scope']='INITIAL_DOCUMENTS';$c['migration_document_clock']='LEGACY';
    DevHistoricalGraph::need(getenv('SIF_ENV')==='production'&&($c['sif_root']??null)===$pay&&realpath($pay)===$pay&&MigrationEconomic::hex($c['snapshot']??null),'GRAPH_PROD_PIN');
    $vault=$c['private'];DevHistoricalGraph::need(str_starts_with($vault,$private.'/'),'GRAPH_VAULT');EconomicFinalFiles::dir($vault);
    $db=prodConnections($c);foreach($db as $d)$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);
    $schema=DevHistoricalGraph::schema($db['factures'],false);
    $triggerTables=array_column(DevHistoricalGraph::read($db['factures'],'SELECT EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()'),'EVENT_OBJECT_TABLE');$binding=DevHistoricalGraph::hash([$cfg['run'],$cfg['manifest_sha256'],$c['pins'],$c['snapshot'],$c['release'],$schema,devGraphCode(),hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/remaining.php'),hash_file('sha256',dirname(__DIR__).'/migration-supplement/supplement.php'),hash_file('sha256',dirname(__DIR__).'/migration-residual-stage/review.php'),hash_file('sha256',dirname(__DIR__).'/migration-dev-graph/schema-compat.php')]);
    $prior=null;$readyIndex=null;$eligible=$manifest['components'];$backup=null;
    if($mode!=='PREVIEW'){
        DevHistoricalGraph::need(MigrationEconomic::hex($cfg['preview_sha256']??null),'GRAPH_PREVIEW_REQUIRED');
        $prior=EconomicFinalFiles::json($root.'/'.$cfg['preview_sha256'],67108864,$cfg['preview_sha256']);
        DevHistoricalGraph::need($prior['format']===MigrationRemainingSupplement::FORMAT&&$prior['status']==='FINISHED'&&$prior['mode']==='PREVIEW'&&$prior['binding']===$binding&&$prior['manifest_sha256']===$cfg['manifest_sha256']&&$prior['run']===$cfg['run'],'GRAPH_PREVIEW_BINDING');
        $readyIndex=new DevHistoricalGraphReady($root,$prior);
        DevHistoricalGraph::need($readyIndex->count()>0,'GRAPH_NO_READY');
        $eligible=array_values(array_filter($eligible,static fn($r)=>$r['kind']==='ENROLLMENT'&&$readyIndex->has($r['sha'])));
        DevHistoricalGraph::need(count($eligible)===$readyIndex->count(),'GRAPH_READY_INDEX');
        if($mode==='APPLY'){
            DevHistoricalGraph::need(MigrationEconomic::hex($c['backup']??null)&&MigrationEconomic::hex($cfg['permit_sha256']??null),'GRAPH_BACKUP_PERMIT_REQUIRED');
            $backup=EconomicFinalFiles::json($vault.'/'.$c['backup'],16777216,$c['backup']);prodFreeze($backup,$c);
            $permit=EconomicFinalFiles::json($vault.'/'.$cfg['permit_sha256'],65536,$cfg['permit_sha256']);
            DevHistoricalGraph::need($permit==['environment'=>'production','run'=>$cfg['run'],'manifest_sha256'=>$cfg['manifest_sha256'],'preview_sha256'=>$cfg['preview_sha256'],'backup_sha256'=>$c['backup'],'approval'=>'APPLY_REMAINING_HISTORICAL_ENROLLMENTS','expires'=>$permit['expires']??null]&&$permit['environment']==='production'&&$permit['run']===$cfg['run']&&$permit['manifest_sha256']===$cfg['manifest_sha256']&&$permit['preview_sha256']===$cfg['preview_sha256']&&$permit['backup_sha256']===$c['backup']&&$permit['approval']==='APPLY_REMAINING_HISTORICAL_ENROLLMENTS'&&is_int($permit['expires'])&&$permit['expires']>time()&&$permit['expires']<=time()+86400,'GRAPH_PERMIT');
        }else{
            $ar=EconomicFinalFiles::json($root.'/apply-report.json');
            DevHistoricalGraph::need($ar['status']==='FINISHED'&&$ar['binding']===$binding&&$ar['preview_sha256']===$cfg['preview_sha256'],'GRAPH_APPLY_REQUIRED');
        }
    }
    $state=$root.'/'.strtolower($mode).'-state.json';
    $phaseBinding=DevHistoricalGraph::hash([$binding,$mode,$cfg['preview_sha256']??null,$cfg['permit_sha256']??null,$c['backup']??null]);
    $s=is_file($state)?EconomicFinalFiles::json($state,67108864):['binding'=>$phaseBinding,'cursor'=>0,'ready'=>[],'holds'=>[],'inserted'=>0,'covered'=>0,'verified'=>0];
    DevHistoricalGraph::need($s['binding']===$phaseBinding,'GRAPH_STAGE_BINDING');
    $start=microtime(true);$target=$db['factures'];
    while($s['cursor']<count($eligible)&&microtime(true)-$start<$cfg['budget_seconds']){
        $item=$eligible[$s['cursor']];$h=$item['sha'];DevHistoricalGraph::need(MigrationEconomic::hex($h),'GRAPH_COMPONENT_SHA');
        $art=$transport->component($item);
        DevHistoricalGraph::need($art['format']===MigrationRemainingSupplement::FORMAT,'GRAPH_COMPONENT_FORMAT');
        DevHistoricalGraph::need($art['kind']===$item['kind']&&$art['held_sha256']===$item['held_sha256']&&($art['entry']['held_sha256']??null)===$item['held_sha256']&&($art['apply_authorized']??null)===false,'SUPPLEMENT_COMPONENT_BINDING');
        $g=$art['graph'];
        try{
            foreach($db as $role=>$d){if($role==='factures'&&$mode==='APPLY')$d->beginTransaction();else $d->exec('START TRANSACTION READ ONLY');}
            if($mode==='APPLY')prodFreeze($backup,$c);
            DevHistoricalGraph::need($item['kind']==='ENROLLMENT','REMAINING_ENROLLMENT_ONLY');
            $op=DevHistoricalGraph::one(MigrationSupplement::nodes($g,MigrationSupplement::TABLES)['commercial_operation']??[],'REMAINING_OPERATION');
            $rootKey=DevHistoricalGraph::key('commercial_operation',$op,$manifest['schema']);
            DevHistoricalGraph::need($rootKey==='commercial_operation:'.$art['entry']['root_sha256']&&DevHistoricalGraph::hash(['format'=>DevHistoricalGraph::FORMAT,'root'=>$rootKey,'hold'=>'GRAPH_ENROLLMENT_NOT_HISTORIC'])===$item['held_sha256'],'REMAINING_ROOT_BINDING');
            $p=MigrationSupplement::targetEnrollment($art,$schema,$manifest['schema'],$triggerTables,$db,$mode==='APPLY');
            $n=DevHistoricalGraphTarget::inserts($p);$body=DevHistoricalGraph::hash(DevHistoricalGraphTarget::bodies($p));$plan=DevHistoricalGraph::hash($p);
            if($mode==='PREVIEW'){
                $s['ready'][$h]=['body'=>$body,'plan'=>$plan,'inserts'=>$n,'non_shared_plan'=>DevHistoricalGraph::hash(DevHistoricalGraphTarget::nonSharedPlan($p)),'non_shared_inserts'=>DevHistoricalGraphTarget::inserts(DevHistoricalGraphTarget::nonSharedPlan($p)),'shared_actions'=>DevHistoricalGraphTarget::sharedActions($p)];
                if(!$n)$s['covered']++;
            }else{
                $expected=$readyIndex->get($h);DevHistoricalGraph::need($expected['body']===$body,'GRAPH_PREVIEW_CHANGED');
                if($mode==='APPLY'&&$n>0){
                    $same=$expected['plan']===$plan&&$expected['inserts']===$n;
                    $sharedAlready=isset($expected['non_shared_plan'],$expected['non_shared_inserts'],$expected['shared_actions'])&&DevHistoricalGraphTarget::sharedTransition($expected['shared_actions'],$p)&&$expected['non_shared_plan']===DevHistoricalGraph::hash(DevHistoricalGraphTarget::nonSharedPlan($p))&&$expected['non_shared_inserts']===DevHistoricalGraphTarget::inserts(DevHistoricalGraphTarget::nonSharedPlan($p))&&$n<=$expected['inserts'];
                    DevHistoricalGraph::need($same||$sharedAlready,'GRAPH_PREVIEW_CHANGED');
                    $fiscalBefore=safety($target);
                    MigrationSupplement::targetEnrollment($art,$schema,$manifest['schema'],$triggerTables,$db,true,true);
                    $after=MigrationSupplement::targetEnrollment($art,$schema,$manifest['schema'],$triggerTables,$db,true);
                    DevHistoricalGraph::need(DevHistoricalGraphTarget::inserts($after)===0&&DevHistoricalGraph::hash(DevHistoricalGraphTarget::bodies($after))===$body,'GRAPH_POSTCONDITION');
                    DevHistoricalGraph::need(safety($target)===$fiscalBefore,'GRAPH_FISCAL_SIDE_EFFECT');
                    prodFreeze($backup,$c);DevHistoricalGraph::need($permit['expires']>time(),'GRAPH_PERMIT_EXPIRED');$target->commit();$s['inserted']+=$n;
                }else{DevHistoricalGraph::need($n===0,'GRAPH_NOT_COMMITTED');if($mode==='VERIFY')$s['verified']++;else $s['covered']++;}
            }
        }catch(DomainException $e){
            // Preview holds are disjoint from ready components. An APPLY or
            // VERIFY disagreement is never silently skipped or re-authorized.
            if($mode!=='PREVIEW')throw $e;$s['holds'][$h]=devGraphError($e);
        }finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();}
        $s['cursor']++;
        // A read-only preview/verify can safely replay an unfinished tick;
        // retain the per-commit checkpoint on APPLY.
        if($mode==='APPLY'||$s['cursor']%DevHistoricalGraphReady::PAGE===0){
            if($mode==='PREVIEW')DevHistoricalGraphReady::flush($root,$s);
            MigrationLiveAnalysis::atomic($state,$s);
        }
    }
    if($mode==='PREVIEW')DevHistoricalGraphReady::flush($root,$s);
    MigrationLiveAnalysis::atomic($state,$s);
    $finished=$s['cursor']===count($eligible);
    $r=['format'=>MigrationRemainingSupplement::FORMAT,'environment'=>'production','run'=>$cfg['run'],'mode'=>$mode,'status'=>$finished?($mode==='PREVIEW'&&($s['ready_count']??0)===0?'REVIEW_REQUIRED':'FINISHED'):'IN_PROGRESS','phase'=>$mode,'binding'=>$binding,'manifest_sha256'=>$cfg['manifest_sha256'],'preview_sha256'=>$cfg['preview_sha256']??null,
        'processed'=>$s['cursor'],'total'=>count($eligible),'ready_count'=>$mode==='PREVIEW'?($s['ready_count']??0):$readyIndex->count(),'ready_pages'=>$mode==='PREVIEW'?($s['ready_pages']??[]):[],'hold_counts'=>array_count_values($s['holds']),'holds'=>$s['holds'],'inserted_this_run'=>$s['inserted'],'covered'=>$s['covered'],'verified'=>$s['verified'],'scope_complete'=>false,'apply_authorized'=>false,'source_hold_counts'=>array_count_values($manifest['holds']),'source_counts'=>$manifest['counts'],'source_components'=>count($manifest['components']),'excluded_components'=>count($manifest['components'])-count($eligible),'flags_changed'=>0,'updated_utc'=>gmdate('c')];
    $sha=EconomicFinalFiles::save($root,$r);MigrationLiveAnalysis::atomic($root.'/'.$report,$r+['report_sha256'=>$sha]);exit(0);
}catch(Throwable $e){$code=function_exists('devGraphError')?devGraphError($e):'GRAPH_BOOT';if($root&&$lock&&isset($report))try{MigrationLiveAnalysis::atomic($root.'/'.$report,['format'=>MigrationRemainingSupplement::FORMAT,'environment'=>'production','run'=>$cfg['run'],'mode'=>$cfg['mode'],'status'=>'ERROR','code'=>$code,'flags_changed'=>0]);}catch(Throwable){}fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollback();if(is_resource($lock))fclose($lock);}
