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
                if(!preg_match('/^(INVOICE|BRIDGE|PENDING_ISSUE):[1-9][0-9]{0,17}$/D',$k))continue;
                SifDevTransfer::check(!isset($out[$k])&&MigrationInitialSource::hex($row['source_digest']??null),'SUPPLEMENT_PRIOR_DUPLICATE');
                $out[$k]=$row['source_digest'];
            }
        }
        return $out;
    }
    static function select(array $entries,array $prior,bool $allowNewInvoices=true):array{
        $out=[];$new=[];$parentBlocked=[];
        foreach($entries as $e){
            if($e['status']!=='CANDIDATE_REVIEW')continue;
            if($allowNewInvoices&&$e['entry']['kind']==='INVOICE'&&!isset($prior[$e['key']])){
                // A rectifier is eligible only after its exact historical
                // parent is included in one of the already sealed plans.
                foreach($e['entry']['decision']['rectifies']??[] as $r)if(isset($r['parent_source_digest'])
                    &&($prior['INVOICE:'.$r['invoice']]??null)!==$r['parent_source_digest'])$parentBlocked[$e['key']]=true;
                if(!isset($parentBlocked[$e['key']]))$new[$e['key']]=$e['source_digest'];
            }
        }
        foreach($entries as $e){
            if($e['status']!=='CANDIDATE_REVIEW'){$out[]=$e;continue;}
            $k=$e['key'];$kind=$e['entry']['kind'];$id=$e['entry']['invoice'];
            if(isset($prior[$k])){
                $out[]=['key'=>'PRIOR_'.$k,'status'=>'SUPPLEMENT_PRIOR_SELECTED'];continue;
            }
            if(isset($parentBlocked[$k])){
                $out[]=['key'=>'REVIEW_'.$k,'status'=>'REMAINDER_RECTIFICATION_PARENT_NOT_IN_PRIOR_PLAN',
                    'review'=>['source_id'=>$id,'parent_source_ids'=>array_column($e['entry']['decision']['rectifies'],'invoice')]];continue;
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
$entryScript=realpath($_SERVER['SCRIPT_FILENAME']??'');
$historical=$entryScript===__DIR__.'/sif-dev-historical-links-transfer-cron.php';
$structured=$entryScript===__DIR__.'/sif-dev-structured-transfer-cron.php'||$historical;
$remainder=$entryScript===__DIR__.'/sif-dev-remainder-transfer-cron.php'||$structured;
if($entryScript!==__FILE__&&!$remainder)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/sif-dev-transfer.php';require_once __DIR__.'/sif-dev-pending-review-cron.php';
$C=SifDevRelationsSupplement::class;
$root=null;$state=null;$run=null;$oldRun=null;$priorSupplement=null;$priorRemainder=null;$priorStructured=null;$lock=null;$active=false;$done=false;$stage='BOOT';
$report=static function(string $status,?string $code=null)use(&$root,&$state,&$run,&$oldRun,&$stage,$C,$remainder,$structured,$historical):void{
    MigrationLiveAnalysis::atomic($root.'/report.json',['format'=>$historical?'SIF_DEV_HISTORICAL_LINKS_TRANSFER_V1':($structured?'SIF_DEV_STRUCTURED_TRANSFER_V1':($remainder?'SIF_DEV_REMAINDER_TRANSFER_V1':$C::FORMAT)),'status'=>$status,'go'=>'NO_GO','run'=>$run,
        'previous_run'=>$oldRun,'stage'=>$stage,'code'=>$code,'pages_processed'=>$state['cursor']??0,'pages_total'=>$state['total']??null,
        'counts'=>$state['counts']??[],'manifest'=>$state['manifest']??null,'production_writes'=>0,'approvals'=>0]);
};
register_shutdown_function(static function()use(&$active,&$done,$report):void{
    if($active&&!$done)try{$report('ERROR','UNEXPECTED_EXIT');}catch(Throwable){}
});
try{
    $parent=dirname(__DIR__,2).'/migration-data';MigrationPreparation::privateDir($parent);
    $root=$parent.($historical?'/sif-dev-historical-links-transfer':($structured?'/sif-dev-structured-transfer':($remainder?'/sif-dev-remainder-transfer':'/sif-dev-relations-transfer')));MigrationPreparation::privateDir($root);
    SifDevTransfer::check(!is_link($root.'/lock'),'PATH');$lock=fopen($root.'/lock','c');SifDevTransfer::check(is_resource($lock),'LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_RELATIONS_BUSY\n";exit;}
    $active=true;$report('IN_PROGRESS');
    $stage='CONFIG';$pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','TRANSFER_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $oldRun=$c['sif_relations_source_run']??$c['sif_transfer_run']??$c['run'];
    $secondRun=$c['sif_relations_run']??($oldRun.'-relacions-v1');
    $thirdRun=$c['sif_remainder_run']??($oldRun.'-resta-v1');
    $fourthRun=$c['sif_structured_run']??($oldRun.'-estructurats-v1');
    $run=$historical?($c['sif_historical_links_run']??($oldRun.'-vincles-v1')):($structured?$fourthRun:($remainder?$thirdRun:$secondRun));
    SifDevTransfer::check(MigrationLiveAnalysis::validRun($run)&&MigrationLiveAnalysis::validRun($oldRun)&&$oldRun!==$run,'TRANSFER_RUN');
    SifDevTransfer::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'TRANSFER_SOURCE_MODE');
    $stage='SEALED_INPUT';$base=$parent.'/sif-dev-transfer';$old=$base.'/'.$oldRun;
    foreach([$base,$old] as $path)SifDevTransfer::check(is_dir($path)&&realpath($path)===$path&&!is_link($path)&&(fileperms($path)&0077)===0,'PATH');
    MigrationLiveAnalysis::sourceConfigPrivate($old.'/manifest.json');$input=MigrationPreparation::read($old.'/manifest.json');
    $digest=$input['manifest']??null;unset($input['manifest']);
    SifDevTransfer::check($input['format']===SifDevTransfer::FORMAT&&$input['run']===$oldRun&&$input['approved']===false
        &&($input['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY&&$digest===SifDevTransfer::hash($input)
        &&!isset($input['supplement_of']),'SUPPLEMENT_INPUT');
    if($remainder){
        $stage='PRIOR_SUPPLEMENT';
        SifDevTransfer::check(MigrationLiveAnalysis::validRun($secondRun)&&$secondRun!==$run&&$secondRun!==$oldRun,'REMAINDER_PRIOR_RUN');
        $second=$base.'/'.$secondRun;
        SifDevTransfer::check(is_dir($second)&&realpath($second)===$second&&!is_link($second)&&(fileperms($second)&0077)===0,'PATH');
        MigrationLiveAnalysis::sourceConfigPrivate($second.'/manifest.json');$priorSupplement=MigrationPreparation::read($second.'/manifest.json');
        $secondDigest=$priorSupplement['manifest']??null;unset($priorSupplement['manifest']);
        SifDevTransfer::check(($priorSupplement['format']??null)===SifDevTransfer::FORMAT&&($priorSupplement['run']??null)===$secondRun
            &&($priorSupplement['approved']??null)===false&&($priorSupplement['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY
            &&($priorSupplement['supplement_of']??null)===$digest&&($priorSupplement['supplement_source_run']??null)===$oldRun
            &&$secondDigest===SifDevTransfer::hash($priorSupplement),'REMAINDER_PRIOR_MANIFEST');
    }
    if($structured){
        $stage='PRIOR_REMAINDER';
        SifDevTransfer::check(MigrationLiveAnalysis::validRun($thirdRun)&&!in_array($thirdRun,[$oldRun,$secondRun,$run],true),'STRUCTURED_PRIOR_RUN');
        $third=$base.'/'.$thirdRun;
        SifDevTransfer::check(is_dir($third)&&realpath($third)===$third&&!is_link($third)&&(fileperms($third)&0077)===0,'PATH');
        MigrationLiveAnalysis::sourceConfigPrivate($third.'/manifest.json');$priorRemainder=MigrationPreparation::read($third.'/manifest.json');
        $thirdDigest=$priorRemainder['manifest']??null;unset($priorRemainder['manifest']);
        SifDevTransfer::check(($priorRemainder['format']??null)===SifDevTransfer::FORMAT&&($priorRemainder['run']??null)===$thirdRun
            &&($priorRemainder['approved']??null)===false&&($priorRemainder['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY
            &&($priorRemainder['supplement_of']??null)===$digest&&($priorRemainder['supplement_source_run']??null)===$oldRun
            &&($priorRemainder['supplement_previous']??null)===$secondDigest&&($priorRemainder['supplement_previous_run']??null)===$secondRun
            &&$thirdDigest===SifDevTransfer::hash($priorRemainder),'STRUCTURED_PRIOR_MANIFEST');
    }
    if($historical){
        $stage='PRIOR_STRUCTURED';
        SifDevTransfer::check(MigrationLiveAnalysis::validRun($fourthRun)&&!in_array($fourthRun,[$oldRun,$secondRun,$thirdRun,$run],true),'HISTORICAL_PRIOR_RUN');
        $fourth=$base.'/'.$fourthRun;
        SifDevTransfer::check(is_dir($fourth)&&realpath($fourth)===$fourth&&!is_link($fourth)&&(fileperms($fourth)&0077)===0,'PATH');
        MigrationLiveAnalysis::sourceConfigPrivate($fourth.'/manifest.json');$priorStructured=MigrationPreparation::read($fourth.'/manifest.json');
        $fourthDigest=$priorStructured['manifest']??null;unset($priorStructured['manifest']);
        SifDevTransfer::check(($priorStructured['format']??null)===SifDevTransfer::FORMAT&&($priorStructured['run']??null)===$fourthRun
            &&($priorStructured['approved']??null)===false&&($priorStructured['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY
            &&($priorStructured['supplement_of']??null)===$digest&&($priorStructured['supplement_source_run']??null)===$oldRun
            &&($priorStructured['supplement_previous']??null)===$secondDigest&&($priorStructured['supplement_previous_run']??null)===$secondRun
            &&($priorStructured['supplement_remainder']??null)===$thirdDigest&&($priorStructured['supplement_remainder_run']??null)===$thirdRun
            &&$fourthDigest===SifDevTransfer::hash($priorStructured),'HISTORICAL_PRIOR_MANIFEST');
    }
    $scanPages=$structured?array_map(fn($p)=>[$third,$p,true],$priorRemainder['pages']):array_map(fn($p)=>[$old,$p,false],$input['pages']);
    if($remainder&&!$structured)array_push($scanPages,...array_map(fn($p)=>[$second,$p,true],$priorSupplement['pages']));
    $pending=$historical?($c['sif_pending_issue_cases']??[]):[];
    SifDevTransfer::check(is_array($pending)&&array_is_list($pending)&&count($pending)<=50,'PENDING_ISSUE_CONFIG');
    $pendingIds=[];foreach($pending as $a){
        MigrationPendingIssue::decision($a);
        SifDevTransfer::check(!isset($pendingIds[$a['source_id']]),'PENDING_ISSUE_DUPLICATE');
        $pendingIds[$a['source_id']]=true;
    }
    if($pending)$scanPages[]=null;
    $output=$base.'/'.$run;MigrationPreparation::privateDir($output);
    $statePath=$output.'/supplement-state.json';$priorPath=$output.'/prior-index.json';
    $binding=SifDevTransfer::hash($historical?['SIF_DEV_HISTORICAL_LINKS_TRANSFER_V1',$digest,$run,$secondDigest,$thirdDigest,$fourthDigest]:($structured?['SIF_DEV_STRUCTURED_TRANSFER_V1',$digest,$run,$secondDigest,$thirdDigest]:($remainder?['SIF_DEV_REMAINDER_TRANSFER_V1',$digest,$run,$secondDigest]:[$C::FORMAT,$digest,$run])));
    if($pending)$binding=SifDevTransfer::hash([$binding,MigrationPendingIssue::POLICY,$pending]);
    $state=is_file($statePath)?MigrationPreparation::read($statePath):null;
    if($state===null){
        // Never reuse a normal transfer directory as supplemental output.
        SifDevTransfer::check(!file_exists($output.'/manifest.json')&&!file_exists($output.'/state.json'),'SUPPLEMENT_OUTPUT_EXISTS');
        $stage='PRIOR_INDEX';$report('IN_PROGRESS');
        $prior=$C::priorIndex($old,$input['pages']);
        SifDevTransfer::check(count($prior)===($input['counts']['factura']['CANDIDATE_REVIEW']??0),'SUPPLEMENT_PRIOR_COUNT');
        if($remainder){
            $prior2=$C::priorIndex($second,$priorSupplement['pages']);
            SifDevTransfer::check(count($prior2)===($priorSupplement['counts']['factura']['CANDIDATE_REVIEW']??0),'SUPPLEMENT_PRIOR_COUNT');
            MigrationDocumentPlan::supplementDisjoint($prior,$prior2);$prior+=$prior2;
        }
        if($structured){
            $prior3=$C::priorIndex($third,$priorRemainder['pages']);
            SifDevTransfer::check(count($prior3)===($priorRemainder['counts']['factura']['CANDIDATE_REVIEW']??0),'SUPPLEMENT_PRIOR_COUNT');
            MigrationDocumentPlan::supplementDisjoint($prior,$prior3);$prior+=$prior3;
        }
        if($historical){
            $prior4=$C::priorIndex($fourth,$priorStructured['pages']);
            SifDevTransfer::check(count($prior4)===($priorStructured['counts']['factura']['CANDIDATE_REVIEW']??0),'SUPPLEMENT_PRIOR_COUNT');
            MigrationDocumentPlan::supplementDisjoint($prior,$prior4);$prior+=$prior4;
        }
        MigrationLiveAnalysis::atomic($priorPath,$prior);
        $state=['binding'=>$binding,'cursor'=>0,'total'=>count($scanPages),'prior_sha'=>hash_file('sha256',$priorPath),
            'pages'=>[],'counts'=>[],'manifest'=>null];MigrationLiveAnalysis::atomic($statePath,$state);
    }else{
        SifDevTransfer::check($state['binding']===$binding&&$state['total']===count($scanPages)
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
            if($scanPages[$state['cursor']]===null){
                $entries=[];$compact=[];
                // A sealed pending identity is disjoint both from prior plans
                // and from the historical-link candidates in this same run.
                $selected=$C::priorIndex($output,$state['pages']);
                MigrationDocumentPlan::supplementDisjoint($prior,$selected);
                foreach($pending as $a){
                    $e=MigrationPendingIssue::candidate($dev,$gest,$web,$a,$prior+$selected,$cols);
                    $entries[]=$e;$compact[]=['key'=>$e['key'],'dev_digest'=>$e['dev_digest'],'source_digest'=>$e['source_digest']];
                    $selected[$e['key']]=$e['source_digest'];
                    $state['counts']['factura']['CANDIDATE_REVIEW']=($state['counts']['factura']['CANDIDATE_REVIEW']??0)+1;
                    $state['counts']['selected_kind']['PENDING_ISSUE']=($state['counts']['selected_kind']['PENDING_ISSUE']??0)+1;
                }
                $name=sprintf('page-%07d.json',count($state['pages']));$idx='index-'.substr($name,5);
                MigrationLiveAnalysis::atomic($output.'/'.$name,['format'=>SifDevTransfer::FORMAT,'table'=>'factura','from'=>0,'after'=>0,'entries'=>$entries]);
                MigrationLiveAnalysis::atomic($output.'/'.$idx,$compact);
                $state['pages'][]=['file'=>$name,'sha256'=>hash_file('sha256',$output.'/'.$name),'index'=>$idx,'index_sha256'=>hash_file('sha256',$output.'/'.$idx),'n'=>count($entries)];
                $state['cursor']++;MigrationLiveAnalysis::atomic($statePath,$state);continue;
            }
            [$scanDir,$p,$previous]=$scanPages[$state['cursor']];SifDevTransfer::check(preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1,'TRANSFER_PAGE');
            $page=MigrationPreparation::read($scanDir.'/'.$p['file'],33554432,$p['sha256']);
            SifDevTransfer::check($page['format']===SifDevTransfer::FORMAT&&count($page['entries'])===$p['n'],'TRANSFER_PAGE');
            $statuses=$historical?['TRANSFER_LINK_EXTRA']:($structured?['TRANSFER_RECTIFICATION_METADATA','TRANSFER_BRIDGE_REVIEW']:($remainder&&!$previous
                ?['TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW','TRANSFER_RECTIFICATION_REVIEW','TRANSFER_ORIGINAL_DIFFERS','LEGACY_INVOICE']
                :['TRANSFER_LINK_EXTRA','TRANSFER_BRIDGE_REVIEW']));
            if($previous)$page['entries']=array_values(array_filter($page['entries'],fn($e)=>in_array($e['status'],$statuses,true)
                &&preg_match('/^DEV_(INVOICE|BRIDGE):[1-9][0-9]{0,17}$/D',$e['key'])));
            $targets=array_filter(SifDevPendingReview::targets($page),fn($t)=>in_array($t['status'],$statuses,true));
            if($targets){
                if($remainder)foreach($targets as $t){
                    $key=$t['status'];$state['counts']['target_status'][$key]=($state['counts']['target_status'][$key]??0)+1;
                }
                $ids=array_values(array_unique(array_column($targets,'id')));
                $rows=SifDevTransfer::select($dev,'factura','ID',$ids);
                $missing=array_diff($ids,array_map('intval',array_column($rows,'ID')));
                // A former bridge-only target must never create a new invoice
                // if its DEV claim has been changed since the sealed census.
                $invoiceIds=[];foreach($targets as $t)if($t['kind']==='INVOICE')$invoiceIds[$t['id']]=true;
                $entries=[];
                foreach([false,true] as $canAddInvoice){
                    $subset=array_values(array_filter($rows,fn($r)=>isset($invoiceIds[(int)$r['ID']])===$canAddInvoice));
                    if($subset)array_push($entries,...$C::select(SifDevTransfer::stepInvoices($dev,$gest,$web,$subset,$cols,$pay.'/private/documents',true,true,$remainder,$structured,$historical),$prior,$canAddInvoice));
                }
                foreach($missing as $id)$entries[]=['key'=>'DEV_INVOICE:'.$id,'status'=>'SUPPLEMENT_DEV_ROW_ABSENT'];
                $name=sprintf('page-%07d.json',count($state['pages']));
                $idx='index-'.substr($name,5);$compact=[];
                foreach($entries as $e){
                    $k=$e['status'];$state['counts']['factura'][$k]=($state['counts']['factura'][$k]??0)+1;
                    if($remainder&&isset($e['review'])){
                        foreach($e['review']['rectifications']??[] as $r){
                            $key=$r['detail_kind'].($r['detail_preservable']?'_PRESERVABLE':'_REVIEW');
                            $state['counts']['rectification_details'][$key]=($state['counts']['rectification_details'][$key]??0)+1;
                        }
                        foreach(array_keys($e['review']['original_fields']??[]) as $field)
                            $state['counts']['original_field_differences'][$field]=($state['counts']['original_field_differences'][$field]??0)+1;
                    }
                    if($historical){
                        $lm=$e['entry']['decision']['historical_members']??null;
                        if(is_array($lm))foreach($lm as $x){
                            $key=$x['idpag']===null?'ABSENT':($x['idpag']===$x['current_idpag']?'SAME_POSITIVE':'ORIGINAL_POSITIVE_DIFFERS');
                            $state['counts']['selected_member_idpag'][$key]=($state['counts']['selected_member_idpag'][$key]??0)+1;
                        }
                        foreach($e['review']['different_links']??[] as $l){
                            $v=$l['idpag'];$key=$v===null?'NULL':(in_array($v,[0,'0',''],true)?'ZERO_OR_EMPTY':'NONEMPTY');
                            $key=($l['source_type']==='INSCRIPCIO'?'MEMBER_':'OTHER_').$key;
                            $state['counts']['review_link_idpag'][$key]=($state['counts']['review_link_idpag'][$key]??0)+1;
                        }
                    }
                    if($k==='CANDIDATE_REVIEW'){
                        $compact[]=['key'=>$e['key'],'dev_digest'=>$e['dev_digest'],'source_digest'=>$e['source_digest']];
                        if($remainder){
                            $kind=$e['entry']['kind'];$state['counts']['selected_kind'][$kind]=($state['counts']['selected_kind'][$kind]??0)+1;
                        }
                    }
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
        if($remainder){
            $expected=$structured?array_intersect_key($priorRemainder['counts']['factura'],array_fill_keys($historical?['TRANSFER_LINK_EXTRA']:['TRANSFER_RECTIFICATION_METADATA','TRANSFER_BRIDGE_REVIEW'],true))
                :array_intersect_key($input['counts']['factura'],array_fill_keys(['TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW','TRANSFER_RECTIFICATION_REVIEW','TRANSFER_ORIGINAL_DIFFERS','LEGACY_INVOICE'],true))
                +array_intersect_key($priorSupplement['counts']['factura'],array_fill_keys(['TRANSFER_LINK_EXTRA','TRANSFER_BRIDGE_REVIEW'],true));
            $observed=$state['counts']['target_status']??[];ksort($expected);ksort($observed);
            SifDevTransfer::check($observed===$expected,'REMAINDER_TARGET_COUNT');
        }
        if($pending)SifDevTransfer::check(($state['counts']['selected_kind']['PENDING_ISSUE']??0)===count($pending),'PENDING_ISSUE_COUNT');
        foreach($state['pages'] as $p){
            SifDevTransfer::check(hash_equals($p['sha256'],hash_file('sha256',$output.'/'.$p['file']))
                &&hash_equals($p['index_sha256'],hash_file('sha256',$output.'/'.$p['index'])),'SUPPLEMENT_OUTPUT_HASH');
        }
        $m=['format'=>SifDevTransfer::FORMAT,'run'=>$run,'binding'=>$binding,'source_server'=>$input['source_server'],
            'record_policy'=>MigrationDocumentPlan::RECORD_POLICY,'supplement_of'=>$digest,'supplement_source_run'=>$oldRun,'pages'=>$state['pages'],'counts'=>$state['counts'],
            'inventory'=>[],'approved'=>false,'source_frozen'=>false]
            +($remainder?['supplement_previous'=>$secondDigest,'supplement_previous_run'=>$secondRun]:[])
            +($structured?['supplement_remainder'=>$thirdDigest,'supplement_remainder_run'=>$thirdRun]:[])
            +($historical?['supplement_structured'=>$fourthDigest,'supplement_structured_run'=>$fourthRun]:[]);
        $state['manifest']=SifDevTransfer::hash($m);
        MigrationLiveAnalysis::atomic($output.'/manifest.json',$m+['manifest'=>$state['manifest']]);
        MigrationLiveAnalysis::atomic($statePath,$state);$report('FINISHED');$done=true;echo "SIF_DEV_RELATIONS_FINISHED\n";
    }else{$done=true;$report('IN_PROGRESS');echo "SIF_DEV_RELATIONS_IN_PROGRESS\n";}
}catch(Throwable $e){
    $code=SifDevTransfer::reason($e);
    if($active&&$root)try{$report('ERROR',$code);}catch(Throwable){}
    $done=true;error_log('SIF_DEV_RELATIONS '.$code.' '.$stage);echo "SIF_DEV_RELATIONS_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
