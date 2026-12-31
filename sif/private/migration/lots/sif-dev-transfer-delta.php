<?php
declare(strict_types=1);
// Optional compare of two complete immutable observational runs. No DB
// connection, no approval, and no removal from any database.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/sif-dev-transfer.php';
$lock=null;$active=false;$dir=null;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','TRANSFER_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $run=$c['sif_transfer_run']??$c['run'];$previous=$c['sif_transfer_baseline_run']??null;
    SifDevTransfer::check(MigrationLiveAnalysis::validRun($run)&&MigrationLiveAnalysis::validRun($previous)&&$run!==$previous,'TRANSFER_DELTA_RUN');
    $base=dirname(__DIR__,2).'/migration-data/sif-dev-transfer';$dir=$base.'/'.$run;$prior=$base.'/'.$previous;
    foreach([$base,$dir,$prior] as $path)SifDevTransfer::check(is_dir($path)&&realpath($path)===$path&&!is_link($path)&&(fileperms($path)&0077)===0,'PATH');
    SifDevTransfer::check(!is_link($dir.'/delta.lock'),'PATH');$lock=fopen($dir.'/delta.lock','c');
    SifDevTransfer::check(is_resource($lock),'LOCK');if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_TRANSFER_DELTA_BUSY\n";exit;}
    $active=true;
    $read=static function(string $p,string $r):array{
        $m=MigrationPreparation::read($p.'/manifest.json');$digest=$m['manifest']??null;unset($m['manifest']);
        SifDevTransfer::check($m['format']===SifDevTransfer::FORMAT&&$m['run']===$r&&$digest===SifDevTransfer::hash($m),'TRANSFER_MANIFEST');
        return $m+['manifest'=>$digest];
    };
    $a=$read($prior,$previous);$b=$read($dir,$run);
    SifDevTransfer::check($a['binding']===$b['binding'],'TRANSFER_DELTA_PIN');
    $binding=SifDevTransfer::hash([$a['manifest'],$b['manifest']]);
    $root=$dir.'/delta';MigrationPreparation::privateDir($root);$out=$root.'/'.$binding;MigrationPreparation::privateDir($out);
    $index=static function(string $path,array $p):array{
        SifDevTransfer::check(preg_match('/^index-[0-9]{7}\.json$/D',$p['index'])===1,'TRANSFER_INDEX');
        return MigrationPreparation::read($path.'/'.$p['index'],2097152,$p['index_sha256']);
    };
    // Only the compact fingerprints are loaded, not document/PII graphs.
    $old=[];foreach($a['pages'] as $p)foreach($index($prior,$p) as $v){
        SifDevTransfer::check(!isset($old[$v['key']])&&count($old)<300000,'TRANSFER_DELTA_DUPLICATE_OR_LIMIT');
        $old[$v['key']]=$v['dev_digest'].$v['source_digest'];
    }
    $counts=['NEW'=>0,'UNCHANGED'=>0,'CHANGED_REVIEW'=>0,'REMOVED_REVIEW'=>0];$seen=[];
    foreach($b['pages'] as $i=>$p){
        $changes=[];
        foreach($index($dir,$p) as $v){
            $k=$v['key'];SifDevTransfer::check(!isset($seen[$k])&&count($seen)<300000,'TRANSFER_DELTA_DUPLICATE_OR_LIMIT');$seen[$k]=true;
            $priorDigest=$old[$k]??null;
            $oldEntry=$priorDigest===null?null:['dev_digest'=>substr($priorDigest,0,64),'source_digest'=>substr($priorDigest,64)];
            $status=SifDevTransfer::delta($oldEntry,$v);$counts[$status]++;unset($old[$k]);
            if($status!=='UNCHANGED')$changes[]=$v+['status'=>$status];
        }
        MigrationLiveAnalysis::atomic($out.'/changes-'.sprintf('%07d',$i).'.json',$changes);
    }
    $removed=[];foreach($old as $k=>$h){$removed[]=['key'=>$k,'dev_digest'=>substr($h,0,64),'source_digest'=>substr($h,64),'status'=>'REMOVED_REVIEW'];}
    $counts['REMOVED_REVIEW']=count($removed);
    MigrationLiveAnalysis::atomic($out.'/removed-review.json',$removed);
    MigrationLiveAnalysis::atomic($dir.'/delta-report.json',['status'=>'FINISHED','format'=>SifDevTransfer::FORMAT,'go'=>'NO_GO','binding'=>$binding,
        'baseline'=>$a['manifest'],'current'=>$b['manifest'],'counts'=>$counts,'deleted'=>0,'automatic_approval'=>false]);
    echo "SIF_DEV_TRANSFER_DELTA_FINISHED\n";
}catch(Throwable $e){
    $why=SifDevTransfer::reason($e);if($active&&$dir)try{MigrationLiveAnalysis::atomic($dir.'/delta-status.json',['status'=>'ERROR','code'=>$why,'go'=>'NO_GO']);}catch(Throwable){}
    error_log('MIGRATION_SIF_DEV_TRANSFER_DELTA '.$why);echo 'SIF_DEV_TRANSFER_DELTA_ERROR '.$why."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
