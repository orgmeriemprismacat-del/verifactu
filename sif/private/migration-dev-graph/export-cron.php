<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$db=[];$cfg=[];
try{
    require __DIR__.'/bootstrap.php';require __DIR__.'/export.php';
    $cfg=devGraphConfig(__DIR__.'/export.local.php','development');[$root,$lock]=devGraphLock($private,'migration-dev-graph-export-data',$cfg['run']);
    [$db,$pins]=MigrationAnalysisDb::open(['source_mode'=>'import']);
    foreach($db as $d){$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);$d->exec('START TRANSACTION READ ONLY');}
    $m=DevHistoricalGraph::schema($db['sif_dev']);$counts=DevHistoricalGraphExport::counts($db['sif_dev'],$m);
    $binding=DevHistoricalGraph::hash([$pins,$counts,$m,devGraphCode(),$cfg]);$file=$root.'/state.json';
    $s=is_file($file)?EconomicFinalFiles::json($file,67108864):['binding'=>$binding,'run'=>$cfg['run'],'counts'=>$counts,'pass'=>1,'table'=>0,'cursor'=>null,'seen'=>[],'processed'=>0,'digest'=>str_repeat('0',64),'first'=>null,'components'=>[],'occupied'=>[],'orphans'=>[],'holds'=>[],'unresolved_scope'=>false,'finished'=>false];
    DevHistoricalGraph::need($s['binding']===$binding,'GRAPH_SOURCE_CHANGED_NEW_RUN');
    if(empty($s['blocked']))DevHistoricalGraphExport::tick($db,$m,$root,$s,$cfg['budget_seconds']);
    MigrationLiveAnalysis::atomic($file,$s);
    EconomicFinalFiles::report($root,['format'=>DevHistoricalGraph::FORMAT,'environment'=>'development','run'=>$cfg['run'],'status'=>!empty($s['blocked'])?'BLOCKED':($s['finished']?'FINISHED':'IN_PROGRESS'),'phase'=>'PASS_'.$s['pass'],'processed'=>($s['pass']-1)*array_sum($counts)+$s['processed'],'total'=>2*array_sum($counts),'components'=>count($s['components']),'hold_counts'=>$s['holds'],'transferable_components'=>$s['transferable_components']??0,'max_component_rows'=>$s['max_component_rows']??0,'hold_edges'=>$s['hold_edges']??[],'code'=>$s['blocked']??null,'manifest_sha256'=>$s['manifest']??null,'unresolved_scope'=>$s['unresolved_scope'],'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);exit(0);
}catch(Throwable $e){$c=function_exists('devGraphError')?devGraphError($e):'GRAPH_BOOT';if($root&&$lock)try{EconomicFinalFiles::report($root,['format'=>DevHistoricalGraph::FORMAT,'environment'=>'development','run'=>$cfg['run'],'status'=>'ERROR','code'=>$c,'database_writes'=>0,'flags_changed'=>0]);}catch(Throwable){}fwrite(STDERR,$c.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_resource($lock))fclose($lock);}
