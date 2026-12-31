<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/dev-completion-review-cron.php';
require_once dirname(__DIR__).'/dev-final-apply-cron.php';
function aYes(bool $ok):void{if(!$ok)throw new RuntimeException('apply contract');}
function aReject(callable $f,string $code):void{try{$f();throw new LogicException('not rejected');}catch(DomainException $e){aYes($e->getMessage()===$code);}}
// Test double of the existing canonical engine: proves the workflow invokes
// preview first, then an exact receipt + digest only after explicit approval.
function devBatch(array $engine,bool $apply):array{
    $GLOBALS['applyCalls'][]=$apply;
    if($apply)aYes($engine['apply_digest']===$engine['sha256'].':'.$engine['start'].':'.$engine['limit']&&MigrationDevFinalPreview::hex($engine['receipt']));
    else aYes($engine['apply_digest']===null&&!isset($engine['receipt']));
    $j=$GLOBALS['applyJob'];$r=['ok'=>true,'next'=>2,'results'=>[[1,$j['id'],$apply?'COMMITTED':'CHECKED',$j['kind'],1.0]],'elapsed_ms'=>1.0];
    $file=$GLOBALS['applyReceipts'].'/'.($apply?'apply-'.$engine['sha256'].'-1.json':MigrationDevFullPreview::receiptName($engine['sha256'],1,1));
    file_put_contents($file,json_encode($r,JSON_THROW_ON_ERROR));return $r;
}
$C=MigrationDevFinalApply::class;$root=sys_get_temp_dir().'/dev-apply-'.bin2hex(random_bytes(6));mkdir($root,0700);mkdir($root.'/receipts',0700);
try{
    $plan=['sha256'=>str_repeat('a',64),'jobs'=>2,'rows'=>3];$final=['run'=>'inventari-20261230-01','batch_manifest'=>str_repeat('b',64),'format'=>'DEV_FINAL_BATCH_PROPOSALS_V1','binding'=>str_repeat('c',64),'source_manifest'=>str_repeat('d',64),'rows'=>['inscripcions'=>['ABSENT'=>1,'DIFFERENT'=>2],'factures'=>['ABSENT'=>1,'DIFFERENT'=>1]],'pages'=>[],'dev_only_excluded'=>3];
    $permit=['format'=>$C::PERMIT,'environment'=>'development','run'=>$final['run'],'batch_manifest'=>$final['batch_manifest'],'document_plan'=>$plan['sha256'],'scope'=>$C::SCOPES,'approved_apply'=>true,'web_dev_backup_verified'=>true,'gestio_dev_backup_verified'=>true,'sif_dev_backup_verified'=>true,'dev_write_window_confirmed'=>true,'dev_effect_workers_paused'=>true,'incremental_live_source_acknowledged'=>true,'valid_until'=>gmdate('Y-m-d\TH:i:s\Z',time()+7200)];
    $file=$root.'/permit.json';MigrationDevFinalPreview::save($file,$permit);aYes($C::permit($file,$final,$plan)===$permit);
    foreach(['approved_apply','web_dev_backup_verified','gestio_dev_backup_verified','sif_dev_backup_verified','dev_write_window_confirmed','dev_effect_workers_paused','incremental_live_source_acknowledged'] as $k){MigrationDevFinalPreview::save($file,array_replace($permit,[$k=>false]));aReject(fn()=>$C::permit($file,$final,$plan),'DEV_APPLY_PERMIT_REQUIRED');}
    MigrationDevFinalPreview::save($file,array_replace($permit,['environment'=>'production']));aReject(fn()=>$C::permit($file,$final,$plan),'DEV_APPLY_PERMIT_REQUIRED');
    MigrationDevFinalPreview::save($file,array_replace($permit,['valid_until'=>gmdate('Y-m-d\TH:i:s\Z',time()-1)]));aReject(fn()=>$C::permit($file,$final,$plan),'DEV_APPLY_PERMIT_EXPIRY');
    MigrationDevFinalPreview::save($file,array_replace($permit,['document_plan'=>str_repeat('e',64)]));aReject(fn()=>$C::permit($file,$final,$plan),'DEV_APPLY_PERMIT_REQUIRED');
    $j=['kind'=>'DOC_FIELDS','id'=>str_repeat('f',64),'documents'=>[[],[]]];$GLOBALS['applyJob']=$j;$GLOBALS['applyReceipts']=$root.'/receipts';$GLOBALS['applyCalls']=[];
    $engine=['sha256'=>$plan['sha256'],'start'=>1,'limit'=>1,'apply_digest'=>null];$stage=static function(string $s):void{};
    aReject(fn()=>$C::execute($engine,$plan,[1=>$j],$root.'/receipts',fn()=>throw new DomainException('DENIED'),$stage),'DENIED');aYes($GLOBALS['applyCalls']===[false]);
    $GLOBALS['applyCalls']=[];$rec=$C::execute($engine,$plan,[1=>$j],$root.'/receipts',fn()=>null,$stage);aYes($GLOBALS['applyCalls']===[false,true]);
    $out=$C::initial($final,$plan);$refs=[['document_job'=>['rows'=>2]],['document_job'=>['rows'=>1]]];
    $C::docCheckpoint($out['document'],$refs,$plan,$root.'/receipts');$C::docRecord($out['document'],1,1,2,$rec);$C::docRecord($out['document'],2,1,1,null,'PREVIEW_LIVE_DRIFT');$C::docCheckpoint($out['document'],$refs,$plan,$root.'/receipts');
    aYes($out['document']['confirmed_rows']===2&&$out['document']['blocked_rows']===1&&$out['document']['next_job']===3&&$out['prod_authorized']===false);
    $bad=$out['document'];$bad['next_job']=4;aReject(fn()=>$C::docCheckpoint($bad,$refs,$plan,$root.'/receipts'),'DEV_APPLY_CHECKPOINT');
    $file=$root.'/receipts/apply-'.$plan['sha256'].'-1.json';file_put_contents($file,'tampered');aReject(fn()=>$C::docCheckpoint($out['document'],$refs,$plan,$root.'/receipts'),'DEV_APPLY_RECEIPT_CHANGED');
    $map=['inscripcions'=>['pk'=>['ID'],'cols'=>['ID','IDPAG','FACTURA_RELACIONADA'],'dest'=>'web_dev'],'factures'=>['pk'=>['id'],'cols'=>['id','import'],'dest'=>'gestio_dev']];
    $r=['source_values'=>['ID'=>'1','IDPAG'=>'7','FACTURA_RELACIONADA'=>'2'],'key'=>['1'],'status'=>'ABSENT','dev_hash'=>null,'approved'=>false];$r['source_hash']=MigrationDevCompletion::digest($r['source_values'],$map['inscripcions']);$r['dev_delta']=['route'=>'ROWS_INSERT_REVIEW','values'=>$r['source_values'],'before'=>null,'fields'=>null];
    $divergent=$r;$divergent['status']='DIFFERENT';$divergent['key']=['2'];$divergent['dev_hash']=str_repeat('c',64);$divergent['dev_delta']=['route'=>'ROWS_ADMINISTRATIVE_REVIEW','fields'=>['IDPAG']];
    $match=$r;$match['status']='MATCH';$match['key']=['3'];
    $b=['format'=>$final['format'],'binding'=>$final['binding'],'source_manifest'=>$final['source_manifest'],'table'=>'inscripcions','dev_target'=>'web_dev','approved'=>false,'go'=>'NO_GO','rows'=>[$r,$divergent,$match]];
    $name='batch-0000000.json';$bytes=json_encode($b,JSON_THROW_ON_ERROR);$C::privateBytes($root.'/'.$name,$bytes);$ref=['file'=>$name,'sha256'=>hash('sha256',$bytes),'table'=>'inscripcions','rows'=>3];$review=[];$rows=$C::batch($final,$ref,$root,$map,$review);aYes(count($rows)===1&&$rows[0]['key']===['1']&&count($review)===1&&$review[0]['key']===['2']&&$review[0]['batch_sha256']===$ref['sha256']);
    $x=$rows[0];$y=array_replace($x,['key'=>['2'],'idpag'=>7,'family'=>3]);$z=array_replace($x,['key'=>['3'],'idpag'=>8,'family'=>3]);$w=array_replace($x,['table'=>'factures','key'=>['4'],'idpag'=>0,'family'=>0]);
    $g=$C::groups([$x,$y,$z,$w]);aYes(count($g)===2&&count($g[0])===3&&count($g[1])===1&&$g[1][0]['table']==='factures');aReject(fn()=>$C::groups([$x,$x]),'DEV_ABSENT_DUPLICATE');
    aReject(fn()=>$C::privateBytes($root.'/'.$name,'altered'),'DEV_ABSENT_PRIVATE_HASH');
    aYes($C::absentBlock('PRIOR_WEB_ATTEMPT')&&!$C::absentBlock('ACCESS_DENIED')&&!$C::absentBlock('EXPECTED_ONE'));
    echo "DEV APPLY PERMIT, PREVIEW BEFORE APPLY, CHECKPOINT AND ABSENT GROUP CONTRACT PASS\n";
}finally{foreach(glob($root.'/receipts/*') as $f)unlink($f);rmdir($root.'/receipts');foreach(glob($root.'/*') as $f)unlink($f);rmdir($root);}
