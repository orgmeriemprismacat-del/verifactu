<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$db=[];$cfg=[];$s=null;
try{
    require __DIR__.'/bootstrap.php';require __DIR__.'/target.php';require __DIR__.'/schema-compat.php';
    $cfg=devGraphConfig(__DIR__.'/graph.local.php','production');
    require __DIR__.'/panel-authorization.php';
    // FTP text transfers can convert LF to CRLF. Only this executable-code
    // check accepts identical normalized bytes; keep the raw canonical files,
    // devGraphCode(), PREVIEW binding and every authorization hash unchanged.
    $canonical=file_get_contents(__DIR__.'/cron.php');
    DevGraphPanelAuthorization::need(is_string($canonical)&&hash('sha256',str_replace("\r\n","\n",$canonical))===DevGraphPanelAuthorization::CANONICAL_CRON,'GRAPH_PANEL_ENGINE_VERSION');unset($canonical);
    DevHistoricalGraph::need(in_array($cfg['mode']??null,['PREVIEW','APPLY','VERIFY'],true)&&MigrationEconomic::hex($cfg['manifest_sha256']??null)&&MigrationLiveAnalysis::validRun($cfg['export_run']??null),'GRAPH_CONFIG');
    $mode='APPLY';$cfg['mode']=$mode;$report='apply-report.json';
    [$root,$lock]=devGraphLock($private,'migration-dev-graph-data',$cfg['run']);
    $authBytes=EconomicFinalFiles::bytes($root.'/'.DevGraphPanelAuthorization::FILE,65536);$panelSha=hash('sha256',$authBytes);$panelAuth=json_decode($authBytes,true,128,JSON_THROW_ON_ERROR);
    DevHistoricalGraph::need(is_array($panelAuth),'GRAPH_PANEL_BACKUP_OR_FREEZE');$cfg['preview_sha256']=$panelAuth['preview_sha256']??null;
    DevGraphPanelAuthorization::validate($panelAuth,$cfg['run'],$cfg['manifest_sha256'],(string)$cfg['preview_sha256'],time());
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
    $schemaCounts=array_count_values(array_column($comparison,'status'));$logicalCount=0;foreach($comparison as $entry)$logicalCount+=count($entry['logical_foreign_keys']??[]);
    $triggerTables=array_column(DevHistoricalGraph::read($db['factures'],'SELECT EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()'),'EVENT_OBJECT_TABLE');
    // Same exact fingerprint as the canonical PREVIEW; no substitution.
    $binding=DevHistoricalGraph::hash([$cfg['run'],$cfg['manifest_sha256'],$c['pins'],$c['snapshot'],$c['release'],$schema,devGraphCode(),hash_file('sha256',__DIR__.'/schema-compat.php')]);
    $prior=EconomicFinalFiles::json($root.'/'.$cfg['preview_sha256'],67108864,$cfg['preview_sha256']);
    DevHistoricalGraph::need($prior['format']===DevHistoricalGraph::FORMAT&&$prior['status']==='FINISHED'&&$prior['mode']==='PREVIEW'&&$prior['binding']===$binding&&$prior['run']===$cfg['run'],'GRAPH_PREVIEW_BINDING');
    $readyIndex=new DevHistoricalGraphReady($root,$prior);
    DevHistoricalGraph::need($readyIndex->count()>0&&$panelAuth['ready_count']===$readyIndex->count(),'GRAPH_PANEL_READY_COUNT');
    $eligible=array_values(array_filter($manifest['components'],static fn($r)=>$readyIndex->has($r['sha'])));
    DevHistoricalGraph::need(count($eligible)===$readyIndex->count(),'GRAPH_READY_INDEX');
    $state=$root.'/'.strtolower($mode).'-state.json';
    $phaseBinding=DevHistoricalGraph::hash([$binding,$mode,$cfg['preview_sha256'],$panelSha,hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/panel-authorization.php')]);
    $s=is_file($state)?EconomicFinalFiles::json($state,67108864):['binding'=>$phaseBinding,'cursor'=>0,'ready'=>[],'holds'=>[],'schema_holds'=>[],'inserted'=>0,'covered'=>0,'verified'=>0];
    DevHistoricalGraph::need($s['binding']===$phaseBinding,'GRAPH_STAGE_BINDING');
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
            DevHistoricalGraph::need(!$incompatible,'GRAPH_SCHEMA_DRIFT');
            $logicalChecks=DevHistoricalGraphSchemaCompatibility::logicalEdges($comparison,$schema,$g);
            foreach($g['rows'] as $node){
                DevHistoricalGraph::need(in_array($node['table'],DevHistoricalGraph::DOC,true)||!in_array($node['table'],$triggerTables,true),'GRAPH_TARGET_TRIGGER');
            }
            foreach($db as $role=>$d){if($role==='factures')$d->beginTransaction();else $d->exec('START TRANSACTION READ ONLY');}
            DevGraphPanelAuthorization::validate($panelAuth,$cfg['run'],$cfg['manifest_sha256'],$cfg['preview_sha256'],time());
            $p=DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,true,false,$logicalChecks);
            $n=DevHistoricalGraphTarget::inserts($p);$body=DevHistoricalGraph::hash(DevHistoricalGraphTarget::bodies($p));$plan=DevHistoricalGraph::hash($p);
            $expected=$readyIndex->get($h);DevHistoricalGraph::need($expected['body']===$body,'GRAPH_PREVIEW_CHANGED');
            if($n>0){
                $same=$expected['plan']===$plan&&$expected['inserts']===$n;
                $sharedAlready=isset($expected['non_shared_plan'],$expected['non_shared_inserts'],$expected['shared_actions'])&&DevHistoricalGraphTarget::sharedTransition($expected['shared_actions'],$p)&&$expected['non_shared_plan']===DevHistoricalGraph::hash(DevHistoricalGraphTarget::nonSharedPlan($p))&&$expected['non_shared_inserts']===DevHistoricalGraphTarget::inserts(DevHistoricalGraphTarget::nonSharedPlan($p))&&$n<=$expected['inserts'];
                DevHistoricalGraph::need($same||$sharedAlready,'GRAPH_PREVIEW_CHANGED');
                $fiscalBefore=safety($target);
                DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,true,true,$logicalChecks);
                $after=DevHistoricalGraphTarget::plan($target,$db['gestio'],$db['web'],$schema,$g,true,false,$logicalChecks);
                DevHistoricalGraph::need(DevHistoricalGraphTarget::inserts($after)===0&&DevHistoricalGraph::hash(DevHistoricalGraphTarget::bodies($after))===$body,'GRAPH_POSTCONDITION');
                DevHistoricalGraph::need(safety($target)===$fiscalBefore,'GRAPH_FISCAL_SIDE_EFFECT');
                DevGraphPanelAuthorization::validate($panelAuth,$cfg['run'],$cfg['manifest_sha256'],$cfg['preview_sha256'],time());$target->commit();$s['inserted']+=$n;
            }else{$s['covered']++;}
        }finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();}
        $s['cursor']++;
        // Original per-commit checkpoint. Do not mix with manual permissions.
        MigrationLiveAnalysis::atomic($state,$s);
    }
    MigrationLiveAnalysis::atomic($state,$s);
    $finished=$s['cursor']===count($eligible);
    $r=['format'=>DevHistoricalGraph::FORMAT,'environment'=>'production','run'=>$cfg['run'],'mode'=>'APPLY','status'=>$finished?'FINISHED':'IN_PROGRESS','phase'=>'APPLY','binding'=>$binding,'manifest_sha256'=>$cfg['manifest_sha256'],'preview_sha256'=>$cfg['preview_sha256'],
        'processed'=>$s['cursor'],'total'=>count($eligible),'ready_count'=>$readyIndex->count(),'ready_pages'=>[],'hold_counts'=>array_count_values($s['holds']),'holds'=>$s['holds'],'schema_counts'=>$schemaCounts,'logical_foreign_keys'=>$logicalCount,'schema_holds_by_table'=>[],'apply_ready'=>false,'inserted_this_run'=>$s['inserted'],'covered'=>$s['covered'],'verified'=>0,'residual_exclusion_sha256'=>null,'source_components'=>count($manifest['components']),'excluded_components'=>count($manifest['components'])-count($eligible),'flags_changed'=>0,'updated_utc'=>gmdate('c'),
        'authorization_type'=>DevGraphPanelAuthorization::FORMAT,'operator_authorization_sha256'=>$panelSha,'provider_checksums_verified'=>false];
    $sha=EconomicFinalFiles::save($root,$r);MigrationLiveAnalysis::atomic($root.'/'.$report,$r+['report_sha256'=>$sha]);exit(0);
}catch(Throwable $e){$code=function_exists('devGraphError')?devGraphError($e):'GRAPH_BOOT';if($root&&$lock&&isset($report))try{MigrationLiveAnalysis::atomic($root.'/'.$report,['format'=>DevHistoricalGraph::FORMAT,'environment'=>'production','run'=>$cfg['run'],'mode'=>$cfg['mode'],'status'=>'ERROR','code'=>$code,'flags_changed'=>0]);}catch(Throwable){}fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollback();if(is_resource($lock))fclose($lock);}
