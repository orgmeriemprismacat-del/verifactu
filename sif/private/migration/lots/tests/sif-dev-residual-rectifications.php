<?php
declare(strict_types=1);
// Pure contract only, synthetic identities/digests, no runtime credentials/DB.
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
require_once dirname(__DIR__).'/sif-dev-transfer.php';
require_once dirname(__DIR__).'/sif-dev-residual-rectifications-cron.php';
$C=SifDevResidualRectifications::class;$n=0;
function residualOk(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function residualReject(callable $f,string $reason):void{try{$f();}catch(DomainException $e){residualOk($e->getMessage()===$reason,'wrong reason '.$e->getMessage());return;}throw new RuntimeException('accepted '.$reason);}
$a=str_repeat('a',64);$b=str_repeat('b',64);$c=str_repeat('c',64);
$t=['id'=>10,'parents'=>[3,8],'bridge'=>true];
$i=['key'=>'INVOICE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$c,'dev_digest'=>$a,'entry'=>['kind'=>'INVOICE','invoice'=>10,
    'decision'=>['rectifies'=>[['invoice'=>8,'parent_source_digest'=>$b],['invoice'=>3,'parent_source_digest'=>$a]]]]];
$j=['key'=>'BRIDGE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$c,'dev_digest'=>$b,'entry'=>['kind'=>'BRIDGE','invoice'=>10]];
$prior=['INVOICE:3'=>$a,'INVOICE:8'=>$b];
$r=$C::qualify($t,[$i,$j],$prior);residualOk($r===[$i,$j],'both exact prior parents required and bridge qualified');
$r=$C::qualify($t,[$i,$j],['INVOICE:3'=>$a]);residualOk(count($r)===1&&$r[0]['review']['parents_pending']===[['source_id'=>8,'reason'=>'PARENT_NOT_IN_FIVE_PLANS']],'missing parent blocks invoice and bridge');
$r=$C::qualify($t,[$i,$j],['INVOICE:3'=>$a,'INVOICE:8'=>$a]);residualOk($r[0]['review']['parents_pending'][0]['reason']==='PARENT_SOURCE_DRIFT','digest drift blocks');
$r=$C::qualify($t,[$i,$j],$prior+['INVOICE:10'=>$c]);residualOk($r[0]['status']==='RESIDUAL_ALREADY_SELECTED','no reimport');
$r=$C::qualify($t,[$i,$j],$prior+['BRIDGE:10'=>$c]);residualOk($r===[$i],'no duplicate bridge');
$r=$C::qualify(array_replace($t,['bridge'=>false]),[$i,$j],$prior);residualOk($r===[$i],'no new bridge outside sealed target scope');
$r=$C::qualify($t,[$i,array_replace($j,['source_digest'=>$a])],$prior);residualOk($r[0]===$i&&$r[1]['status']==='RESIDUAL_BRIDGE_NOT_ELIGIBLE','bridge drift stays review');
$r=$C::qualify(array_replace($t,['parents'=>[3]]),[$i,$j],$prior);residualOk($r[0]['status']==='RESIDUAL_PARENT_SET_CHANGED','changed original links blocked');
$r=$C::qualify($t,[['key'=>'DEV_INVOICE:1','status'=>'EXCLUDED_NATIVE_OR_TEST']],$prior);residualOk($r[0]['review']['validation']==='EXCLUDED_NATIVE_OR_TEST','native/test remains excluded');
residualReject(fn()=>$C::qualify($t,[array_replace($i,['key'=>'INVOICE:11'])],$prior),'RESIDUAL_UNEXPECTED_CANDIDATE');
residualReject(fn()=>$C::parents([3,'3']),'RESIDUAL_PARENT_IDS');
residualReject(fn()=>$C::parents([]),'RESIDUAL_PARENT_IDS');
residualReject(fn()=>$C::qualify($t,[$i,$i],$prior),'RESIDUAL_DUPLICATE');
residualOk($C::parents(['8',3])===[3,8],'stable numeric parent identity');
$entry=file_get_contents(dirname(__DIR__).'/sif-dev-residual-rectifications-cron.php');
residualOk(str_contains($entry,'START TRANSACTION READ ONLY')&&str_contains($entry,'TRANSFER_DEV_ONLY'),'only DEV read-only');
residualOk(str_contains($entry,"'approved'=>false")&&str_contains($entry,"'production_writes'=>0")&&str_contains($entry,'RESIDUAL_SEALED_OUTPUT_CHANGED'),'sealed output, no approval or apply');
$original=['kind'=>'INVOICE','invoice'=>8,'source_digest'=>$b,'decision'=>['approved'=>true]];
$fp=['INVOICE:8'=>MigrationDocumentPlan::digest($original)];
$plan=['manifests'=>[$a]];
$loader=fn($sha)=>['entries'=>[$original]];
$extra=$C::originalPlanIndex([$t],['INVOICE:3'=>$a],$plan,$fp,$loader);
residualOk($extra===['INVOICE:8'=>$b]&&$C::qualify($t,[$i,$j],['INVOICE:3'=>$a]+$extra)===[$i,$j],'first coordinated GESTIO-only parent accepted by exact digest');
residualReject(fn()=>$C::originalPlanIndex([$t],[], $plan,['INVOICE:8'=>$c],$loader),'RESIDUAL_COORDINATED_PARENT_PROOF');
residualReject(fn()=>$C::originalPlanIndex([$t],[], $plan,$fp,fn($sha)=>['entries'=>[]]),'RESIDUAL_COORDINATED_PARENT_MISSING');
residualOk($C::originalPlanIndex([$t],$prior,$plan,$fp,fn($sha)=>throw new RuntimeException('unexpected scan'))===[],'skip coordinated scan if parents already verified');
$dir=sys_get_temp_dir().'/residual-pages-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
    $page=['format'=>SifDevTransfer::FORMAT,'entries'=>[
        ['key'=>'REVIEW_INVOICE:10','status'=>$C::TARGET,'review'=>['source_id'=>10,'parent_source_ids'=>[8,3]]],
        ['key'=>'REVIEW_BRIDGE:10','status'=>$C::BRIDGE],
        ['key'=>'REVIEW_BRIDGE:20','status'=>$C::BRIDGE],
        ['key'=>'DEV_INVOICE:5','status'=>'TRANSFER_LINK_EXTRA']]];
    $fn='page-0000000.json';file_put_contents($dir.'/'.$fn,json_encode($page,JSON_THROW_ON_ERROR));$ref=['file'=>$fn,'sha256'=>hash_file('sha256',$dir.'/'.$fn),'n'=>4];
    residualOk($C::targets([$ref],$dir)===['targets'=>[$t],'bridge_count'=>2],'sealed target scope and unrelated bridge excluded');
    residualReject(fn()=>$C::targets([array_replace($ref,['sha256'=>$a])],$dir),'PREPARATION_HASH');
    residualReject(fn()=>$C::targets([$ref,$ref],$dir),'RESIDUAL_TARGET');
}finally{unlink($dir.'/'.$fn);rmdir($dir);}

