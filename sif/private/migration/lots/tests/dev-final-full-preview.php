<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/dev-completion-review-cron.php';
require_once dirname(__DIR__,2).'/incremental-dev/panell/runner.php';
require_once dirname(__DIR__).'/dev-final-full-preview-cron.php';
function fYes(bool $ok):void{if(!$ok)throw new RuntimeException('full preview contract');}
function fReject(callable $f,string $code):void{
    try{$f();throw new LogicException('not rejected');}catch(DomainException $e){fYes($e->getMessage()===$code);}
}
$C=MigrationDevFullPreview::class;
$root=sys_get_temp_dir().'/full-preview-'.bin2hex(random_bytes(6));mkdir($root,0700);mkdir($root.'/evidence',0700);mkdir($root.'/receipts',0700);
try{
    $refs=[];$lines=[];for($i=1;$i<=21;$i++){
        $name=sprintf('batch-%07d.json',$i);$batch=['file'=>$name,'sha256'=>hash('sha256',$name),'table'=>'inscripcions','rows'=>1];
        $doc=['key'=>[(string)$i],'source_hash'=>str_repeat('a',64),'before'=>['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null],'after'=>['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES']];
        $proof=['format'=>'DEV_CHECKSUM_DOCUMENT_FIELDS_V1','rule'=>'DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14','batch'=>$batch,'documents'=>[$doc],'apply_authorized'=>false];
        $bytes=json_encode($proof,JSON_THROW_ON_ERROR);$hash=hash('sha256',$bytes);file_put_contents($root.'/evidence/'.$hash,$bytes);
        $j=['kind'=>'DOC_FIELDS','clock'=>'UTC','documents'=>[$doc],'proof'=>$hash];$j['id']=MigrationDevCompletion::hash($j);
        $bytes=json_encode($j,JSON_THROW_ON_ERROR);$jobName=str_replace('batch-','document-job-',$name);file_put_contents($root.'/'.$jobName,$bytes);
        $refs[]=$batch+['document_job'=>['file'=>$jobName,'sha256'=>hash('sha256',$bytes),'rows'=>1]];$lines[]=$bytes;
    }
    $contents=implode("\n",$lines)."\n";$hash=hash('sha256',$contents);$plan=['sha256'=>$hash,'file'=>'document-plan-'.$hash.'.jsonl','jobs'=>21,'rows'=>21,'status'=>'PREVIEW_AND_PERMIT_REQUIRED','approved_apply'=>false];file_put_contents($root.'/'.$plan['file'],$contents);
    $binding=str_repeat('b',64);$manifest=MigrationDevCompletion::hash([$binding,$refs]);
    $final=['format'=>'DEV_FINAL_BATCH_PROPOSALS_V1','status'=>'FINISHED','go'=>'NO_GO','scope'=>['inscripcions','factures'],'binding'=>$binding,'source_manifest'=>str_repeat('c',64),'batch_manifest'=>$manifest,'pages'=>$refs,'pages_processed'=>21,'pages_total'=>21,'document_plan'=>$plan];
    $sealed=['format'=>$final['format'],'binding'=>$binding,'manifest'=>$manifest,'pages'=>$refs,'approved'=>false,'go'=>'NO_GO'];
    fYes($C::refs($final,$sealed)===[$plan,$refs]);
    $out=$expected=$C::initial('inventari-20261230-01',$plan,$binding);$C::progress($out,$expected,$refs,$root.'/receipts');
    $jobs=$C::range($root,$root.'/evidence',$plan,$refs,1,20);fYes(count($jobs)===20&&array_keys($jobs)===range(1,20));
    $makeResult=static function(array $jobs):array{
        $results=[];foreach($jobs as $i=>$j)$results[]=[$i,$j['id'],'CHECKED','DOC_FIELDS',1.0];
        return ['ok'=>true,'servers'=>['web_dev'=>'w'],'time'=>1,'results'=>$results,'safety'=>str_repeat('d',64),'elapsed_ms'=>20.0,'next'=>array_key_last($jobs)+1];
    };
    $result=$makeResult($jobs);$file=$root.'/receipts/'.$C::receiptName($hash,1,20);file_put_contents($file,json_encode($result,JSON_THROW_ON_ERROR));
    $counts=['rows'=>20,'empty_or_consistent_before'=>19,'already_classified'=>1];
    $wrong=$result;$wrong['results'][0][1]=str_repeat('f',64);fReject(fn()=>$C::record($out,$jobs,$counts,$wrong,$root.'/receipts',1.2),'FULL_PREVIEW_EXECUTOR');
    $C::record($out,$jobs,$counts,$result,$root.'/receipts',1.2);fYes($out['next_job']===21&&$out['jobs_checked']===20&&$out['rows_checked']===20&&$out['already_classified']===1);
    $out=json_decode(json_encode($out,JSON_THROW_ON_ERROR),true);$C::progress($out,$expected,$refs,$root.'/receipts');
    $bad=$out;$bad['next_job']=22;fReject(fn()=>$C::progress($bad,$expected,$refs,$root.'/receipts'),'FULL_PREVIEW_CHECKPOINT');
    $bad=$out;$bad['database_writes']=true;fReject(fn()=>$C::progress($bad,$expected,$refs,$root.'/receipts'),'FULL_PREVIEW_CHECKPOINT');
    file_put_contents($file,'tampered');fReject(fn()=>$C::progress($out,$expected,$refs,$root.'/receipts'),'FULL_PREVIEW_RECEIPT_CHANGED');file_put_contents($file,json_encode($result,JSON_THROW_ON_ERROR));
    $jobs=$C::range($root,$root.'/evidence',$plan,$refs,21,1);fYes(count($jobs)===1&&array_key_first($jobs)===21);
    $result=$makeResult($jobs);$file=$root.'/receipts/'.$C::receiptName($hash,21,1);file_put_contents($file,json_encode($result,JSON_THROW_ON_ERROR));
    $C::record($out,$jobs,['rows'=>1,'empty_or_consistent_before'=>1,'already_classified'=>0],$result,$root.'/receipts',0.2);$C::progress($out,$expected,$refs,$root.'/receipts');
    fYes($out['jobs_checked']===21&&$out['rows_checked']===21&&$out['next_job']===22&&$out['estimated_preview_remaining_seconds']===0.0&&$out['go']==='NO_GO'&&$out['database_writes']===false&&$out['approved_apply']===false);
    $bad=$refs;$bad[20]['document_job']['sha256']=str_repeat('f',64);fReject(fn()=>$C::range($root,$root.'/evidence',$plan,$bad,21,1),'PREPARATION_HASH');
    echo "FULL PREVIEW RANGE, CHECKPOINT AND RECEIPT CONTRACT PASS\n";
}finally{
    foreach(['evidence','receipts'] as $sub){foreach(glob($root.'/'.$sub.'/*') as $f)unlink($f);rmdir($root.'/'.$sub);}foreach(glob($root.'/*') as $f)unlink($f);rmdir($root);
}
