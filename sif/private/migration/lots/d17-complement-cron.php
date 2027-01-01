<?php
declare(strict_types=1);
// PAY-DEV only. Read-only inspection and content-addressed compilation.
// No production writer, no apply, no flags, no alteration of previous plans.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/sif-dev-transfer.php';
require_once __DIR__.'/final-sif-audit.php';
use Prisma\Sif\Service\HistoricalLegacyAliasPolicy as D17;

$parent=dirname(__DIR__,2).'/migration-data';
$root=$parent.'/d17-complement';$lock=null;$dir=null;$stage='BOOT';
$report=['format'=>'D17_COMPLEMENT_V1','status'=>'RUNNING','go'=>'NO_GO','writes'=>0,'cases'=>[],'plan'=>null];
try{
    MigrationPreparation::privateDir($parent);MigrationPreparation::privateDir($root);
    SifDevTransfer::check(!is_link($root.'/lock'),'D17_LOCK');
    $lock=fopen($root.'/lock','c');SifDevTransfer::check(is_resource($lock),'D17_LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "D17_BUSY\n";exit;}
    MigrationLiveAnalysis::atomic($root.'/report.json',$report);
    $stage='CONFIG';$pay=dirname(__DIR__,3);
    require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','D17_DEV_ONLY');
    $config=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($config);
    $c=require $config;MigrationLiveAnalysis::validate($c);
    $run=$c['d17_run']??null;$hashes=$c['d17_prior_plans']??null;$ids=$c['d17_ids']??null;
    SifDevTransfer::check(is_array($ids)&&D17::exactIds($ids),'D17_ID_CATALOG');sort($ids,SORT_NUMERIC);
    SifDevTransfer::check(MigrationLiveAnalysis::validRun($run)&&is_array($hashes)&&array_is_list($hashes)
        &&count($hashes)===6&&count(array_unique($hashes))===6&&!array_filter($hashes,fn($h)=>!MigrationInitialSource::hex($h)),'D17_CONFIG');
    SifDevTransfer::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'D17_SOURCE_MODE');
    $report['run']=$run;$report['prior_plans']=$hashes;
    $dir=$root.'/'.$run;MigrationPreparation::privateDir($dir);
    if(is_file($dir.'/report.json')){
        $saved=MigrationPreparation::read($dir.'/report.json');
        SifDevTransfer::check(($saved['run']??null)===$run&&($saved['prior_plans']??null)===$hashes
            &&in_array($saved['status']??null,['REVIEW_REQUIRED','PREVIEW_SQL_REQUIRED','COMPILED_REQUIRES_PROD_PREFLIGHT'],true),'D17_NEW_RUN_REQUIRED');
        MigrationLiveAnalysis::atomic($root.'/report.json',$saved);
        echo 'D17_'.$saved['status']."\n";exit;
    }
    $plans=$parent.'/document-coordination/plans';
    SifDevTransfer::check(is_dir($plans)&&!is_link($plans)&&realpath($plans)===$plans,'D17_PRIOR_PLANS');
    $stage='READ_ONLY_CONNECTIONS';[$db,$pins]=MigrationAnalysisDb::open($c);
    SifDevTransfer::check(isset($db['sif_dev'],$db['gestio'],$db['web_dev']),'D17_CONNECTIONS');
    $dev=$db['sif_dev'];$gest=$db['gestio'];$web=$db['web_dev'];
    foreach([$dev,$gest,$web] as $d){
        SifDevTransfer::check($d->exec("SET SESSION time_zone='+00:00'")!==false&&$d->query('SELECT @@session.time_zone')->fetchColumn()==='+00:00','D17_CLOCK');
        if(!$d->inTransaction())SifDevTransfer::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'D17_READ_ONLY');
    }
    $server=$gest->query('SELECT @@server_uuid')->fetchColumn();SifDevTransfer::check(SifDevTransfer::uuid($server),'D17_SOURCE_SERVER');
    $stage='PRIOR_PLANS';
    $base=FinalSifAudit::artifact($plans,$hashes[0]);$snapshot=$base['snapshot']??'';
    FinalSifAudit::plans($plans,$hashes,$snapshot,$server);
    $prior=[];$referenced=[];$wanted=array_fill_keys($ids,true);
    foreach($hashes as $h){
        $p=FinalSifAudit::artifact($plans,$h);
        $fp=FinalSifAudit::artifact($plans,$p['fingerprint_index'],67108864);
        SifDevTransfer::check(count($fp)===array_sum($p['counts'])&&!array_filter($fp,fn($v)=>!MigrationInitialSource::hex($v)),'D17_PRIOR_FINGERPRINTS');
        MigrationDocumentPlan::supplementDisjoint($prior,$fp);$prior+=$fp;
        // A prior economic/rectification job can pin a source invoice even if
        // it does not have its own INVOICE/BRIDGE entry in that plan.
        $seen=[];
        foreach($p['manifests'] as $mh){
            $m=FinalSifAudit::artifact($plans,$mh);
            prodInitialDocumentManifest($m,['snapshot'=>$snapshot,'pins'=>['gestio'=>['server'=>$server]]]);
            foreach($m['entries'] as $e){
                $key=MigrationDocumentPlan::key($e);
                SifDevTransfer::check(!isset($seen[$key])&&($fp[$key]??null)===MigrationDocumentPlan::digest($e),'D17_PRIOR_MANIFEST_FINGERPRINT');
                $seen[$key]=true;$a=$e['decision'];
                $refs=array_keys($e['invoice_digests']??[]);
                foreach($a['rectifies']??[] as $x)if(isset($x['invoice']))$refs[]=$x['invoice'];
                foreach(['original','rectifier'] as $field)if(isset($a[$field]))$refs[]=$a[$field];
                foreach($refs as $ref)if(isset($wanted[(int)$ref]))$referenced[(int)$ref][$key]=true;
            }
        }
        SifDevTransfer::check(count($seen)===count($fp),'D17_PRIOR_MANIFEST_COUNT');
    }
    $stage='OBSERVE';$cols=MigrationLiveAnalysis::map()['inscripcions']['cols'];
    $sources=array_column(SifDevTransfer::select($gest,'factures','id',$ids),null,'id');
    $claims=SifDevTransfer::group(SifDevTransfer::select($dev,'historical_invoice_legacy_coverage','SOURCE_ID',$ids),'SOURCE_ID');
    $entries=[];$allReady=true;$allRenamed=true;
    foreach($ids as $id){
        $state=D17::sourceState($id,$sources[$id]['num']??null);
        $case=['id'=>$id,'source_state'=>$state,'status'=>'REVIEW_REQUIRED','candidate_entries'=>0];
        $old=array_values(array_filter(['INVOICE:'.$id,'BRIDGE:'.$id,'PENDING_ISSUE:'.$id],fn($k)=>isset($prior[$k])));
        if(D17::pending($id)){
            $case['status']=$old===['PENDING_ISSUE:'.$id]&&$state==='ORIGINAL'?'PENDING_ISSUE_PRIOR_PLAN':'PENDING_ISSUE_REVIEW';
            if($case['status']!=='PENDING_ISSUE_PRIOR_PLAN')$allReady=false;
        }elseif($old||isset($referenced[$id])){$case['status']='PRIOR_PLAN_OVERLAP';$case['prior_keys']=array_values(array_unique([...$old,...array_keys($referenced[$id]??[])]));$allReady=false;}
        elseif($state===null){$case['status']='SOURCE_NUMBER_REVIEW';$allReady=false;}
        else {
            if($state!=='RENAMED')$allRenamed=false;
            $claim=array_values(array_filter($claims[$id]??[],fn($r)=>$r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'));
            $page=count($claim)===1?SifDevTransfer::select($dev,'factura','UUID_FACTURA',[$claim[0]['UUID_FACTURA']]):[];
            if(count($page)!==1){$case['status']='DEV_CLAIM_REVIEW';$allReady=false;}
            else{
                $target=$page[0]['NUM_VISIBLE']??null;$parts=is_string($target)?D17::components($target):null;
                $source=$sources[$id];
                $collision=$parts===null?[]:SifDevTransfer::read($gest,
                    "SELECT id FROM factures WHERE id<>? AND (num=? OR (tipus='D' AND `any`=? AND ordre=?)) ORDER BY id",[$id,$target,$parts['year'],$parts['seq']]);
                if($parts===null||!D17::target($id,$target)||$collision||(int)$source['any']!==$parts['year']){
                    $case['status']='GESTIO_DESTINATION_REVIEW';$allReady=false;$report['cases'][]=$case;continue;
                }
                $candidates=SifDevTransfer::stepAliasInvoices($dev,$gest,$web,$page,$cols,$pay.'/private/documents');
                $ready=[];$errors=[];
                foreach($candidates as $e){
                    if($e['status']!=='CANDIDATE_REVIEW'){$errors[]=$e['status'];continue;}
                    $entry=SifDevTransfer::recordEntry($e);
                    SifDevTransfer::check($entry['invoice']===$id,'D17_CANDIDATE_SCOPE');
                    $ready[$e['key']]=$entry;
                }
                if($errors||!isset($ready['INVOICE:'.$id])){$case['status']='DEV_GRAPH_REVIEW';$case['reasons']=$errors;$allReady=false;}
                else{$case['status']=$state==='RENAMED'?'READY_RENAMED':'READY_FOR_SQL';$case['candidate_entries']=count($ready);$entries+=$ready;}
            }
        }
        $report['cases'][]=$case;
    }
    $report['sql_eligible']=$allReady;
    $report['prior_execution_verified']=false; // hashes are plans, not proof they ran
    $report['source_renumbered']=$allRenamed&&$allReady;
    if(!$allReady)$report['status']='REVIEW_REQUIRED';
    elseif(!$allRenamed)$report['status']='PREVIEW_SQL_REQUIRED';
    else{
        $stage='COMPILE';$C=MigrationDocumentPlan::class;
        SifDevTransfer::check(count($entries)>=16&&count($entries)<=32,'D17_CANDIDATE_COUNT');
        $C::supplementDisjoint($prior,$entries);
        $out=$dir.'/plans';MigrationPreparation::privateDir($out);
        $proofs=$dir.'/evidencies';MigrationPreparation::privateDir($proofs);
        $save=static function(string $dest,array $value):string{
            $h=hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));$p=$dest.'/'.$h;
            if(is_file($p))FinalSifAudit::artifact($dest,$h);else MigrationLiveAnalysis::atomic($p,$value);
            SifDevTransfer::check(hash_equals($h,hash_file('sha256',$p)),'D17_ARTIFACT');return $h;
        };
        $records=[];foreach($entries as $k=>$e)$records[$k]=$C::recordEvidence($e);
        $proof=$save($proofs,['format'=>$C::RECORD_POLICY,'apply_authorized'=>false,'records'=>$records]);
        $observation=$save($out,['format'=>'D17_OBSERVATION_V1','policy'=>D17::POLICY,'source_server'=>$server,'prior_plans'=>$hashes,'records'=>$records,'cases'=>$report['cases']]);
        $groups=array_fill(0,6,[]);$fingerprints=[];
        foreach($entries as $k=>$entry){
            $entry['decision']['proof']=$proof;$C::recordProof(FinalSifAudit::artifact($proofs,$proof),$C::recordEvidence($entry));
            $groups[$C::stage($entry)][]=$entry;$fingerprints[$k]=$C::digest($entry);
        }
        $mhashes=[];$counts=array_fill(0,6,0);
        foreach($groups as $n=>$group){
            if(!$group)continue;
            $m=['format'=>'GESTIO_INITIAL_DOCUMENTS_V1','source'=>'gestio','environment'=>'production','source_server'=>$server,
                'snapshot'=>$snapshot,'approved'=>true,'review_sha256'=>$proof,'dev_transfer_manifest'=>$observation,'entries'=>$group];
            prodInitialDocumentManifest($m,['snapshot'=>$snapshot,'pins'=>['gestio'=>['server'=>$server]]]);
            $mhashes[]=$save($out,$m);$counts[$n]=count($group);
        }
        $fp=$save($out,$fingerprints);
        $plan=['format'=>$C::FORMAT,'status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT','go'=>'NO_GO','source'=>'gestio','environment'=>'production',
            'source_server'=>$server,'snapshot'=>$snapshot,'dev_final_manifest'=>$base['dev_final_manifest'],'gestio_index'=>$base['gestio_index'],
            'sif_dev_index'=>$observation,'baseline'=>$hashes[0],'fingerprint_index'=>$fp,'manifests'=>$mhashes,'counts'=>$counts,
            'overlap_identical'=>0,'delta'=>$C::delta($prior,$fingerprints)];
        foreach(['supplement_of','supplement_previous','supplement_remainder','supplement_structured','supplement_historical','supplement_aliases_of'] as $i=>$k)$plan[$k]=$hashes[$i];
        $C::validate($plan,$snapshot,$server);
        $sha=$save($out,$plan);
        $report['status']='COMPILED_REQUIRES_PROD_PREFLIGHT';$report['plan']=$sha;$report['counts']=$counts;
        MigrationLiveAnalysis::atomic($dir.'/ftp-files.json',['plan'=>$sha,'snapshot'=>$snapshot,'manifests'=>$mhashes,
            'fingerprint_index'=>$fp,'sif_dev_index'=>$observation,'evidencies'=>[$proof]]);
    }
    $report['updated']=gmdate('c');
    MigrationLiveAnalysis::atomic($dir.'/report.json',$report);MigrationLiveAnalysis::atomic($root.'/report.json',$report);
    echo 'D17_'.$report['status']."\n";
}catch(Throwable $e){
    $reason=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'D17_ERROR';
    $report['status']='ERROR';$report['stage']=$stage;$report['code']=$reason;$report['updated']=gmdate('c');
    try{if(is_dir($root))MigrationLiveAnalysis::atomic($root.'/report.json',$report);}catch(Throwable){}
    error_log('MIGRATION_D17 '.$reason.' '.$stage.' '.basename($e->getFile()).':'.$e->getLine());echo 'D17_ERROR '.$reason."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
