<?php
declare(strict_types=1);
// Local fixture only; no runtime secrets, PDO, database or production state.
require dirname(__DIR__).'/recover-initial-documents-version-cron.php';
$source=dirname(__DIR__,2).'/lots';
$root=sys_get_temp_dir().'/ivr-'.bin2hex(random_bytes(6));
umask(0077);
function chk(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function reject(callable $fn,string $code):void{
    try{$fn();}catch(DomainException $e){chk($e->getMessage()===$code,'expected '.$code.' but got '.$e->getMessage());return;}
    throw new RuntimeException('expected rejection '.$code);
}
function clean(string $d):void{foreach(scandir($d) as $f)if($f!=='.'&&$f!=='..'){if(is_dir($d.'/'.$f))clean($d.'/'.$f);else unlink($d.'/'.$f);}rmdir($d);}
mkdir($root,0700);
try{
    foreach(['public','private/migration/lots','private/migration/produccio','private/migration/incremental-dev/panell','private/migration-data/state'] as $dir)mkdir($root.'/'.$dir,0700,true);
    $lots=$root.'/private/migration/lots';
    foreach(['model.php','adapters.php','control.php'] as $name)copy($source.'/'.$name,$lots.'/'.$name);
    require $lots.'/control.php';
    file_put_contents($root.'/public/migracio.php','<?php // fixture');
    file_put_contents($root.'/private/migration/incremental-dev/panell/mapa.json','{}');
    $bulk=$root.'/private/migration/produccio/bulk.php';file_put_contents($bulk,'<?php // ORIGINAL');
    $c=['environment'=>'production','scope'=>'INITIAL_DOCUMENTS','run'=>IVR_RUN,'size'=>20,'state'=>$root.'/private/migration-data/state','tables'=>[],'manifests'=>['fixture'],'document_plan'=>'fixture','config'=>['test'=>'fixture'],'interval'=>60,'margin_percent'=>25,'reserve_minutes'=>null];
    $groups=array_fill(0,84,['class'=>'INVOICE','n'=>17]);$groups[]=['class'=>'INVOICE','n'=>2];$groups[]=['class'=>'INVOICE','n'=>40];
    $state=lotInit($c,$groups,lotVersion($c));$state['index']=85;$state['completed']=85;$state['done']=1430;$state['rev']=172;$state['phase']='apply';$state['armed']=true;$state['auto']=false;$state['approval']='old';$state['receipt']='old';$state['until']=time()+1800;$state['stats']=['INVOICE'=>['apply'=>['n'=>85,'seconds'=>14.3]]];
    $plan=$state['plan'];$file=$c['state'].'/'.lotId([$c['environment'],$c['run']]).'.json';lotSave($file,$state);$raw=file_get_contents($file);
    chk(hash_equals(lotVersion($c),lotId(ivrInputs($root,$c))),'exact deployed formula');
    ivrValidateCheckpoint($c,$state,$plan);
    $bad=$state;$bad['done']++;reject(fn()=>ivrValidateCheckpoint($c,$bad,$plan),'CHECKPOINT_COUNTER_MISMATCH');
    $bad=$state;$bad['busy']='write';reject(fn()=>ivrValidateCheckpoint($c,$bad,$plan),'UNCERTAIN_STEP');
    $bad=$state;$bad['groups'][0]['n']++;reject(fn()=>ivrValidateCheckpoint($c,$bad,$plan),'PLAN_INTEGRITY');
    $bad=$state;reject(fn()=>ivrValidateCheckpoint($c,$bad,IVR_PLAN),'WRONG_PLAN');
    // Prove both a missing independent observer and a known historical reader revision.
    $proofIn=ivrInputs($root,$c);$old=$proofIn;
    $rule=ivrReviewed()['document-coordinate-cron.php'];$p=$lots.'/document-coordinate-cron.php';
    $old[0][$p]=$rule['before'][0];$proofIn[0][$p]=$rule['now'][0];
    $q=$lots.'/final-sif-audit.php';$proofIn[0][$q]=ivrReviewed()['final-sif-audit.php']['now'][0];
    $rep=[];$found=ivrProve($proofIn,$lots,lotId($old),$rep);
    chk($found===['document-coordinate-cron.php'=>'CHANGED_INDEPENDENT','final-sif-audit.php'=>'ADDED_INDEPENDENT']||$found===['final-sif-audit.php'=>'ADDED_INDEPENDENT','document-coordinate-cron.php'=>'CHANGED_INDEPENDENT'],'historical proof');
    $proofIn[0][$q]=str_repeat('f',64);$rep=[];chk(ivrProve($proofIn,$lots,lotId($old),$rep)===null,'unknown bytes rejected');
    // The local config is private and independent; never execute/include its contents.
    file_put_contents($lots.'/final-sif-audit.local.php','<?php throw new RuntimeException("MUST NOT LOAD");');
    // Use real reviewed GitHub bytes, not a forged hash.
    copy($source.'/final-sif-audit.php',$lots.'/final-sif-audit.php');
    chk(hash_file('sha256',$lots.'/final-sif-audit.php')===ivrReviewed()['final-sif-audit.php']['now'][0],'reviewed release bytes');
    $newVersion=lotVersion($c);chk($newVersion!==$state['version'],'real drift');
    file_put_contents($bulk,'<?php // CHANGED');$rep=[];reject(function()use($c,$root,&$rep,$plan){ivrRecover($c,$root,$rep,$plan);},'NO_SAFE_MATCH');
    chk(file_get_contents($file)===$raw,'engine change leaves exact state');file_put_contents($bulk,'<?php // ORIGINAL');
    $wrongConfig=$c;$wrongConfig['config']['test']='changed';$rep=[];reject(function()use($wrongConfig,$root,&$rep,$plan){ivrRecover($wrongConfig,$root,$rep,$plan);},'NO_SAFE_MATCH');
    chk(file_get_contents($file)===$raw,'config change leaves exact state');
    $rep=[];ivrRecover($c,$root,$rep,$plan);chk($rep['status']==='RECOVERED','recovery');
    $next=json_decode(file_get_contents($file),true,128,JSON_THROW_ON_ERROR);
    chk($next['version']===$newVersion&&$next['plan']===$plan&&$next['rev']===173,'new version, old plan and fresh revision');
    foreach(['groups','index','offset','after','completed','done','total','batches','stats','busy'] as $field)chk($next[$field]===$state[$field],'preserve '.$field);
    chk($next['phase']==='preview'&&!$next['armed']&&!$next['auto']&&$next['receipt']===null&&$next['until']===0&&!isset($next['approval']),'force fresh authorization and preview');
    chk(file_get_contents($c['state'].'/'.$rep['backup'])===$raw,'exact backup');
    $newRaw=file_get_contents($file);$rep=[];ivrRecover($c,$root,$rep,$plan);
    chk($rep['status']==='ALREADY_COMPATIBLE'&&file_get_contents($file)===$newRaw,'idempotent');
    echo "PASS: exact fingerprint, bounded proof, cursor, fail-closed engine/config/unknown changes, backup, rebind, fresh authorization, idempotence.\n";
}finally{clean($root);}
