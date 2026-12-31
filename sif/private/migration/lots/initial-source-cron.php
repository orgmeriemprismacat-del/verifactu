<?php
declare(strict_types=1);
// PAY-DEV CLI only. Reuses the existing private GESTIO credential. No DEV
// connection, destination connection, write engine, permit or fiscal flags.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/production-check.php';
require_once __DIR__.'/initial-source.php';
$root=dirname(__DIR__,2).'/migration-data';
$base=$root.'/initial-source';$lock=null;$active=false;$s=null;
try{
    $pay=dirname(__DIR__,3);
    require_once $pay.'/config/load-runtime-secrets.php';
    MigrationInitialSource::check(getenv('SIF_ENV')==='development','INITIAL_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $mode=MigrationLiveAnalysis::sourceMode($c);
    MigrationInitialSource::check(in_array($mode,['direct','direct-existing-account'],true),'INITIAL_SOURCE_MODE');
    MigrationInitialSource::check(is_dir($root)&&!is_link($root)&&realpath($root)===$root&&(fileperms($root)&0077)===0,'PATH');
    MigrationPreparation::privateDir($base);$run=$c['initial_run']??$c['run'];MigrationInitialSource::check(MigrationLiveAnalysis::validRun($run),'INITIAL_RUN');$dir=$base.'/'.$run;MigrationPreparation::privateDir($dir);
    MigrationInitialSource::check(!is_link($dir.'/lock')&&!is_link($dir.'/state.json'),'PATH');
    $lock=fopen($dir.'/lock','c');MigrationInitialSource::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "INITIAL_SOURCE_BUSY\n";exit;}
    $active=true;
    $full=MigrationLiveAnalysis::map();$map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map($full));
    $order=MigrationInitialSource::tables($map);$source=MigrationAnalysisDb::connect($c['source'],'gestio',(string)($c['source_ca']??''));
    $pin=MigrationAnalysisDb::prepareSource($source,$mode);
    $identity=MigrationAnalysisDb::query($source,'SELECT @@server_uuid AS server,DATABASE() AS db')[0];
    MigrationInitialSource::check($identity['db']==='gestio'&&preg_match('/^[a-f0-9-]{36}$/D',$identity['server'])===1,'INITIAL_SOURCE_IDENTITY');
    $statePath=$dir.'/state.json';$mapHash=MigrationInitialSource::hash($map);
    $s=is_file($statePath)?MigrationPreparation::read($statePath,33554432):[
        'format'=>MigrationInitialSource::FORMAT,'source'=>'gestio','server'=>$identity['server'],'pin'=>$pin,'run'=>$run,
        'page_size'=>MigrationInitialSource::PAGE,'map'=>$mapHash,'finished'=>false,'tables'=>[],'index'=>0,'after'=>[],
        'invoice_count'=>0,'invoice_pages'=>[],'seconds'=>0.0,'started'=>gmdate('c')];
    MigrationInitialSource::check($s['server']===$identity['server']&&$s['pin']===$pin&&$s['map']===$mapHash&&$s['format']===MigrationInitialSource::FORMAT,'INITIAL_SOURCE_CHANGED');
    $read=static fn(string $sql,array $args=[])=>MigrationAnalysisDb::query($source,$sql,$args);
    $count=static fn(string $t)=>(int)$read('SELECT COUNT(*) n FROM '.MigrationLiveAnalysis::id($t))[0]['n'];
    $start=microtime(true);
    while(!$s['finished']&&microtime(true)-$start<$c['budget_seconds']){
        $t=([...$order,'factures'])[$s['index']]??null;
        if($t===null){$s['finished']=true;$s['finished_at']=gmdate('c');break;}
        $m=$t==='factures'?$full['factures']:$map[$t];
        if(!$s['after']){
            MigrationAnalysisDb::schema($source,$t,$m);
            $cols=array_column($read('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]),'COLUMN_NAME');
            MigrationInitialSource::check(!array_diff($cols,$m['cols'])&&!array_diff($m['cols'],$cols),'INITIAL_SCHEMA_DRIFT');
            if($t==='factures')$s['invoice_count']=$count($t);
            else $s['tables'][$t]=['count'=>$count($t),'pages'=>[]];
        }
        [$where,$args]=MigrationLiveAnalysis::after($m['pk'],$s['after']?:null);
        $cols=implode(',',array_map([MigrationLiveAnalysis::class,'id'],$m['cols']));
        $pk=implode(',',array_map([MigrationLiveAnalysis::class,'id'],$m['pk']));
        $page=$read('SELECT '.$cols.' FROM '.MigrationLiveAnalysis::id($t).$where.' ORDER BY '.$pk.' LIMIT '.MigrationInitialSource::PAGE,$args);
        $n=count($page);$end=$n?MigrationInitialSource::key(end($page),$m['pk']):$s['after'];
        if($n){
            if($t==='factures'){
                // Private review queue, not fiscal decisions or payment proof.
                $entries=array_map(fn($r)=>['invoice'=>(int)$r['id'],'kind'=>$r['tipus'],'family'=>(int)$r['factura_relacionada'],
                    'source_digest'=>MigrationInitialSource::invoice($r),'status'=>'DOCUMENTARY_REVIEW_REQUIRED'],$page);
                $part=['format'=>'GESTIO_INVOICE_REVIEW_V1','source'=>'gestio','entries'=>$entries];
                $hash=MigrationInitialSource::hash($part);
                MigrationLiveAnalysis::atomic($dir.'/invoice-'.$hash.'.json',$part);
                $s['invoice_pages'][]=['hash'=>$hash,'n'=>$n];
            }else $s['tables'][$t]['pages'][]=['after'=>$s['after'],'end'=>$end,'n'=>$n,'digest'=>MigrationInitialSource::page($page,$m)];
        }
        $s['after']=$end;
        if($n<MigrationInitialSource::PAGE){
            $expected=$t==='factures'?$s['invoice_count']:$s['tables'][$t]['count'];
            $seen=array_sum(array_column($t==='factures'?$s['invoice_pages']:$s['tables'][$t]['pages'],'n'));
            MigrationInitialSource::check($seen===$expected&&$count($t)===$expected,'INITIAL_COUNT_CHANGED');
            $s['index']++;$s['after']=[];
        }
        MigrationLiveAnalysis::atomic($statePath,$s);
    }
    $s['seconds']+=microtime(true)-$start;MigrationLiveAnalysis::atomic($statePath,$s);
    $hash=null;
    if($s['finished']){
        $manifest=array_intersect_key($s,array_flip(['format','source','server','page_size','map','finished','tables']));
        MigrationInitialSource::groups($manifest,$map,$s['server']);
        $bytes=json_encode($manifest,JSON_THROW_ON_ERROR);
        $hash=hash('sha256',$bytes);
        MigrationLiveAnalysis::atomic($dir.'/web-'.$hash.'.json',$manifest);
        MigrationLiveAnalysis::atomic($dir.'/invoice-index.json',['format'=>'GESTIO_INVOICE_REVIEW_INDEX_V1','source'=>'gestio','count'=>$s['invoice_count'],'pages'=>$s['invoice_pages']]);
    }
    MigrationLiveAnalysis::atomic($base.'/report.json',['status'=>$s['finished']?'FINISHED':'IN_PROGRESS','go'=>'NO_GO','run'=>$run,
        'tables_completed'=>min(62,$s['index']),'web_rows'=>array_sum(array_column($s['tables'],'count')),
        'web_pages'=>array_sum(array_map(fn($t)=>count($t['pages']),$s['tables'])),
        'invoice_rows_reviewed'=>array_sum(array_column($s['invoice_pages'],'n')),'invoice_rows'=>$s['invoice_count'],'web_manifest'=>$hash,'read_seconds'=>round($s['seconds'],2)]);
    echo $s['finished']?"INITIAL_SOURCE_FINISHED\n":"INITIAL_SOURCE_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    if($active)try{MigrationLiveAnalysis::atomic($base.'/report.json',['status'=>'ERROR','code'=>$code,'go'=>'NO_GO']);}catch(Throwable){}
    error_log('MIGRATION_INITIAL_SOURCE '.$code);echo "INITIAL_SOURCE_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
