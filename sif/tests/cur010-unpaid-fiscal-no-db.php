<?php
declare(strict_types=1);
// Pure contract: no SQL, fiscal creation, approval publishing or refunds.
require_once __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationPendingDecision as Pending;
use Prisma\Sif\Service\Fac044MassCancellationRectification as Fiscal;
use Prisma\Sif\Service\NativeCourseCancellationProjectionOwner as Owner;

function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);echo "PASS $why\n";}
$original='3f6b6aed-ba97-4f52-abf0-40186b29160d';$rect='4f6b6aed-ba97-4f52-abf0-40186b29160d';
$event='5f6b6aed-ba97-4f52-abf0-40186b29160d';$uuid='6f6b6aed-ba97-4f52-abf0-40186b29160d';
$d=['mode'=>'INTRA_2008','economic_action'=>'NO_PAYMENT','fiscal_action'=>'RECTIFICATION_COMPLETED',
    'paid'=>0,'keep'=>0,'refund'=>0,'hold'=>0,'obligation_disposition'=>'UNCHANGED','price_cents'=>16000,
    'uuid_original'=>$original,'uuid_rectifying_invoice'=>$rect,'classification_event_uuid'=>$event,
    'administrative_reason'=>'CURS ANUL·LAT'];
$r=['reservation_id'=>null,'refund_confirmed'=>false,'academic'=>['result'=>'SUCCEEDED','legacy_status'=>'CANCELLED','uuid_academic_event'=>$uuid]];
check(Pending::unpaidFiscalDecision($d,$r),'zero-money full rectification recognized');
foreach (['paid'=>1,'hold'=>1,'keep'=>1,'refund'=>1,'uuid_rectifying_invoice'=>null,'classification_event_uuid'=>null,'fiscal_action'=>'NO_FISCAL_EFFECT'] as $field=>$value)
    check(!Pending::unpaidFiscalDecision(array_replace($d,[$field=>$value]),$r),'reject changed '.$field);
check(!Pending::unpaidFiscalDecision($d,array_replace($r,['reservation_id'=>$uuid])),'no reservation may exist');
check(!Pending::unpaidFiscalDecision($d,array_replace($r,['refund_confirmed'=>true])),'no confirmed refund');
$request='CANCEL-'.str_repeat('a',32);
$proposal=Fiscal::correctionRequest($request,$original,16000);
check($proposal['details']['correction']['amount']==='-160.00'&&$proposal['details']['invoice_type']==='R1','existing UC074 full correction contract');
check($proposal===Fiscal::correctionRequest($request,$original,16000),'same fiscal idempotency key');
$op=str_repeat('b',32);$child='CUR010-'.hash('sha256',$op.':123');
$m=['operation_id'=>$op,'event_uuid'=>$event,'edition_id'=>'2027:01:LOGO','actor'=>'operator','reason'=>'CURS ANUL·LAT',
    'target_state'=>'ANUL·LAT','children'=>[['enrollment_id'=>123,'original_state'=>'0','child_key'=>$child]]];
$m['digest']=hash('sha256',json_encode($m,JSON_THROW_ON_ERROR));
$hash=hash('sha256',json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));
$c=['REQUEST_ID'=>$request,'ENROLLMENT_ID'=>123,'ACTOR_ID'=>'operator','STATE'=>'COMPLETED','UUID_CASE'=>$uuid,
    'DECISION_HASH'=>$hash,'COMPLETED_AT'=>'2026-12-28 19:00:00'];
$committed=['manifest'=>$m,'child_key'=>$child,'baixa_request'=>$request,'baixa_decision_hash'=>$hash,
    'uuid_academic_event'=>$uuid,'case'=>$c,'decision'=>$d,'result'=>$r,'individual_notice_excluded'=>true];
$a=Owner::unpaidFiscalHandoff($committed,$event,$m['edition_id'],123,'operator')['approval'];
check($a['released_cents']===0&&$a['lots']===[]&&$a['grants']===[]&&$a['fiscal_status']==='NOT_REQUIRED',
    'committed rectification does not manufacture refund case');
$provider=file_get_contents(__DIR__.'/../src/Service/NativeCourseCancellationProjectionOwner.php');
check(str_contains($provider,'lockedIndividual($web,$enrollment,true)')&&str_contains($provider,'lockedIndividual($web,$id,true)'),'historical change accepted only via original identity validator');
check(substr_count($provider,'assertUnpaidFiscalCurrent')===1,'provider performs live fiscal check');
check(str_contains(file_get_contents(__DIR__.'/../src/Service/CourseCancellationPendingDecision.php'),'self::assertUnpaidFiscalCurrent($this->db,$web,$source,$committed)'),'receiver independently checks fiscal evidence');
