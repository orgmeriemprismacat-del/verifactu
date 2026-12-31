<?php
declare(strict_types=1);
// Supplemental reader only. Reuses the previous sealed pages and excludes
// every prior selected identity. No PROD access, no approval or DB writes.
final class SifDevRelationsSupplement
{
    const FORMAT='SIF_DEV_RELATIONS_SUPPLEMENT_V1';
    static function priorIndex(string $dir,array $pages):array{
        $out=[];
        foreach($pages as $p){
            SifDevTransfer::check(preg_match('/^index-[0-9]{7}\.json$/D',$p['index'])===1,'TRANSFER_PAGE');
            foreach(MigrationPreparation::read($dir.'/'.$p['index'],2097152,$p['index_sha256']) as $row){
                $k=$row['key'];
                if(!preg_match('/^(INVOICE|BRIDGE):[1-9][0-9]{0,17}$/D',$k))continue;
                SifDevTransfer::check(!isset($out[$k])&&MigrationInitialSource::hex($row['source_digest']??null),'SUPPLEMENT_PRIOR_DUPLICATE');
                $out[$k]=$row['source_digest'];
            }
        }
        return $out;
    }
    static function select(array $entries,array $prior,bool $allowNewInvoices=true):array{
        $out=[];$new=[];
        foreach($entries as $e){
            if($e['status']!=='CANDIDATE_REVIEW')continue;
            if($allowNewInvoices&&$e['entry']['kind']==='INVOICE'&&!isset($prior[$e['key']]))$new[$e['key']]=$e['source_digest'];
        }
        foreach($entries as $e){
            if($e['status']!=='CANDIDATE_REVIEW'){$out[]=$e;continue;}
            $k=$e['key'];$kind=$e['entry']['kind'];$id=$e['entry']['invoice'];
            if(isset($prior[$k])){
                $out[]=['key'=>'PRIOR_'.$k,'status'=>'SUPPLEMENT_PRIOR_SELECTED'];continue;
            }
            if($kind==='INVOICE'&&!$allowNewInvoices){
                $out[]=['key'=>'REVIEW_'.$k,'status'=>'SUPPLEMENT_SOURCE_DRIFT_OR_MISSING_INVOICE'];continue;
            }
            if($kind==='BRIDGE'){
                $original=$prior['INVOICE:'.$id]??$new['INVOICE:'.$id]??null;
                if($original!==$e['source_digest']){
                    $out[]=['key'=>'REVIEW_'.$k,'status'=>'SUPPLEMENT_SOURCE_DRIFT_OR_MISSING_INVOICE'];continue;
                }
            }
            SifDevTransfer::check(in_array($kind,['INVOICE','BRIDGE'],true),'SUPPLEMENT_KIND');
            $out[]=$e;
        }
        return $out;
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/sif-dev-transfer.php';require_once __DIR__.'/sif-dev-pending-review-cron.php';
$C=SifDevRelationsSupplement::class;
$root=null;$state=null;$run=null;$oldRun=null;$lock=null;$active=false;$done=false;$stage='BOOT';
$report=static function(string $status,?string $code=null)use(&$root,&$state,&$run,&$oldRun,&$stage,$C):void{
    MigrationLiveAnalysis::atomic($root.'/report.json',['format'=>$C::FORMAT,'status'=>$status,'go'=>'NO_GO','run'=>$run,
        'previous_run'=>$oldRun,'stage'=>$stage,'code'=>$code,'pages_processed'=>$state['cursor']??0,'pages_total'=>$state['total']??null,
        'counts'=>$state['counts']??[],'manifest'=>$state['manifest']??null,'production_writes'=>0,'approvals'=>0]);
};
register_shutdown_function(static function()use(&$active,&$done,$report):void{
    if($active&&!$done)try{$report('ERROR','UNEXPECTED_EXIT');}catch(Throwable){}
});
try{
    $parent=dirname(__DIR__,2).'/migration-data';MigrationPreparation::privateDir($parent);
    $root=$parent.'/sif-dev-relations-transfer';MigrationPreparation::privateDir($root);
    SifDevTransfer::check(!is_link($root.'/lock'),'PATH');$lock=fopen($root.'/lock','c');SifDevTransfer::check(is_resource($lock),'LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_RELATIONS_BUSY\n";exit;}
    $active=true;$report('IN_PROGRESS');
    $stage='CONFIG';$pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','TRANSFER_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $oldRun=$c['sif_relations_source_run']??$c['sif_transfer_run']??$c['run'];
    $run=$c['sif_relations_run']??($oldRun.'-relacions-v1');
    SifDevTransfer::check(MigrationLiveAnalysis::validRun($run)&&MigrationLiveAnalysis::validRun($oldRun)&&$oldRun!==$run,'TRANSFER_RUN');
    SifDevTransfer::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'TRANSFER_SOURCE_MODE');
    $stage='SEALED_INPUT';$base=$parent.'/sif-dev-transfer';$old=$base.'/'.$oldRun;
    foreach([$base,$old] as $path)SifDevTransfer::check(is_dir($path)&&realpath($path)===$path&&!is_link($path)&&(fileperms($path)&0077)===0,'PATH');
    MigrationLiveAnalysis::sourceConfigPrivate($old.'/manifest.json');$input=MigrationPreparation::read($old.'/manifest.json');
    $digest=$input['manifest']??null;unset($input['manifest']);
    SifDevTransfer::check($input['format']===SifDevTransfer::FORMAT&&$input['run']===$oldRun&&$input['approved']===false
        &&($input['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY&&$digest===SifDevTransfer::hash($input)
        &&!isset($input['supplement_of']),'SUPPLEMENT_INPUT');
    $output=$base.'/'.$run;MigrationPreparation::privateDir($output);
    $statePath=$output.'/supplement-state.json';$priorPath=$output.'/prior-index.json';
    $binding=SifDevTransfer::hash([$C::FORMAT,$digest,$run]);$state=is_file($statePath)?MigrationPreparation::read($statePath):null;
    if($state===null){
        // Never reuse a normal transfer directory as supplemental output.
        SifDevTransfer::check(!file_exists($output.'/manifest.json')&&!file_exists($output.'/state.json'),'SUPPLEMENT_OUTPUT_EXISTS');
        $stage='PRIOR_INDEX';$report('IN_PROGRESS');
        $prior=$C::priorIndex($old,$input['pages']);
        SifDevTransfer::check(count($prior)===($input['counts']['factura']['CANDIDATE_REVIEW']??0),'SUPPLEMENT_PRIOR_COUNT');
        MigrationLiveAnalysis::atomic($priorPath,$prior);
        $state=['binding'=>$binding,'cursor'=>0,'total'=>count($input['pages']),'prior_sha'=>hash_file('sha256',$priorPath),
            'pages'=>[],'counts'=>[],'manifest'=>null];MigrationLiveAnalysis::atomic($statePath,$state);
    }else{
        SifDevTransfer::check($state['binding']===$binding&&$state['total']===count($input['pages'])
            &&is_int($state['cursor'])&&$state['cursor']>=0&&$state['cursor']<=$state['total'],'SUPPLEMENT_RESUME');
        $prior=MigrationPreparation::read($priorPath,33554432,$state['prior_sha']);
    }
    if($state['cursor']<$state['total']){
        $stage='READ_ONLY_CONNECTIONS';$report('IN_PROGRESS');[$db,$pins]=MigrationAnalysisDb::open($c);
        $dev=$db['sif_dev'];$gest=$db['gestio'];$web=$db['web_dev'];
        foreach([$dev,$gest,$web] as $d){
            SifDevTransfer::check($d->exec("SET SESSION time_zone='+00:00'")!==false&&$d->query('SELECT @@session.time_zone')->fetchColumn()==='+00:00','TRANSFER_CLOCK');
            if(!$d->inTransaction())SifDevTransfer::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'TRANSFER_READ_ONLY');
        }
        $server=$gest->query('SELECT @@server_uuid')->fetchColumn();$map=MigrationLiveAnalysis::map();$cols=$map['inscripcions']['cols'];
        $pin=SifDevTransfer::hash([$pins['gestio'],$pins['sif_dev'],$pins['web_dev'],$server,$cols,SifDevTransfer::FORMAT,MigrationDocumentPlan::RECORD_POLICY]);
        SifDevTransfer::check($server===$input['source_server']&&$pin===$input['binding'],'SUPPLEMENT_SOURCE_PIN');
        $stage='SCAN';$start=microtime(true);
        while($state['cursor']<$state['total']){
            $p=$input['pages'][$state['cursor']];SifDevTransfer::check(preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1,'TRANSFER_PAGE');
            $page=MigrationPreparation::read($old.'/'.$p['file'],33554432,$p['sha256']);
            SifDevTransfer::check($page['format']===SifDevTransfer::FORMAT&&count($page['entries'])===$p['n'],'TRANSFER_PAGE');
            $targets=array_filter(SifDevPendingReview::targets($page),fn($t)=>in_array($t['status'],['TRANSFER_LINK_EXTRA','TRANSFER_BRIDGE_REVIEW'],true));
            if($targets){
                $ids=array_values(array_unique(array_column($targets,'id')));
                $rows=SifDevTransfer::select($dev,'factura','ID',$ids);
                $missing=array_diff($ids,array_map('intval',array_column($rows,'ID')));
                // A former bridge-only target must never create a new invoice
                // if its DEV claim has been changed since the sealed census.
                $invoiceIds=[];foreach($targets as $t)if($t['kind']==='INVOICE')$invoiceIds[$t['id']]=true;
                $entries=[];
                foreach([false,true] as $canAddInvoice){
                    $subset=array_values(array_filter($rows,fn($r)=>isset($invoiceIds[(int)$r['ID']])===$canAddInvoice));
                    if($subset)array_push($entries,...$C::select(SifDevTransfer::stepInvoices($dev,$gest,$web,$subset,$cols,$pay.'/private/documents',true,true),$prior,$canAddInvoice));
                }
                foreach($missing as $id)$entries[]=['key'=>'DEV_INVOICE:'.$id,'status'=>'SUPPLEMENT_DEV_ROW_ABSENT'];
                $name=sprintf('page-%07d.json',count($state['pages']));
                $idx='index-'.substr($name,5);$compact=[];
                foreach($entries as $e){
                    $k=$e['status'];$state['counts']['factura'][$k]=($state['counts']['factura'][$k]??0)+1;
                    if($k==='CANDIDATE_REVIEW')$compact[]=['key'=>$e['key'],'dev_digest'=>$e['dev_digest'],'source_digest'=>$e['source_digest']];
                }
                MigrationLiveAnalysis::atomic($output.'/'.$name,['format'=>SifDevTransfer::FORMAT,'table'=>'factura','from'=>$page['from'],'after'=>$page['after'],'entries'=>$entries]);
                MigrationLiveAnalysis::atomic($output.'/'.$idx,$compact);
                $state['pages'][]=['file'=>$name,'sha256'=>hash_file('sha256',$output.'/'.$name),'index'=>$idx,'index_sha256'=>hash_file('sha256',$output.'/'.$idx),'n'=>count($entries)];
            }
            $state['cursor']++;MigrationLiveAnalysis::atomic($statePath,$state);
            if(microtime(true)-$start>=min(12,$c['budget_seconds']))break;
        }
    }
    if($state['cursor']===$state['total']){
        $stage='SEAL';
        foreach($state['pages'] as $p){
            SifDevTransfer::check(hash_equals($p['sha256'],hash_file('sha256',$output.'/'.$p['file']))
                &&hash_equals($p['index_sha256'],hash_file('sha256',$output.'/'.$p['index'])),'SUPPLEMENT_OUTPUT_HASH');
        }
        $m=['format'=>SifDevTransfer::FORMAT,'run'=>$run,'binding'=>$binding,'source_server'=>$input['source_server'],
            'record_policy'=>MigrationDocumentPlan::RECORD_POLICY,'supplement_of'=>$digest,'supplement_source_run'=>$oldRun,'pages'=>$state['pages'],'counts'=>$state['counts'],
            'inventory'=>[],'approved'=>false,'source_frozen'=>false];
        $state['manifest']=SifDevTransfer::hash($m);
        MigrationLiveAnalysis::atomic($output.'/manifest.json',$m+['manifest'=>$state['manifest']]);
        MigrationLiveAnalysis::atomic($statePath,$state);$report('FINISHED');$done=true;echo "SIF_DEV_RELATIONS_FINISHED\n";
    }else{$done=true;$report('IN_PROGRESS');echo "SIF_DEV_RELATIONS_IN_PROGRESS\n";}
}catch(Throwable $e){
    $code=SifDevTransfer::reason($e);
    if($active&&$root)try{$report('ERROR',$code);}catch(Throwable){}
    $done=true;error_log('SIF_DEV_RELATIONS '.$code.' '.$stage);echo "SIF_DEV_RELATIONS_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
