<?php
declare(strict_types=1);
// Pure contracts: no real database, payment, academic or mail effects.
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationOrdinaryFac044 as Owner;
use Prisma\Sif\Service\Cur010NativeEconomics as Native;
use Prisma\Sif\Service\Cur010HmacEconomics as Hmac;
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);echo "PASS $why\n";}
function reject(Closure $f,string $why):void {try {$f();} catch (DomainException) {check(true,$why);return;}throw new RuntimeException($why);}
$m=['edition_id'=>'2027:01:LOGO'];
$r=['ID'=>125,'IDPAG'=>20,'ANY'=>2027,'MES'=>'01','CURS'=>'LOGO','DNI'=>'TEST','state'=>'X','TIPUS_INSC'=>'I',
    'TIPUS_DESC'=>2,'USOC_PAYMENT_MODEL'=>null,'GENERAT'=>0,'OBSERVACIONS'=>'','FACTURA_RELACIONADA'=>'17','PAGAMENT'=>'172.00','gifts'=>0];
$previous=array_replace($r,['ID'=>100,'ANY'=>2026,'MES'=>'10','state'=>'C','PAGAMENT'=>'0.00']);
$one=Owner::scope($m,125,[$r]);
check($one['members']===[125=>['id'=>125,'edition'=>'2027:01:LOGO','idpag'=>20]],'single ordinary scope');
$family=Owner::scope($m,125,[$r,$previous]);
check(array_keys($family['members'])===[100,125]&&$family['editions']===['2026:10:LOGO','2027:01:LOGO'],'historical family sorted across editions');
foreach ([['state'=>'0'],['state'=>'D'],['DNI'=>'OTHER'],['FACTURA_RELACIONADA'=>'18'],['PAGAMENT'=>'1.00'],['TIPUS_INSC'=>'G']] as $change)
    reject(fn()=>Owner::scope($m,125,[$r,array_replace($previous,$change)]),'reject ambiguous predecessor '.json_encode($change));
foreach ([['state'=>'0'],['gifts'=>1],['TIPUS_INSC'=>'G'],['TIPUS_DESC'=>4],['MES'=>'13'],['MES'=>'1x']] as $change)
    reject(fn()=>Owner::scope($m,125,[array_replace($r,$change)]),'reject invalid target '.json_encode($change));
$b=['enrollment_id'=>125,'baixa_request'=>'test','owner'=>'GRUP'];
$a=['decision_hash'=>str_repeat('a',64),'approval_ref'=>'approval'];
$academic=['legacy_status'=>'CANCELLED','moodle_status'=>'REVOKED','recipient_hash'=>str_repeat('b',64)];
$metadata=$a+['binding'=>array_reverse($b,true),'academic'=>array_reverse($academic,true)];
check(Native::academicMetadata($metadata,$b,$a)===$academic,'JSON object key reorder restores canonical proof order');
foreach ([['binding'=>array_replace($b,['enrollment_id'=>'125'])],['binding'=>$b+['extra'=>1]],['approval_ref'=>'different'],
    ['academic'=>array_replace($academic,['recipient_hash'=>'bad'])],['academic'=>array_replace($academic,['legacy_status'=>'OTHER'])]] as $change)
    check(Native::academicMetadata(array_replace($metadata,$change),$b,$a)===null,'reject changed proof '.json_encode($change));
$binding=['baixa_request'=>'B'];
$draft=['course_cancellation'=>$binding,'reason'=>'CURS ANUL·LAT','skip'=>true,'notices'=>['tutor_hash'=>null],'paid'=>17200,'choice'=>'REVIEW'];
check(Hmac::ordinaryCommandBinding($binding,$draft,'fac044',['request_id'=>'B'],'COMPLETE','X'),'FAC044 only completed original child');
check(!Hmac::ordinaryCommandBinding($binding,$draft,'fac044',['request_id'=>'B'],'ACADEMIC','X'),'no FAC044 before complete');
check(!Hmac::ordinaryCommandBinding($binding,$draft,'fac044',['request_id'=>'B'],'COMPLETE','0'),'no FAC044 before WEB cancellation');
$owner=file_get_contents(__DIR__.'/../src/Service/CourseCancellationOrdinaryFac044.php');
check(!str_contains($owner,'SIF_PENDING_REFUNDS_RECONCILE_DEV')&&str_contains($owner,'executeCommittedChild('),'root uses canonical FAC044, no secondary reconciliation flag');
