<?php
declare(strict_types=1);
// Recovery-only entrypoint for dev-graph-export. The sealed files in
// devGraphCode() must remain unchanged during a run.
// The root cache is larger than a single sealed component. Keep the larger
// bound local to this unsealed recovery entrypoint, not the transport vault.
const DEV_GRAPH_CHECKPOINT_MAX_BYTES = 268435456;
// JSON decoding and atomic encoding need room for PHP's associative arrays.
// Only raise an existing finite, lower per-process limit; never lower a limit.
function devGraphCheckpointMemory():void{
    $limit=trim((string)ini_get('memory_limit'));
    if(preg_match('/^([0-9]+)\s*([KMG]?)$/iD',$limit,$m)!==1)return;
    $scale=match(strtoupper($m[2])){'K'=>1024,'M'=>1048576,'G'=>1073741824,default=>1};
    if((float)$m[1]*$scale<805306368)ini_set('memory_limit','768M');
}
// Only fixed, redacted metadata leaves the Throwable; no SQL, values or DSNs.
function devGraphDiagnostic(Throwable $e,string $stage,string $pay,?array $state,?array $schema,int $checkpoint):array{
    $type=get_class($e);
    if(!preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/D',$type))$type='Throwable';
    $frames=[];
    $trace=[['file'=>$e->getFile(),'line'=>$e->getLine()],...$e->getTrace()];
    foreach($trace as $frame){
        $file=$frame['file']??'';
        if(!is_string($file)||!str_starts_with($file,$pay.'/'))continue;
        $relative=substr($file,strlen($pay)+1);
        if(!preg_match('~^[A-Za-z0-9_./-]+\.php$~D',$relative))continue;
        $entry=['file'=>$relative,'line'=>(int)($frame['line']??0)];
        $fn=($frame['class']??'').($frame['type']??'').($frame['function']??'');
        if(preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\:>\-]*$/D',$fn))$entry['function']=$fn;
        $frames[]=$entry;
        if(count($frames)>=8)break;
    }
    $out=['stage'=>$stage,'exception_type'=>$type,'frames'=>$frames,'checkpoint_processed'=>$checkpoint,
        'attempted_processed'=>is_int($state['processed']??null)?$state['processed']:null,
        'pass'=>is_int($state['pass']??null)?$state['pass']:null,'seed_table'=>null];
    if($schema!==null&&is_int($state['table']??null)){
        $out['seed_table']=DevHistoricalGraphExport::seeds($schema)[$state['table']]??null;
    }
    if($e instanceof PDOException){
        $info=$e->errorInfo??[];$sqlstate=$info[0]??$e->getCode();$errno=$info[1]??null;
        $out['sqlstate']=is_string($sqlstate)&&preg_match('/^[A-Z0-9]{5}$/D',$sqlstate)?$sqlstate:null;
        $out['mysql_errno']=is_scalar($errno)&&preg_match('/^[0-9]{1,6}$/D',(string)$errno)?(int)$errno:null;
        // Only a schema identifier from MySQL's fixed unknown-column error.
        // Never publish the complete message or a duplicate-key value.
        if($out['mysql_errno']===1054&&is_string($info[2]??null)&&preg_match("/^Unknown column '([A-Za-z_][A-Za-z0-9_.]{0,120})' in /D",$info[2],$match))
            $out['unknown_column']=$match[1];
    }
    return $out;
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
$root=null;$lock=null;$db=[];$cfg=[];$s=null;$m=null;$checkpoint=0;$stage='BOOT';
try{
    require __DIR__.'/bootstrap.php';require __DIR__.'/export.php';
    $stage='CONFIG';$cfg=devGraphConfig(__DIR__.'/export.local.php','development');$stage='LOCK';[$root,$lock]=devGraphLock($private,'migration-dev-graph-export-data',$cfg['run']);
    $stage='CONNECTIONS';[$db,$pins]=MigrationAnalysisDb::open(['source_mode'=>'import']);
    $stage='READ_ONLY_TRANSACTION';foreach($db as $d){$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);DevHistoricalGraph::need($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'GRAPH_READ_ONLY');}
    $stage='SOURCE_ROUTES';DevHistoricalGraphExport::sourceSchema($db['gestio_dev'],$db['web_dev']);
    $stage='SCHEMA';$m=DevHistoricalGraph::schema($db['sif_dev']);$stage='COUNTS';$counts=DevHistoricalGraphExport::counts($db['sif_dev'],$m);
    $stage='CHECKPOINT';$file=$root.'/state.json';
    devGraphCheckpointMemory();
    $s=is_file($file)?EconomicFinalFiles::json($file,DEV_GRAPH_CHECKPOINT_MAX_BYTES):null;
    $checkpoint=is_int($s['processed']??null)?$s['processed']:0;
    $s=DevHistoricalGraphExport::checkpoint($s,$pins,$counts,$m,devGraphCode(),$cfg);
    $stage='EXPORT_TICK';if(empty($s['blocked']))DevHistoricalGraphExport::tick($db,$m,$root,$s,$cfg['budget_seconds']);
    $stage='CHECKPOINT_WRITE';MigrationLiveAnalysis::atomic($file,$s);
    $stage='REPORT_WRITE';EconomicFinalFiles::report($root,['diagnostic_runner'=>true,'checkpoint_bytes'=>filesize($file),'checkpoint_max_bytes'=>DEV_GRAPH_CHECKPOINT_MAX_BYTES,'memory_peak_bytes'=>memory_get_peak_usage(true),'format'=>DevHistoricalGraph::FORMAT,'environment'=>'development','run'=>$cfg['run'],'status'=>!empty($s['blocked'])?'BLOCKED':($s['finished']?'FINISHED':'IN_PROGRESS'),...DevHistoricalGraphExport::progress($s),'source_routes'=>['originals'=>'gestio_dev.factures','enrollments'=>'web_dev.inscripcions','graph'=>'sif_dev'],'components'=>count($s['components']),'hold_counts'=>$s['holds'],'transferable_components'=>$s['transferable_components']??0,'max_component_rows'=>$s['max_component_rows']??0,'hold_edges'=>$s['hold_edges']??[],'code'=>$s['blocked']??null,'manifest_sha256'=>$s['manifest']??null,'unresolved_scope'=>$s['unresolved_scope'],'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);exit(0);
}catch(Throwable $e){
    $c=function_exists('devGraphError')?devGraphError($e):'GRAPH_BOOT';
    $detail=devGraphDiagnostic($e,$stage,$pay??dirname(__DIR__,2),$s,$m,$checkpoint);
    $report=['format'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1','environment'=>'development','run'=>$cfg['run']??null,'status'=>'ERROR','code'=>$c,'diagnostic_runner'=>true,'checkpoint_max_bytes'=>DEV_GRAPH_CHECKPOINT_MAX_BYTES,'memory_peak_bytes'=>memory_get_peak_usage(true),'diagnostic'=>$detail,'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')];
    if($root&&$lock)try{EconomicFinalFiles::report($root,$report);}catch(Throwable){}
    fwrite(STDERR,json_encode($report,JSON_UNESCAPED_SLASHES).PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_resource($lock))fclose($lock);}
