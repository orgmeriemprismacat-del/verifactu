<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||!defined('PRISMA_AMOUNT_RESIDUAL_MODE')||!in_array(PRISMA_AMOUNT_RESIDUAL_MODE,['PREVIEW','APPLY','VERIFY'],true)||realpath($_SERVER['SCRIPT_FILENAME']??'')!==__DIR__.'/amount-'.strtolower(PRISMA_AMOUNT_RESIDUAL_MODE).'-cron.php')exit(1);
$root=null;$lock=null;$db=[];$cfg=[];$s=null;
try{
    require __DIR__.'/bootstrap.php';require __DIR__.'/target.php';require __DIR__.'/schema-compat.php';
    require __DIR__.'/original-review.php';require __DIR__.'/amount-residual.php';require __DIR__.'/panel-authorization.php';
    // Shared lock with the main engine, but separate state and immutable run.
    $cfg=devGraphConfig(__DIR__.'/graph.local.php','production');
    DevHistoricalGraph::need($cfg['run']===DevGraphOriginalReview::RUN&&$cfg['manifest_sha256']===DevGraphOriginalReview::MANIFEST&&$cfg['export_run']===DevGraphAmountResidual::EXPORT,'RESIDUAL_SOURCE_CONFIG');
    $mode=PRISMA_AMOUNT_RESIDUAL_MODE;$cfg['mode']=$mode;$cfg['run']=DevGraphAmountResidual::RUN;$report=strtolower($mode).'-report.json';
    [$parent,$lock]=devGraphLock($private,'migration-dev-graph-data',DevGraphOriginalReview::RUN);
    $parentPreview=EconomicFinalFiles::json($parent.'/'.DevGraphOriginalReview::PREVIEW,67108864,DevGraphOriginalReview::PREVIEW);
    $parentApply=DevGraphAmountResidual::sealed($parent,'APPLY');
    DevGraphAmountResidual::parentApplied($parentApply,$parentPreview);
    $base=$private.'/'.DevGraphAmountResidual::BASE;EconomicFinalFiles::dir($base,true);
    $root=$base.'/'.DevGraphAmountResidual::RUN;EconomicFinalFiles::dir($root,true);
    $source=$private.'/migration-dev-graph-import/'.$cfg['export_run'];EconomicFinalFiles::dir($source);
    $manifest=EconomicFinalFiles::json($source.'/'.$cfg['manifest_sha256'],67108864,$cfg['manifest_sha256']);
    DevHistoricalGraph::need(($manifest['format']??null)===DevHistoricalGraph::FORMAT&&$manifest['environment']==='development'&&$manifest['run']===$cfg['export_run']&&$manifest['cutoff']===DevHistoricalGraph::CUT&&$manifest['stable_two_passes']===true&&$manifest['database_writes']===0&&$manifest['flags_changed']===0,'GRAPH_MANIFEST');
    $cohort=DevGraphOriginalReview::cohort($manifest,$parentPreview);
    $transport=new DevHistoricalGraphTransport($source,$manifest);
    require_once $pay.'/config/load-runtime-secrets.php';
    require_once $old.'/produccio/engine.php';
    MigrationLiveAnalysis::sourceConfigPrivate($old.'/produccio/config.php');$c=require $old.'/produccio/config.php';
    $c['migration_scope']='INITIAL_DOCUMENTS';$c['migration_document_clock']='LEGACY';
    DevHistoricalGraph::need(getenv('SIF_ENV')==='production'&&($c['sif_root']??null)===$pay&&realpath($pay)===$pay&&MigrationEconomic::hex($c['snapshot']??null),'GRAPH_PROD_PIN');
    $vault=$c['private'];DevHistoricalGraph::need(str_starts_with($vault,$private.'/'),'GRAPH_VAULT');EconomicFinalFiles::dir($vault);
    $db=prodConnections($c);foreach($db as $d)$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);
    $schema=DevHistoricalGraph::schema($db['factures'],false);
    $comparison=DevHistoricalGraphSchemaCompatibility::compare($manifest['schema'],$schema);
    $schemaCounts=array_count_values(array_column($comparison,'status'));
    $logicalCount=0;foreach($comparison as $entry)$logicalCount+=count($entry['logical_foreign_keys']??[]);
    $schemaReport=['format'=>'PRISMA_GRAPH_SCHEMA_COMPATIBILITY_V1','run'=>$cfg['run'],'environment'=>'production','manifest_sha256'=>$cfg['manifest_sha256'],'source_schema_sha256'=>DevHistoricalGraph::hash($manifest['schema']),'target_schema_sha256'=>DevHistoricalGraph::hash($schema),'counts'=>$schemaCounts,'logical_foreign_keys'=>$logicalCount,'tables'=>$comparison,'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false];
    if($mode==='PREVIEW')MigrationLiveAnalysis::atomic($root.'/schema-report.json',$schemaReport);
    $triggerTables=array_column(DevHistoricalGraph::read($db['factures'],'SELECT EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()'),'EVENT_OBJECT_TABLE');$code=[];foreach(['amount-residual.php','amount-residual-engine.php','amount-preview-cron.php','amount-apply-cron.php','amount-verify-cron.php','original-review.php','panel-authorization.php','schema-compat.php'] as $file)$code[$file]=hash_file('sha256',__DIR__.'/'.$file);
    $binding=DevHistoricalGraph::hash([$cfg['run'],$cfg['manifest_sha256'],DevGraphAmountResidual::POLICY,DevGraphOriginalReview::PREVIEW,$parentApply['report_sha256'],$c['pins'],$c['snapshot'],$c['release'],$schema,devGraphCode(),$code]);
    $prior=null;$readyIndex=null;$eligible=$cohort;$panelAuth=null;$panelSha=null;
    // Do not inherit the parent permission or its preview hash.
    $cfg['preview_sha256']=null;
    if($mode!=='PREVIEW'){
        $prior=DevGraphAmountResidual::sealed($root,'PREVIEW');
        DevHistoricalGraph::need($prior['binding']===$binding&&$prior['run']===$cfg['run']&&($prior['apply_ready']??null)===true,'GRAPH_PREVIEW_BINDING');
        $cfg['preview_sha256']=$prior['report_sha256'];
        $readyIndex=new DevHistoricalGraphReady($root,$prior);
        DevHistoricalGraph::need($readyIndex->count()>0,'GRAPH_NO_READY');
        $eligible=array_values(array_filter($eligible,static fn($r)=>$readyIndex->has($r['sha'])));
        DevHistoricalGraph::need(count($eligible)===$readyIndex->count(),'GRAPH_READY_INDEX');
        if($mode==='APPLY'){
            $authBytes=EconomicFinalFiles::bytes($root.'/'.DevGraphPanelAuthorization::FILE,65536);$panelSha=hash('sha256',$authBytes);$panelAuth=json_decode($authBytes,true,128,JSON_THROW_ON_ERROR);
            DevHistoricalGraph::need(is_array($panelAuth),'GRAPH_PANEL_BACKUP_OR_FREEZE');
            DevGraphPanelAuthorization::validate($panelAuth,$cfg['run'],$cfg['manifest_sha256'],$cfg['preview_sha256'],time());
            DevHistoricalGraph::need($panelAuth['ready_count']===$readyIndex->count(),'GRAPH_PANEL_READY_COUNT');
        }else{
            $ar=DevGraphAmountResidual::sealed($root,'APPLY');
            DevHistoricalGraph::need($ar['run']===$cfg['run']&&$ar['binding']===$binding&&$ar['preview_sha256']===$cfg['preview_sha256']&&$ar['total']===$readyIndex->count(),'GRAPH_APPLY_REQUIRED');
        }
    }
    if(is_file($root.'/'.$report)){
        $last=EconomicFinalFiles::json($root.'/'.$report,67108864);
        if(($last['status']??null)==='FINISHED'){
            $last=DevGraphAmountResidual::sealed($root,$mode);
            DevHistoricalGraph::need($last['binding']===$binding&&$last['run']===$cfg['run'],'GRAPH_STAGE_BINDING');exit(0);
        }
    }
    $state=$root.'/'.strtolower($mode).'-state.json';
    $phaseBinding=DevHistoricalGraph::hash([$binding,$mode,$cfg['preview_sha256']??null,$panelSha]);
    $s=is_file($state)?EconomicFinalFiles::json($state,67108864):['binding'=>$phaseBinding,'cursor'=>0,'ready'=>[],'holds'=>[],'schema_holds'=>[],'inserted'=>0,'covered'=>0,'verified'=>0];
    DevHistoricalGraph::need($s['binding']===$phaseBinding&&is_int($s['cursor'])&&$s['cursor']>=0&&$s['cursor']<=count($eligible),'GRAPH_STAGE_BINDING');
    $start=microtime(true);$target=$db['factures'];
    while($s['cursor']<count($eligible)&&microtime(true)-$start<$cfg['budget_seconds']){
        $item=$eligible[$s['cursor']];$h=$item['sha'];DevHistoricalGraph::need(MigrationEconomic::hex($h),'GRAPH_COMPONENT_SHA');
        $art=$transport->component($item);
        DevHistoricalGraph::need($art['format']===DevHistoricalGraph::FORMAT,'GRAPH_COMPONENT_FORMAT');
        DevHistoricalGraph::need($item['hold']===null,'GRAPH_READY_INDEX');
        $g=$art['graph'];
        try{
            $incompatible=[];
            foreach($g['rows'] as $node)if(!DevHistoricalGraphSchemaCompatibility::compatible($comparison,$node['table']))$incompatible[$node['table']]=true;
            if($incompatible&&$mode==='PREVIEW')foreach(array_keys($incompatible) as $t)$s['schema_holds'][$t]=($s['schema_holds'][$t]??0)+1;
            DevHistoricalGraph::need(!$incompatible,'GRAPH_SCHEMA_DRIFT');
            $logicalChecks=DevHistoricalGraphSchemaCompatibility::logicalEdges($comparison,$schema,$g);
            foreach($g['rows'] as $node){
                DevHistoricalGraph::need(in_array($node['table'],DevHistoricalGraph::DOC,true)||!in_array($node['table'],$triggerTables,true),'GRAPH_TARGET_TRIGGER');
            }
            foreach($db as $role=>$d){if($role==='factures'&&$mode==='APPLY')$d->beginTransaction();else $d->exec('START TRANSACTION READ ONLY');}
            $g=DevGraphAmountResidual::graph($art,DevHistoricalGraph::sourceRows($db['gestio'],array_keys(DevGraphOriginalReview::originals($art)),true));
            $equivalence=DevHistoricalGraph::hash($g['evidence']['originals']);
            if($mode==='APPLY')DevGraphPanelAuthorization::validate($panelAuth,$cfg['run'],$cfg['manifest_sha256'],$cfg['preview_sha256'],time());
            $p=DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,$mode==='APPLY',false,$logicalChecks);
            $n=DevHistoricalGraphTarget::inserts($p);$body=DevHistoricalGraph::hash(DevHistoricalGraphTarget::bodies($p));$plan=DevHistoricalGraph::hash($p);
            if($mode==='PREVIEW'){
                $s['logical_checked_components']=($s['logical_checked_components']??0)+(int)($logicalChecks!==[]);$s['logical_checked_edges']=($s['logical_checked_edges']??0)+count($logicalChecks);
                $s['ready'][$h]=['source_equivalence_sha256'=>$equivalence,'body'=>$body,'plan'=>$plan,'inserts'=>$n,'non_shared_plan'=>DevHistoricalGraph::hash(DevHistoricalGraphTarget::nonSharedPlan($p)),'non_shared_inserts'=>DevHistoricalGraphTarget::inserts(DevHistoricalGraphTarget::nonSharedPlan($p)),'shared_actions'=>DevHistoricalGraphTarget::sharedActions($p)];
                if(!$n)$s['covered']++;
            }else{
                $expected=$readyIndex->get($h);DevHistoricalGraph::need($expected['body']===$body&&($expected['source_equivalence_sha256']??null)===$equivalence,'GRAPH_PREVIEW_CHANGED');
                if($mode==='APPLY'&&$n>0){
                    $same=$expected['plan']===$plan&&$expected['inserts']===$n;
                    $sharedAlready=isset($expected['non_shared_plan'],$expected['non_shared_inserts'],$expected['shared_actions'])&&DevHistoricalGraphTarget::sharedTransition($expected['shared_actions'],$p)&&$expected['non_shared_plan']===DevHistoricalGraph::hash(DevHistoricalGraphTarget::nonSharedPlan($p))&&$expected['non_shared_inserts']===DevHistoricalGraphTarget::inserts(DevHistoricalGraphTarget::nonSharedPlan($p))&&$n<=$expected['inserts'];
                    DevHistoricalGraph::need($same||$sharedAlready,'GRAPH_PREVIEW_CHANGED');
                    $fiscalBefore=safety($target);
                    DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,true,true,$logicalChecks);
                    $after=DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,true,false,$logicalChecks);
                    DevHistoricalGraph::need(DevHistoricalGraphTarget::inserts($after)===0&&DevHistoricalGraph::hash(DevHistoricalGraphTarget::bodies($after))===$body,'GRAPH_POSTCONDITION');
                    DevHistoricalGraph::need(safety($target)===$fiscalBefore,'GRAPH_FISCAL_SIDE_EFFECT');
                    DevGraphPanelAuthorization::validate($panelAuth,$cfg['run'],$cfg['manifest_sha256'],$cfg['preview_sha256'],time());$target->commit();$s['inserted']+=$n;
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
    $r=['format'=>DevHistoricalGraph::FORMAT,'environment'=>'production','run'=>$cfg['run'],'mode'=>$mode,'status'=>$finished?($mode==='PREVIEW'&&($s['ready_count']??0)===0?'REVIEW_REQUIRED':'FINISHED'):'IN_PROGRESS','phase'=>$mode,'binding'=>$binding,'manifest_sha256'=>$cfg['manifest_sha256'],'preview_sha256'=>$cfg['preview_sha256']??null,
        'processed'=>$s['cursor'],'total'=>count($eligible),'ready_count'=>$mode==='PREVIEW'?($s['ready_count']??0):$readyIndex->count(),'ready_pages'=>$mode==='PREVIEW'?($s['ready_pages']??[]):[],'hold_counts'=>array_count_values($s['holds']),'holds'=>$s['holds'],'schema_counts'=>$schemaCounts,'logical_foreign_keys'=>$logicalCount,'logical_checked_components'=>$s['logical_checked_components']??0,'logical_checked_edges'=>$s['logical_checked_edges']??0,'schema_holds_by_table'=>$s['schema_holds']??[],'schema_report'=>'schema-report.json','apply_ready'=>$mode==='PREVIEW'&&$finished&&($s['ready_count']??0)>0,'inserted_this_run'=>$s['inserted'],'covered'=>$s['covered'],'verified'=>$s['verified'],'residual_exclusion_sha256'=>null,'residual_policy'=>DevGraphAmountResidual::POLICY,'source_preview_sha256'=>DevGraphOriginalReview::PREVIEW,'source_apply_sha256'=>$parentApply['report_sha256'],'operator_authorization_sha256'=>$panelSha,'source_components'=>count($manifest['components']),'excluded_components'=>count($manifest['components'])-count($eligible),'flags_changed'=>0,'updated_utc'=>gmdate('c')];
    $sha=EconomicFinalFiles::save($root,$r);MigrationLiveAnalysis::atomic($root.'/'.$report,$r+['report_sha256'=>$sha]);exit(0);
}catch(Throwable $e){$code=function_exists('devGraphError')?devGraphError($e):'GRAPH_BOOT';if($root&&$lock&&isset($report))try{if(!is_file($root.'/'.$report)||(EconomicFinalFiles::json($root.'/'.$report,67108864)['status']??null)!=='FINISHED')MigrationLiveAnalysis::atomic($root.'/'.$report,['format'=>DevHistoricalGraph::FORMAT,'environment'=>'production','run'=>$cfg['run'],'mode'=>$cfg['mode'],'status'=>'ERROR','code'=>$code,'flags_changed'=>0]);}catch(Throwable){}fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollback();if(is_resource($lock))fclose($lock);}