$R=SifDevResidualOriginalRecovery::class;
$target=['id'=>51664,'parents'=>[51408],'bridge'=>true];
$entry=fn($id,$kind,$digest,$decision)=>['key'=>$kind.':'.$id,'status'=>'CANDIDATE_REVIEW','source_digest'=>$digest,'dev_digest'=>$a,'entry'=>['kind'=>$kind,'invoice'=>$id,'source_digest'=>$digest,'record_policy'=>MigrationDocumentPlan::RECORD_POLICY,'decision'=>$decision]];
$p=$entry(51408,'INVOICE',$a,['type'=>'F1','rectifies'=>[]]);
$r=$entry(51664,'INVOICE',$b,['type'=>'R1','rectifies'=>[['invoice'=>51408,'parent_source_digest'=>$a]]]);
$pb=$entry(51408,'BRIDGE',$a,[]);$rb=$entry(51664,'BRIDGE',$b,[]);
residualOk($R::pair($target,[$p,$pb],[$r,$rb],[])===[$p,$pb,$r,$rb],'complete verified parent and child pair');
residualOk(SifDevTransfer::stage($p['entry'])===0&&SifDevTransfer::stage($r['entry'])===1&&MigrationDocumentPlan::stage($p['entry'])===0&&MigrationDocumentPlan::stage($r['entry'])===1,'F1 stage before rectification in both compilers');
residualOk($R::pair($target,[$p,$pb],[$r,$rb],['INVOICE:51408'=>$a])===[$r,$rb],'original already selected stays untouched');
$x=$R::pair($target,[['key'=>'DEV_INVOICE:1','status'=>'TRANSFER_LINK_EXTRA']],[$r],[]);
residualOk($x[0]['status']==='RECOVERY_PARENT_NOT_ELIGIBLE'&&$x[0]['review']['validation']==='TRANSFER_LINK_EXTRA','original graph rejection stays in review');
$x=$R::pair($target,[$p],[],[]);
residualOk(count($x)===1&&$x[0]['status']==='RESIDUAL_CURRENT_INVOICE_NOT_ELIGIBLE','no new original when child blocked');
$x=$R::pair($target,[$p],[$entry(51664,'INVOICE',$b,['type'=>'R1','rectifies'=>[['invoice'=>51408,'parent_source_digest'=>$b]]])],[]);
residualOk(count($x)===1&&$x[0]['status']==='RESIDUAL_PARENT_NOT_ACCREDITED','parent digest drift cannot be bypassed');
$x=$R::pair($target,[$entry(51408,'INVOICE',$a,['type'=>'R1','rectifies'=>[]])],[$r],[]);
residualOk($x[0]['status']==='RECOVERY_PARENT_NOT_F1','only ordinary F1 can be added in same plan');

