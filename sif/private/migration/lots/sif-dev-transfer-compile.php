<?php
declare(strict_types=1);
// CLI only. Converts a specifically reviewed, sealed DEV graph to compatible
// original-source manifests for the already gated production executor.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/sif-dev-transfer.php';
$lock=null;$active=false;$dir=null;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','TRANSFER_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $run=$c['sif_transfer_run']??$c['run'];SifDevTransfer::check(MigrationLiveAnalysis::validRun($run),'TRANSFER_RUN');
    $parent=dirname(__DIR__,2).'/migration-data';$dir=$parent.'/sif-dev-transfer/'.$run;
    foreach([$parent,$parent.'/sif-dev-transfer',$dir] as $p)SifDevTransfer::check(is_dir($p)&&realpath($p)===$p&&!is_link($p)&&(fileperms($p)&0077)===0,'PATH');
    SifDevTransfer::check(!is_link($dir.'/compile.lock'),'PATH');$lock=fopen($dir.'/compile.lock','c');
    SifDevTransfer::check(is_resource($lock),'LOCK');if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_TRANSFER_COMPILE_BUSY\n";exit;}
    $active=true;
    MigrationLiveAnalysis::atomic($dir.'/compile-status.json',['status'=>'IN_PROGRESS','go'=>'NO_GO']);$manifest=MigrationPreparation::read($dir.'/manifest.json');$digest=$manifest['manifest']??null;unset($manifest['manifest']);
    SifDevTransfer::check($manifest['format']===SifDevTransfer::FORMAT&&$manifest['run']===$run&&$manifest['approved']===false
        &&$digest===SifDevTransfer::hash($manifest),'TRANSFER_MANIFEST');
    $records=($manifest['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY;
    SifDevTransfer::check(!isset($manifest['record_policy'])||$records,'TRANSFER_RECORD_POLICY');
    $supplement=isset($manifest['supplement_of']);
    if($supplement)SifDevTransfer::check($records&&MigrationInitialSource::hex($manifest['supplement_of'])
        &&MigrationLiveAnalysis::validRun($manifest['supplement_source_run']??null),'TRANSFER_SUPPLEMENT');
    $remainder=isset($manifest['supplement_previous']);
    if($remainder)SifDevTransfer::check($supplement&&MigrationInitialSource::hex($manifest['supplement_previous'])
        &&MigrationLiveAnalysis::validRun($manifest['supplement_previous_run']??null),'TRANSFER_REMAINDER');
    $structured=isset($manifest['supplement_remainder']);
    if($structured)SifDevTransfer::check($remainder&&MigrationInitialSource::hex($manifest['supplement_remainder'])
        &&MigrationLiveAnalysis::validRun($manifest['supplement_remainder_run']??null),'TRANSFER_STRUCTURED');
    $historical=isset($manifest['supplement_structured']);
    if($historical)SifDevTransfer::check($structured&&MigrationInitialSource::hex($manifest['supplement_structured'])
        &&MigrationLiveAnalysis::validRun($manifest['supplement_structured_run']??null),'TRANSFER_HISTORICAL_LINKS');
    $residual=isset($manifest['supplement_historical']);
    if($residual)SifDevTransfer::check($historical&&MigrationInitialSource::hex($manifest['supplement_historical'])
        &&MigrationLiveAnalysis::validRun($manifest['supplement_historical_run']??null)
        &&MigrationInitialSource::hex($manifest['residual_original_plan']??null),'TRANSFER_RESIDUAL_RECTIFICATIONS');
    if($records){
        $gRun=$c['initial_run']??$c['run'];
        SifDevTransfer::check(MigrationLiveAnalysis::validRun($gRun),'INITIAL_RUN');
        $gDir=$parent.'/initial-source/'.$gRun;
        foreach([$parent.'/initial-source',$gDir,$gDir.'/compiled'] as $p)
            SifDevTransfer::check(is_dir($p)&&realpath($p)===$p&&!is_link($p)&&(fileperms($p)&0077)===0,'PATH');
        $status=MigrationPreparation::read($gDir.'/compile-status.json');
        SifDevTransfer::check(($status['status']??null)==='FINISHED'&&($status['go']??null)==='NO_GO'
            &&MigrationInitialSource::hex($status['index_sha256']??null),'TRANSFER_GESTIO_INDEX_REQUIRED');
        $index=MigrationPreparation::read($gDir.'/compiled/index.json',16777216,$status['index_sha256']);
        SifDevTransfer::check(($index['source_server']??null)===$manifest['source_server']
            &&($index['status']??null)==='COMPILED_REQUIRES_PROD_PREFLIGHT'&&MigrationInitialSource::hex($index['snapshot']??null)
            &&(!isset($c['document_snapshot'])||$c['document_snapshot']===$index['snapshot']),'TRANSFER_RECORD_SNAPSHOT');
        $info=['snapshot'=>$index['snapshot'],'review_sha256'=>SifDevTransfer::hash([MigrationDocumentPlan::RECORD_POLICY,$digest,$status['index_sha256']])];
        $review=[];MigrationPreparation::privateDir($parent.'/evidencies');
    }else{
        $ip=$dir.'/review-info.json';$rp=$dir.'/reviewed.jsonl';
        MigrationLiveAnalysis::sourceConfigPrivate($ip);MigrationLiveAnalysis::sourceConfigPrivate($rp);
        $info=MigrationPreparation::read($ip,16384);
        SifDevTransfer::check(($info['format']??null)===SifDevTransfer::FORMAT&&($info['reviewed']??null)===true
            &&($info['manifest']??null)===$digest&&MigrationInitialSource::hex($info['snapshot']??null)
            &&MigrationInitialSource::hex($info['review_sha256']??null)&&hash_equals($info['review_sha256'],hash_file('sha256',$rp)),'TRANSFER_REVIEW_REQUIRED');
        // A previous run's approvals can be reused ONLY by exact source and
        // graph fingerprints. Rebinding the review-info is an operator decision.
        $review=[];$fh=fopen($rp,'rb');SifDevTransfer::check(is_resource($fh),'TRANSFER_REVIEW_REQUIRED');
        try{
            while(($line=fgets($fh,16384))!==false){
                SifDevTransfer::check(str_ends_with($line,"\n"),'TRANSFER_REVIEW_LINE');
                $a=json_decode($line,true,32,JSON_THROW_ON_ERROR);$k=$a['key']??null;
                SifDevTransfer::check(is_string($k)&&strlen($k)<=120&&!isset($review[$k])&&count($review)<200000,'TRANSFER_REVIEW_KEY');
                $review[$k]=$a;
            }
            SifDevTransfer::check(feof($fh),'TRANSFER_REVIEW_LINE');
        }finally{fclose($fh);}
    }
    $root=$dir.'/compiled';MigrationPreparation::privateDir($root);
    $compileId=SifDevTransfer::hash([$digest,$info['snapshot'],$info['review_sha256']]);
    $output=$root.'/'.$compileId;MigrationPreparation::privateDir($output);
    $statePath=$output.'/state.json';
    $state=is_file($statePath)?MigrationPreparation::read($statePath,33554432):[
        'binding'=>$compileId,'stage'=>0,'page'=>0,'hashes'=>[],'seen'=>[],'proofs'=>[],'counts'=>[0,0,0,0,0]];
    SifDevTransfer::check($state['binding']===$compileId,'TRANSFER_COMPILE_RESUME');
    $start=microtime(true);
    do{
        $stage=$state['stage'];if($stage===5)break;
        if($state['page']>=count($manifest['pages'])){
            $state['stage']++;$state['page']=0;MigrationLiveAnalysis::atomic($statePath,$state);continue;
        }
        $p=$manifest['pages'][$state['page']];
        SifDevTransfer::check(preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1,'TRANSFER_PAGE');
        $page=MigrationPreparation::read($dir.'/'.$p['file'],33554432,$p['sha256']);
        SifDevTransfer::check($page['format']===SifDevTransfer::FORMAT&&count($page['entries'])===$p['n'],'TRANSFER_PAGE');
        $entryBuffer=[];
        foreach($page['entries'] as $candidate){
            $k=$candidate['key'];if($candidate['status']!=='CANDIDATE_REVIEW'||SifDevTransfer::stage($candidate['entry'])!==$stage)continue;
            if($records?($page['table']!=='factura'||($candidate['entry']['record_policy']??null)!==MigrationDocumentPlan::RECORD_POLICY):!isset($review[$k]))continue;
            SifDevTransfer::check(!isset($state['seen'][$k]),'TRANSFER_DUPLICATE_CANDIDATE');
            $e=$records?SifDevTransfer::recordEntry($candidate):SifDevTransfer::approve($candidate,$review[$k],$parent.'/evidencies');$state['seen'][$k]=true;
            if($e['kind']==='EVENT'){
                SifDevTransfer::check(!isset($state['proofs'][$e['decision']['proof']]),'TRANSFER_PAYMENT_PROOF_REUSED');$state['proofs'][$e['decision']['proof']]=true;
            }
            if($e['kind']==='PENDING_ISSUE'){
                SifDevTransfer::check($historical&&!$residual&&$records,'PENDING_ISSUE_SCOPE');
                $state['pending_count']=($state['pending_count']??0)+1;
            }
            $entryBuffer[]=$e;$state['counts'][$stage]++;
        }
        // Per-page outputs are deterministic. Crash before checkpoint leaves
        // only orphan bundles, not a published index or a partially advanced cursor.
        foreach(array_chunk($entryBuffer,100) as $entries){
            if($records){
                $proof=['format'=>MigrationDocumentPlan::RECORD_POLICY,'apply_authorized'=>false,'records'=>[]];
                foreach($entries as $e){
                    $r=MigrationDocumentPlan::recordEvidence($e);$proof['records'][$r['key']]=$r;
                }
                $sha=hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR));$path=$parent.'/evidencies/'.$sha;
                if(!is_file($path))MigrationLiveAnalysis::atomic($path,$proof);
                MigrationLiveAnalysis::sourceConfigPrivate($path);
                SifDevTransfer::check(hash_equals($sha,hash_file('sha256',$path)),'TRANSFER_RECORD_PROOF_BYTES');
                foreach($entries as &$e)$e['decision']['proof']=$sha;unset($e);
            }
            $m=['format'=>'GESTIO_INITIAL_DOCUMENTS_V1','source'=>'gestio','source_server'=>$manifest['source_server'],
                'environment'=>'production','snapshot'=>$info['snapshot'],'approved'=>true,'review_sha256'=>$info['review_sha256'],
                'dev_transfer_manifest'=>$digest,'entries'=>$entries];
            $hash=hash('sha256',json_encode($m,JSON_THROW_ON_ERROR));MigrationLiveAnalysis::atomic($output.'/'.$hash,$m);
            SifDevTransfer::check(hash_equals($hash,hash_file('sha256',$output.'/'.$hash)),'TRANSFER_OUTPUT_HASH');$state['hashes'][]=$hash;
        }
        $state['page']++;MigrationLiveAnalysis::atomic($statePath,$state);
        MigrationLiveAnalysis::atomic($dir.'/compile-status.json',['status'=>'IN_PROGRESS','go'=>'NO_GO','binding'=>$compileId,'stage'=>$state['stage'],'page'=>$state['page'],'approved_candidates'=>count($state['seen'])]);
    }while(microtime(true)-$start<$c['budget_seconds']);
    if($state['stage']!==5){echo "SIF_DEV_TRANSFER_COMPILE_IN_PROGRESS\n";exit;}
    if($records){
        SifDevTransfer::check(count($state['seen'])===($manifest['counts']['factura']['CANDIDATE_REVIEW']??0)
            &&array_sum($state['counts'])===count($state['seen'])&&count($state['seen'])>0
            &&hash_equals($status['index_sha256'],hash_file('sha256',$gDir.'/compiled/index.json')),'TRANSFER_RECORD_UNMATCHED');
    }else SifDevTransfer::check(count($state['seen'])===count($review)&&hash_equals($info['review_sha256'],hash_file('sha256',$rp)),'TRANSFER_REVIEW_UNMATCHED');
    // Seal all output byte hashes before publishing. The consumer additionally
    // verifies them again using the existing prodEvidence() gate.
    foreach($state['hashes'] as $h)SifDevTransfer::check(hash_equals($h,hash_file('sha256',$output.'/'.$h)),'TRANSFER_OUTPUT_HASH');
    $counts=$state['counts'];
    MigrationLiveAnalysis::atomic($output.'/index.json',['format'=>SifDevTransfer::FORMAT,'status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT',
        'go'=>'NO_GO','manifest'=>$digest,'snapshot'=>$info['snapshot'],'source_server'=>$manifest['source_server'],
        'review_sha256'=>$info['review_sha256'],'manifests'=>$state['hashes'],
        'counts'=>['F1'=>$counts[0],'RECTIFICATION'=>$counts[1],'BRIDGE'=>$counts[2],'CHARGE'=>$counts[3],'OTHER'=>$counts[4]-($state['pending_count']??0)]+(isset($state['pending_count'])?['PENDING_ISSUE'=>$state['pending_count']]:[]),
        'approved'=>count($state['seen']),'candidate_counts'=>$manifest['counts']]+($records?['record_policy'=>MigrationDocumentPlan::RECORD_POLICY]:[])
        +($supplement?['supplement_of'=>$manifest['supplement_of'],'supplement_source_run'=>$manifest['supplement_source_run']]:[])
        +($remainder?['supplement_previous'=>$manifest['supplement_previous'],'supplement_previous_run'=>$manifest['supplement_previous_run']]:[])
        +($structured?['supplement_remainder'=>$manifest['supplement_remainder'],'supplement_remainder_run'=>$manifest['supplement_remainder_run']]:[])
        +($historical?['supplement_structured'=>$manifest['supplement_structured'],'supplement_structured_run'=>$manifest['supplement_structured_run']]:[])
        +($residual?['supplement_historical'=>$manifest['supplement_historical'],'supplement_historical_run'=>$manifest['supplement_historical_run'],'residual_original_plan'=>$manifest['residual_original_plan']]:[]));
    MigrationLiveAnalysis::atomic($dir.'/compile-status.json',['status'=>'FINISHED','go'=>'NO_GO','binding'=>$compileId,'approved_candidates'=>count($state['seen']),
        'index_sha256'=>hash_file('sha256',$output.'/index.json')]);
    echo "SIF_DEV_TRANSFER_COMPILED\n";
}catch(Throwable $e){
    $why=SifDevTransfer::reason($e);
    if($active&&$dir)try{MigrationLiveAnalysis::atomic($dir.'/compile-status.json',['status'=>'ERROR','code'=>$why,'go'=>'NO_GO']);}catch(Throwable){}
    error_log('MIGRATION_SIF_DEV_TRANSFER_COMPILE '.$why);echo 'SIF_DEV_TRANSFER_COMPILE_ERROR '.$why."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
