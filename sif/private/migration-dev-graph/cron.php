<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$db=[];$cfg=[];$s=null;
try{
    require __DIR__.'/bootstrap.php';require __DIR__.'/target.php';require __DIR__.'/schema-compat.php';
    $cfg=devGraphConfig(__DIR__.'/graph.local.php','production');
    DevHistoricalGraph::need(in_array($cfg['mode']??null,['PREVIEW','APPLY','VERIFY'],true)&&MigrationEconomic::hex($cfg['manifest_sha256']??null)&&MigrationLiveAnalysis::validRun($cfg['export_run']??null),'GRAPH_CONFIG');
    $mode=$cfg['mode'];$report=strtolower($mode).'-report.json';
    [$root,$lock]=devGraphLock($private,'migration-dev-graph-data',$cfg['run']);
    $source=$private.'/migration-dev-graph-import/'.$cfg['export_run'];EconomicFinalFiles::dir($source);
    $manifest=EconomicFinalFiles::json($source.'/'.$cfg['manifest_sha256'],67108864,$cfg['manifest_sha256']);
    DevHistoricalGraph::need(($manifest['format']??null)===DevHistoricalGraph::FORMAT&&$manifest['environment']==='development'&&$manifest['run']===$cfg['export_run']&&$manifest['cutoff']===DevHistoricalGraph::CUT&&$manifest['stable_two_passes']===true&&$manifest['database_writes']===0&&$manifest['flags_changed']===0,'GRAPH_MANIFEST');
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
    $triggerTables=array_column(DevHistoricalGraph::read($db['factures'],'SELECT EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()'),'EVENT_OBJECT_TABLE');$binding=DevHistoricalGraph::hash([$cfg['run'],$cfg['manifest_sha256'],$c['pins'],$c['snapshot'],$c['release'],$schema,devGraphCode(),hash_file('sha256',__DIR__.'/schema-compat.php')]);
    $prior=null;$readyIndex=null;$eligible=$manifest['components'];$backup=null;
    if($mode!=='PREVIEW'){
        DevHistoricalGraph::need(MigrationEconomic::hex($cfg['preview_sha256']??null),'GRAPH_PREVIEW_REQUIRED');
        $prior=EconomicFinalFiles::json($root.'/'.$cfg['preview_sha256'],67108864,$cfg['preview_sha256']);
        DevHistoricalGraph::need($prior['format']===DevHistoricalGraph::FORMAT&&$prior['status']==='FINISHED'&&$prior['mode']==='PREVIEW'&&$prior['binding']===$binding&&$prior['run']===$cfg['run'],'GRAPH_PREVIEW_BINDING');
        $readyIndex=new DevHistoricalGraphReady($root,$prior);
        DevHistoricalGraph::need($readyIndex->count()>0,'GRAPH_NO_READY');
        $eligible=array_values(array_filter($eligible,static fn($r)=>$readyIndex->has($r['sha'])));
        DevHistoricalGraph::need(count($eligible)===$readyIndex->count(),'GRAPH_READY_INDEX');
        if($mode==='APPLY'){
            DevHistoricalGraph::need(MigrationEconomic::hex($c['backup']??null)&&MigrationEconomic::hex($cfg['permit_sha256']??null),'GRAPH_BACKUP_PERMIT_REQUIRED');
            $backup=EconomicFinalFiles::json($vault.'/'.$c['backup'],16777216,$c['backup']);prodFreeze($backup,$c);
            $permit=EconomicFinalFiles::json($vault.'/'.$cfg['permit_sha256'],65536,$cfg['permit_sha256']);
            DevHistoricalGraph::need($permit==['environment'=>'production','run'=>$cfg['run'],'manifest_sha256'=>$cfg['manifest_sha256'],'preview_sha256'=>$cfg['preview_sha256'],'backup_sha256'=>$c['backup'],'approval'=>'APPLY_HISTORICAL_GRAPH','expires'=>$permit['expires']??null]&&$permit['environment']==='production'&&$permit['run']===$cfg['run']&&$permit['manifest_sha256']===$cfg['manifest_sha256']&&$permit['preview_sha256']===$cfg['preview_sha256']&&$permit['backup_sha256']===$c['backup']&&$permit['approval']==='APPLY_HISTORICAL_GRAPH'&&is_int($permit['expires'])&&$permit['expires']>time()&&$permit['expires']<=time()+86400,'GRAPH_PERMIT');
        }else{
            $ar=EconomicFinalFiles::json($root.'/apply-report.json');
            DevHistoricalGraph::need($ar['status']==='FINISHED'&&$ar['binding']===$binding&&$ar['preview_sha256']===$cfg['preview_sha256'],'GRAPH_APPLY_REQUIRED');
        }
    }
    $state=$root.'/'.strtolower($mode).'-state.json';
    $phaseBinding=DevHistoricalGraph::hash([$binding,$mode,$cfg['preview_sha256']??null,$cfg['permit_sha256']??null,$c['backup']??null]);
    $s=is_file($state)?EconomicFinalFiles::json($state,67108864):['binding'=>$phaseBinding,'cursor'=>0,'ready'=>[],'holds'=>[],'schema_holds'=>[],'inserted'=>0,'covered'=>0,'verified'=>0];
    DevHistoricalGraph::need($s['binding']===$phaseBinding,'GRAPH_STAGE_BINDING');
    $start=microtime(true);$target=$db['factures'];
    while($s['cursor']<count($eligible)&&microtime(true)-$start<$cfg['budget_seconds']){
        $item=$eligible[$s['cursor']];$h=$item['sha'];DevHistoricalGraph::need(MigrationEconomic::hex($h),'GRAPH_COMPONENT_SHA');
        $art=$transport->component($item);
        DevHistoricalGraph::need($art['format']===DevHistoricalGraph::FORMAT,'GRAPH_COMPONENT_FORMAT');
        if($item['hold']!==null){$s['holds'][$h]=$item['hold'];$s['cursor']++;continue;}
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
            if($mode==='APPLY')prodFreeze($backup,$c);
            $p=DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,$mode==='APPLY',false,$logicalChecks);
            $n=DevHistoricalGraphTarget::inserts($p);$body=DevHistoricalGraph::hash(DevHistoricalGraphTarget::bodies($p));$plan=DevHistoricalGraph::hash($p);
            if($mode==='PREVIEW'){
                $s['logical_checked_components']=($s['logical_checked_components']??0)+(int)($logicalChecks!==[]);$s['logical_checked_edges']=($s['logical_checked_edges']??0)+count($logicalChecks);
                $s['ready'][$h]=['body'=>$body,'plan'=>$plan,'inserts'=>$n,'non_shared_plan'=>DevHistoricalGraph::hash(DevHistoricalGraphTarget::nonSharedPlan($p)),'non_shared_inserts'=>DevHistoricalGraphTarget::inserts(DevHistoricalGraphTarget::nonSharedPlan($p)),'shared_actions'=>DevHistoricalGraphTarget::sharedActions($p)];
                if(!$n)$s['covered']++;
            }else{
                $expected=$readyIndex->get($h);DevHistoricalGraph::need($expected['body']===$body,'GRAPH_PREVIEW_CHANGED');
                if($mode==='APPLY'&&$n>0){
                    $same=$expected['plan']===$plan&&$expected['inserts']===$n;
                    $sharedAlready=isset($expected['non_shared_plan'],$expected['non_shared_inserts'],$expected['shared_actions'])&&DevHistoricalGraphTarget::sharedTransition($expected['shared_actions'],$p)&&$expected['non_shared_plan']===DevHistoricalGraph::hash(DevHistoricalGraphTarget::nonSharedPlan($p))&&$expected['non_shared_inserts']===DevHistoricalGraphTarget::inserts(DevHistoricalGraphTarget::nonSharedPlan($p))&&$n<=$expected['inserts'];
                    DevHistoricalGraph::need($same||$sharedAlready,'GRAPH_PREVIEW_CHANGED');
                    $fiscalBefore=safety($target);
                    DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,true,true,$logicalChecks);
                    $after=DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,true,false,$logicalChecks);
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
    $residual=null;
    if($mode==='VERIFY'&&$finished&&!$manifest['unresolved_scope']&&$s['verified']===count($eligible)){
        // V1-compatible exclusion ONLY: no graph here is a reconstruction
        // recipe. All occupied/held source originals are excluded.
        $graphs=[];foreach($manifest['occupied'] as $id=>$v)$graphs[$id]=['hold'=>'DEV_GRAPH_OCCUPIED'];
        $residual=EconomicFinalFiles::save($vault,['format'=>'PRISMA_DEV_ECONOMIC_INCREMENT_V1','environment'=>'development','run'=>$manifest['run'],'stable_two_passes'=>true,'graphs'=>$graphs,'orphan_idpags'=>$manifest['orphan_idpags'],'graph_verified_manifest'=>$cfg['manifest_sha256'],'graph_verify_run'=>$cfg['run'],'cutoff'=>$manifest['cutoff'],'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false]);
    }
    $r=['format'=>DevHistoricalGraph::FORMAT,'environment'=>'production','run'=>$cfg['run'],'mode'=>$mode,'status'=>$finished?($mode==='PREVIEW'&&($s['ready_count']??0)===0?'REVIEW_REQUIRED':'FINISHED'):'IN_PROGRESS','phase'=>$mode,'binding'=>$binding,'manifest_sha256'=>$cfg['manifest_sha256'],'preview_sha256'=>$cfg['preview_sha256']??null,
        'processed'=>$s['cursor'],'total'=>count($eligible),'ready_count'=>$mode==='PREVIEW'?($s['ready_count']??0):$readyIndex->count(),'ready_pages'=>$mode==='PREVIEW'?($s['ready_pages']??[]):[],'hold_counts'=>array_count_values($s['holds']),'holds'=>$s['holds'],'schema_counts'=>$schemaCounts,'logical_foreign_keys'=>$logicalCount,'logical_checked_components'=>$s['logical_checked_components']??0,'logical_checked_edges'=>$s['logical_checked_edges']??0,'schema_holds_by_table'=>$s['schema_holds']??[],'schema_report'=>'schema-report.json','apply_ready'=>$mode==='PREVIEW'&&$finished&&($s['ready_count']??0)>0,'inserted_this_run'=>$s['inserted'],'covered'=>$s['covered'],'verified'=>$s['verified'],'residual_exclusion_sha256'=>$residual,'source_components'=>count($manifest['components']),'excluded_components'=>count($manifest['components'])-count($eligible),'flags_changed'=>0,'updated_utc'=>gmdate('c')];
    $sha=EconomicFinalFiles::save($root,$r);MigrationLiveAnalysis::atomic($root.'/'.$report,$r+['report_sha256'=>$sha]);exit(0);
}catch(Throwable $e){$code=function_exists('devGraphError')?devGraphError($e):'GRAPH_BOOT';if($root&&$lock&&isset($report))try{MigrationLiveAnalysis::atomic($root.'/'.$report,['format'=>DevHistoricalGraph::FORMAT,'environment'=>'production','run'=>$cfg['run'],'mode'=>$cfg['mode'],'status'=>'ERROR','code'=>$code,'flags_changed'=>0]);}catch(Throwable){}fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollback();if(is_resource($lock))fclose($lock);}
