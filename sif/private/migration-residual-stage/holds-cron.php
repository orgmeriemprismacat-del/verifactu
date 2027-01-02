<?php
declare(strict_types=1);
// No export lock: state.json is replaced atomically by the exporter. Keep
// this capacity change local to the DEV sidecar, not the PROD stage or vault.
function residualHoldCheckpoint(string $path):array{
    MigrationResidualReview::need(realpath($path)===$path&&!is_link($path)&&is_file($path),'REVIEW_CHECKPOINT');
    $f=fopen($path,'rb');MigrationResidualReview::need(is_resource($f),'REVIEW_CHECKPOINT');
    try{
        $st=fstat($f);MigrationResidualReview::need(is_array($st)&&($st['mode']&0170000)===0100000&&($st['mode']&0077)===0&&$st['size']>0&&$st['size']<=DEV_GRAPH_CHECKPOINT_MAX_BYTES,'REVIEW_CHECKPOINT');
        $bytes=stream_get_contents($f,DEV_GRAPH_CHECKPOINT_MAX_BYTES+1);
        MigrationResidualReview::need(is_string($bytes)&&strlen($bytes)===$st['size'],'REVIEW_CHECKPOINT');
        return [json_decode($bytes,true,128,JSON_THROW_ON_ERROR),hash('sha256',$bytes)];
    }finally{fclose($f);}
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
$root=null;$lock=null;$db=[];$cfg=[];$s=null;
try{
    require dirname(__DIR__).'/migration-dev-graph/bootstrap.php';
    require dirname(__DIR__).'/migration-dev-graph/export.php';
    require __DIR__.'/review.php';
    require_once dirname(__DIR__).'/migration-dev-graph/export-diagnostic-cron.php';
    $cfg=devGraphConfig(__DIR__.'/holds.local.php','development');
    MigrationResidualReview::need(MigrationLiveAnalysis::validRun($cfg['export_run']??null),'REVIEW_CONFIG');
    [$root,$lock]=devGraphLock($private,'migration-graph-hold-review-data',$cfg['run']);
    $source=$private.'/migration-dev-graph-export-data/'.$cfg['export_run'];EconomicFinalFiles::dir($source);
    $binding=DevHistoricalGraph::hash([$cfg,hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/review.php'),devGraphCode()]);
    $file=$root.'/state.json';
    if(is_file($file)){
        $s=EconomicFinalFiles::json($file,67108864);
        // The only allowed previous binding is the exact original
        // sidecar and review library, with identical cfg and graph seal.
        $previous=hash_file('sha256',__DIR__.'/review.php')==='9625e3f8aa00f6c6e5b2c4c0008bbc101377ea9485c158b67d3ec4e5bd91f48d'
            ?DevHistoricalGraph::hash([$cfg,'9362105c58a3783c49764b7616bc674dfdffdd429bc1f9bc4ea70e9357df6516','9625e3f8aa00f6c6e5b2c4c0008bbc101377ea9485c158b67d3ec4e5bd91f48d',devGraphCode()]):null;
        MigrationResidualReview::need(($s['binding']??null)===$binding||($previous!==null&&($s['binding']??null)===$previous),'REVIEW_NEW_RUN');
        $s['binding']=$binding;
    }else{
        devGraphCheckpointMemory();
        [$cp,$sha]=residualHoldCheckpoint($source.'/state.json');
        $snapshot=MigrationResidualReview::snapshot($cp,$cfg['export_run'],$sha);unset($cp);
        $s=['binding'=>$binding,'snapshot'=>$snapshot,'phase'=>'INTAKE','intake'=>0,'pending'=>[],'table_cursor'=>[],
            'roots'=>[],'results'=>[],'exception_cases'=>[],'result_counts'=>[],'located'=>0,'scan_rows'=>0,'finished'=>false,'pins'=>null];
    }
    $start=microtime(true);$end=$start+$cfg['budget_seconds'];
    $items=$s['snapshot']['items'];
    if(!$s['finished']&&$s['phase']==='INTAKE'){
        $keys=array_keys($items);
        for($n=0;$s['intake']<count($keys)&&$n<300&&microtime(true)<$end;$n++,$s['intake']++){
            $h=$keys[$s['intake']];$art=EconomicFinalFiles::json($source.'/'.$h,65536,$h);
            [$table,$key]=MigrationResidualReview::heldRoot($art,$items[$h]);
            MigrationResidualReview::need(!isset($s['pending'][$table][$key]),'REVIEW_DUPLICATE_ROOT');
            $s['pending'][$table][$key]=$h;
        }
        if($s['intake']===count($keys))$s['phase']='LOCATE';
    }elseif(!$s['finished']){
        [$db,$pins]=MigrationAnalysisDb::open(['source_mode'=>'import']);
        foreach($db as $d){$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);MigrationResidualReview::need($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'REVIEW_READ_ONLY');}
        $d=$db['sif_dev'];$web=$db['web_dev'];$hist=$db['gestio_dev'];
        $m=DevHistoricalGraph::schema($d);
        $exportCfg=devGraphConfig(dirname(__DIR__).'/migration-dev-graph/export.local.php','development');
        MigrationResidualReview::need($exportCfg['run']===$cfg['export_run']
            &&DevHistoricalGraph::hash([$pins,$s['snapshot']['source_counts'],$m,devGraphCode(),$exportCfg])===$s['snapshot']['source_binding'],'REVIEW_EXPORT_BINDING');
        $fingerprint=DevHistoricalGraph::hash([$pins,$m]);
        MigrationResidualReview::need($s['pins']===null||$s['pins']===$fingerprint,'REVIEW_SOURCE_CHANGED');$s['pins']=$fingerprint;
        if($s['phase']==='LOCATE'){
            foreach(array_keys($s['pending']) as $t){
                if(!$s['pending'][$t]){unset($s['pending'][$t]);continue;}
                $pk=$m[$t]['keys']['PRIMARY']??[];
                MigrationResidualReview::need(count($pk)===1,'REVIEW_PK');
                $col=DevHistoricalGraph::q($pk[0]);$table=DevHistoricalGraph::q($t);
                while(microtime(true)<$end){
                    $cursor=$s['table_cursor'][$t]??null;
                    $rows=DevHistoricalGraph::read($d,'SELECT '.$col.' FROM '.$table.($cursor===null?'':' WHERE '.$col.' > ?').' ORDER BY '.$col.' LIMIT 1000',$cursor===null?[]:[$cursor]);
                    if(!$rows){
                        foreach($s['pending'][$t] as $key=>$h)$s['roots'][$h]=['table'=>$t,'key'=>$key,'pk'=>null];
                        unset($s['pending'][$t]);break;
                    }
                    foreach($rows as $r){
                        $key=DevHistoricalGraph::key($t,$r,$m);if(isset($s['pending'][$t][$key])){
                            $h=$s['pending'][$t][$key];$s['roots'][$h]=['table'=>$t,'key'=>$key,'pk'=>$r[$pk[0]]];$s['located']++;unset($s['pending'][$t][$key]);
                        }
                        $s['table_cursor'][$t]=$r[$pk[0]];$s['scan_rows']++;
                    }
                    if(!$s['pending'][$t]){unset($s['pending'][$t]);break;}
                }
                if(microtime(true)>=$end)break;
            }
            if(!$s['pending'])$s['phase']='REVIEW';
        }elseif($s['phase']==='REVIEW'){
            // No re-scan of transferable graphs. One held closure per tick
            // when slow, bounded by the existing closure's own timeout.
            foreach($items as $h=>$old){
                if(isset($s['results'][$h]))continue;
                $r=$s['roots'][$h];$t=$r['table'];$diag=null;$graph=null;$facts=null;$candidate=null;$missing=null;$current='ROOT_NOT_FOUND';
                if($r['pk']!==null){
                    $pk=$m[$t]['keys']['PRIMARY'][0];
                    $seed=DevHistoricalGraph::read($d,'SELECT * FROM '.DevHistoricalGraph::q($t).' WHERE '.DevHistoricalGraph::q($pk).'=? LIMIT 2',[$r['pk']]);
                    if(count($seed)===1&&DevHistoricalGraph::key($t,$seed[0],$m)===$r['key']){
                        try{
                            $reads=new DevHistoricalGraphReads($d);
                            $graph=DevHistoricalGraph::closure($d,$m,$t,$seed[0],$diag,$reads);
                            $graph['evidence']=DevHistoricalGraph::evidence($d,$hist,$web,$graph,$m);
                            $current='RECHECK_ELIGIBLE';
                            // Isolated candidate only: never place it in the
                            // active export folder or an authorized import.
                            $candidate=EconomicFinalFiles::save($root,['format'=>'PRISMA_GRAPH_SUPPLEMENT_CANDIDATE_V1','held_sha256'=>$h,'graph'=>$graph,'apply_authorized'=>false]);
                        }catch(DomainException $ex){$current=devGraphError($ex);}
                        if($current==='GRAPH_PARENT_MISSING'&&isset($reads)){
                            try{$missing=MigrationResidualReview::missingParent($m,$t,$seed[0],$reads,microtime(true)+3);}
                            catch(DomainException){$missing=null;}
                        }
                        if($graph!==null)$facts=MigrationResidualReview::facts($graph,$web);
                    }
                }
                $route=MigrationResidualReview::route($current);
                $detail=EconomicFinalFiles::save($root,['format'=>'PRISMA_GRAPH_HOLD_CASE_V1','held_sha256'=>$h,'original_hold'=>$old,'current_hold'=>$current,
                    'route'=>$route,'root'=>$r,'edge'=>$diag['edge']??null,'tables'=>$diag['tables']??[],'missing_parent'=>$missing,'facts'=>$facts,'candidate_sha256'=>$candidate,'apply_authorized'=>false]);
                $s['results'][$h]=$detail;
                if($old!=='GRAPH_ENROLLMENT_NOT_HISTORIC'||$current!==$old){
                    $s['exception_cases'][$h]=['table'=>$t,'pk'=>$r['pk'],'old'=>$old,'current'=>$current,'route'=>$route,
                        'edge'=>$diag['edge']??null,'missing_parent'=>$missing,'case_sha256'=>$detail,'candidate_sha256'=>$candidate];
                }
                $s['result_counts'][$route]=($s['result_counts'][$route]??0)+1;
                if(microtime(true)>=$end)break;
            }
            if(count($s['results'])===count($items))$s['finished']=true;
        }
    }
    if(!$items&&$s['intake']===0)$s['finished']=true;
    MigrationLiveAnalysis::atomic($file,$s);
    MigrationLiveAnalysis::atomic($root.'/exception-cases.json',['format'=>'PRISMA_GRAPH_HOLD_EXCEPTION_LIST_V1','run'=>$cfg['run'],'checkpoint_sha256'=>$s['snapshot']['checkpoint_sha256'],
        'cases'=>array_values($s['exception_cases']),'scope_complete'=>false,'apply_authorized'=>false]);
    $idx=$s['finished']?EconomicFinalFiles::save($root,['format'=>'PRISMA_GRAPH_HOLD_CASE_INDEX_V1','source'=>$s['snapshot']['checkpoint_sha256'],'cases'=>$s['results'],'apply_authorized'=>false]):null;
    EconomicFinalFiles::report($root,['format'=>MigrationResidualReview::FORMAT,'environment'=>'development','run'=>$cfg['run'],'export_run'=>$cfg['export_run'],
        'status'=>$s['finished']?'REVIEW_REQUIRED':'IN_PROGRESS','phase'=>$s['phase'],'processed'=>count($s['results']),'total'=>count($items),
        'intake'=>$s['intake'],'exception_cases'=>count($s['exception_cases']),'located'=>$s['located'],'scan_rows'=>$s['scan_rows'],'hold_counts'=>$s['snapshot']['holds'],'result_counts'=>$s['result_counts'],
        'checkpoint_sha256'=>$s['snapshot']['checkpoint_sha256'],'source_pass'=>$s['snapshot']['source_pass'],'source_processed'=>$s['snapshot']['source_processed'],
        'export_finished'=>$s['snapshot']['export_finished'],'unresolved_scope'=>$s['snapshot']['unresolved_scope'],'cases_sha256'=>$idx,
        'scope_complete'=>false,'apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);exit(0);
}catch(Throwable $e){
    $code=function_exists('devGraphError')?devGraphError($e):'REVIEW_BOOT';
    if($root&&$lock)try{EconomicFinalFiles::report($root,['format'=>'PRISMA_GRAPH_HOLD_REVIEW_V1','environment'=>'development','run'=>$cfg['run'],'status'=>'ERROR','code'=>$code,'scope_complete'=>false,'apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);}catch(Throwable){}
    fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_resource($lock))fclose($lock);}
