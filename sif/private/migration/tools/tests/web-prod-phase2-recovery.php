<?php
declare(strict_types=1);
define('PRISMA_WEB2_RECOVERY_LIBRARY',true);
require_once dirname(__DIR__).'/web-prod-phase2-recovery-cron.php';
function recOk(bool $ok):void{if(!$ok)throw new RuntimeException('recovery assertion');}
function recReject(callable $f,string $code):void{try{$f();recOk(false);}catch(DomainException $e){recOk($e->getMessage()===$code);}}
$spec=['pk'=>['ID'],'cols'=>['ID','DNI','IDPAG','antibug','INSC CURS']];
$src=['ID'=>'125548','DNI'=>'12345678Z','IDPAG'=>'109','antibug'=>'2026-01-01 00:00:00','INSC CURS'=>'yes'];
$target=$src+['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null,'PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null];
$h=MigrationInitialSource::digest($src,$spec['cols']);
$item=['key'=>['125548'],'status'=>'DOCUMENT_FIELDS_CANDIDATE','source_hash'=>$h,'before'=>['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null],'after'=>['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES'],'proof'=>'ORIGINAL_CHECKSUM'];
$bad=$target;$bad['IDPAG']='110';$bad['antibug']='2027-01-01 00:00:00';
recOk(WebProdPhase2Recovery::decision($item,$src,$bad,$h,$spec,true)==='HOLD');
recOk(WebProdPhase2Recovery::decision($item,$src,array_replace($target,$item['after']),$h,$spec,true)==='HOLD');
recReject(fn()=>WebProdPhase2Recovery::decision($item,$src,$bad,$h,$spec,false),'WEB2R_HOLD_IDENTITY');
recReject(fn()=>WebProdPhase2Recovery::decision($item,$src,$bad,str_repeat('0',64),$spec,true),'WEB2R_HOLD_IDENTITY');
$s2=array_replace($src,['ID'=>'125549']);$t2=array_replace($target,['ID'=>'125549','INSC CURS'=>'no']);$h2=MigrationInitialSource::digest($s2,$spec['cols']);
$i2=array_replace($item,['key'=>['125549'],'source_hash'=>$h2]);recOk(WebProdPhase2Recovery::decision($i2,$s2,$t2,$h2,$spec,true)==='HOLD');
$s3=array_replace($src,['ID'=>'125550']);$t3=array_replace($target,['ID'=>'125550']);$h3=MigrationInitialSource::digest($s3,$spec['cols']);
$i3=array_replace($item,['key'=>['125550'],'source_hash'=>$h3]);recOk(WebProdPhase2Recovery::decision($i3,$s3,$t3,$h3,$spec,true)==='WRITE');
$t3['antibug']='2027-01-01 00:00:00';recReject(fn()=>WebProdPhase2Recovery::decision($i3,$s3,$t3,$h3,$spec,true),'WEB2_ORIGINAL_OR_OWNER_DRIFT');
$state=['index'=>238,'rows'=>118986,'counts'=>WebProdPhase2Execution::COUNTS,'candidates'=>118135,'quarantined'=>['125548','125549']];
recOk(WebProdPhase2Recovery::finished($state));recOk(!WebProdPhase2Recovery::finished(array_replace($state,['candidates'=>118137])));
recOk(!WebProdPhase2Recovery::finished(array_replace($state,['quarantined'=>['125548','125550']])));
$preview=str_repeat('a',64);
$permit=['recovery_scope_sha256'=>WebProdPhase2Recovery::scope(),'plan_sha256'=>WebProdPhase2Execution::PLAN,'preview_sha256'=>$preview,'confirmation'=>'APLICAR WEB DOC_FIELDS RECOVERY '.$preview,
    'writers_stopped'=>true,'sif_quiesced'=>true,'backup_receipt_sha256'=>str_repeat('b',64),'expires_at'=>time()+1000];
WebProdPhase2Recovery::permit($permit,$preview);
recReject(fn()=>WebProdPhase2Recovery::permit(array_replace($permit,['recovery_scope_sha256'=>str_repeat('c',64)]),$preview),'WEB2R_PERMIT');
recReject(fn()=>WebProdPhase2Recovery::permit(array_replace($permit,['sif_quiesced'=>false]),$preview),'WEB2R_PERMIT');
recReject(fn()=>WebProdPhase2Recovery::permit(array_replace($permit,['confirmation'=>'APLICAR WEB DOC_FIELDS '.$preview]),$preview),'WEB2R_PERMIT');
echo "WEB2 RECOVERY CONTRACT PASS\n";