// Source selection is an explicit run identifier, never a shortcut around
// the sealed source proof or its exact five-run chain.
$old='sif-synthetic-original-run';
$priorRuns=[$old,$old.'-relacions-v1',$old.'-resta-v1',$old.'-estructurats-v1',$old.'-vincles-v3'];
$recoveryRun=$old.'-rectificatives-originals-v6';
$sourceRun=$old.'-rectificatives-prior-v3';
residualOk($R::sourceRun(null,$old,$priorRuns,$recoveryRun)===$old.'-rectificatives-v2','legacy source preserved');
residualOk($R::sourceRun($sourceRun,$old,$priorRuns,$recoveryRun)===$sourceRun,'explicit new prior-only source');
foreach(['../escape',$old.'-rectificatives-..',$recoveryRun,$old.'-rectificatives-originals-v4',$priorRuns[4],$old.'-other','',15,[]] as $invalid)
    residualReject(fn()=>$R::sourceRun($invalid,$old,$priorRuns,$recoveryRun),'RECOVERY_SOURCE_RUN');
residualReject(fn()=>$R::sourceRun($sourceRun,$old,[...$priorRuns,$sourceRun],$recoveryRun),'RECOVERY_SOURCE_RUN');
$refs=['supplement_historical'=>$a,'supplement_historical_run'=>$priorRuns[4]];
$m=['format'=>SifDevTransfer::FORMAT,'run'=>$sourceRun,'source_server'=>'synthetic',
    'record_policy'=>MigrationDocumentPlan::RECORD_POLICY,'approved'=>false,'residual_original_plan'=>$b,
    'counts'=>['factura'=>['RESIDUAL_PARENT_NOT_ACCREDITED'=>10,'CANDIDATE_REVIEW'=>0],'parent_reasons'=>['PARENT_NOT_IN_FIVE_PLANS'=>10]],
    'pages'=>array_fill(0,10,[])]+$refs;
$seal=fn($v)=>$v+['manifest'=>SifDevTransfer::hash($v)];
$sealed=$seal($m);
residualOk($R::proveSource($sealed,$sourceRun,$refs,'synthetic',$b)===$sealed['manifest'],'new five-run source proven');
residualReject(fn()=>$R::proveSource($sealed,$sourceRun,array_replace($refs,['supplement_historical_run'=>$old.'-vincles-v2']),'synthetic',$b),'RECOVERY_SOURCE_CHAIN');
residualReject(fn()=>$R::proveSource($sealed,$sourceRun,array_replace($refs,['supplement_historical'=>$c]),'synthetic',$b),'RECOVERY_SOURCE_CHAIN');
residualReject(fn()=>$R::proveSource($sealed,$old.'-rectificatives-v2',$refs,'synthetic',$b),'RECOVERY_SOURCE_MANIFEST');
$withCandidates=$m;$withCandidates['counts']['factura']['CANDIDATE_REVIEW']=1;
residualReject(fn()=>$R::proveSource($seal($withCandidates),$sourceRun,$refs,'synthetic',$b),'RECOVERY_SOURCE_MANIFEST');

echo "SIF_DEV_RESIDUAL_RECTIFICATIONS {$n} checks PASS\n";
