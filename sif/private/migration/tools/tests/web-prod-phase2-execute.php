<?php
declare(strict_types=1);
define('PRISMA_WEB_PROD_PHASE2_EXECUTION_LIBRARY',true);
require_once dirname(__DIR__).'/web-prod-phase2-execute-cron.php';
function wx(bool $ok):void{if(!$ok)throw new RuntimeException('phase2 execution assertion');}
function reject(callable $f,string $code):void{try{$f();wx(false);}catch(DomainException $e){wx($e->getMessage()===$code);}}
$spec=['pk'=>['ID'],'cols'=>['ID','DNI','antibug']];
$src=['ID'=>'15','DNI'=>'12345678Z','antibug'=>'2026-01-01 00:00:00'];
$target=$src+['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null,'PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null];
$h=MigrationInitialSource::digest($src,$spec['cols']);
$item=['key'=>['15'],'status'=>'DOCUMENT_FIELDS_CANDIDATE','source_hash'=>$h,'before'=>['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null],
    'after'=>['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES'],'proof'=>'ORIGINAL_CHECKSUM'];
wx(WebProdPhase2Execution::decide($item,$src,$target,$h,$spec)==='WRITE');
wx(WebProdPhase2Execution::decide($item,$src,array_replace($target,$item['after']),$h,$spec)==='PRESENT');
$bad=$target;$bad['antibug']='changed';reject(fn()=>WebProdPhase2Execution::decide($item,$src,$bad,$h,$spec),'WEB2_ORIGINAL_OR_OWNER_DRIFT');
reject(fn()=>WebProdPhase2Execution::decide($item,$src,$target,str_repeat('0',64),$spec),'WEB2_ORIGINAL_OR_OWNER_DRIFT');
$bad=$target;$bad['PAIS_EMISSOR_DOCUMENT']='FR';reject(fn()=>WebProdPhase2Execution::decide($item,$src,$bad,$h,$spec),'WEB2_TARGET_DOCUMENT_DRIFT');
$bad=$item;$bad['after']['PAIS_DOMICILI']='ES';reject(fn()=>WebProdPhase2Execution::decide($bad,$src,$target,$h,$spec),'WEB2_DOCUMENT_PROOF');
$bad=$item;$bad['status']='DEV_MISSING';wx(WebProdPhase2Execution::decide($bad,$src,$target,$h,$spec)==='EXCLUDED');
$identity=['schema'=>'web','server'=>'12345678-1234-1234-1234-123456789abc','account'=>'reader@example'];
$pp=['prod_pin'=>MigrationInitialSource::hash($identity)];
WebProdPhase2Execution::targetPlanPin($identity,$pp,null);
$writer=array_replace($identity,['account'=>'writer@example']);
WebProdPhase2Execution::targetPlanPin($writer,$pp,$identity);
reject(fn()=>WebProdPhase2Execution::targetPlanPin($writer,$pp,null),'WEB2_PLAN_TARGET_IDENTITY');
reject(fn()=>WebProdPhase2Execution::targetPlanPin(array_replace($writer,['schema'=>'web_prisma']),$pp,$identity),'WEB2_PLAN_TARGET_IDENTITY');
$preview=str_repeat('a',64);
$permit=['plan_sha256'=>WebProdPhase2Execution::PLAN,'preview_sha256'=>$preview,'confirmation'=>'APLICAR WEB DOC_FIELDS '.$preview,
    'writers_stopped'=>true,'sif_quiesced'=>true,'backup_receipt_sha256'=>str_repeat('b',64),'expires_at'=>time()+1000];
WebProdPhase2Execution::permit($permit,$preview);
reject(fn()=>WebProdPhase2Execution::permit(array_replace($permit,['sif_quiesced'=>false]),$preview),'WEB2_PERMIT');
reject(fn()=>WebProdPhase2Execution::permit(array_replace($permit,['expires_at'=>time()-1]),$preview),'WEB2_PERMIT');
reject(fn()=>WebProdPhase2Execution::permit($permit,str_repeat('c',64)),'WEB2_PERMIT');
wx(!WebProdPhase2Execution::done(WebProdPhase2Execution::fresh('test')));
wx(WebProdPhase2Execution::done(['index'=>238,'rows'=>118986,'counts'=>WebProdPhase2Execution::COUNTS,'candidates'=>118137]));
$b=['kind'=>'DOCUMENT_FIELDS_REVIEW','source_page'=>['after'=>[],'end'=>['15'],'n'=>1,'digest'=>str_repeat('f',64)],'rows'=>[$item]];
wx(WebProdPhase2Execution::validatePage($b,['rows'=>1],[])===$b['source_page']);
reject(fn()=>WebProdPhase2Execution::validatePage($b,['rows'=>1],['14']),'WEB2_PAGE');
echo "WEB PROD PHASE2 EXECUTION CONTRACT PASS\n";
