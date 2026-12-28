<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\NativeCourseCancellationReservation as Reservation;
use Prisma\Sif\Service\CourseCancellationPendingDecision as Child;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
function ck(bool $b,string $label):void{if(!$b)throw new RuntimeException($label);echo "PASS $label\n";}
$uuid='22222222-2222-4333-8444-555555555555';
$lot='33333333-2222-4333-8444-555555555555';$event='11111111-2222-4333-8444-555555555555';
$request='CANCEL-'.str_repeat('b',32);$actor='operator';$edition='2027:01:ABC';$op='root-1';$child='CUR010-'.hash('sha256',$op.':42');
$d=['mode'=>'INTRA_2008','economic_action'=>'REVIEW','fiscal_action'=>'RECTIFICATION_COMPLETED','administrative_reason'=>'CURS ANUL·LAT',
    'historical_receipts'=>true,'paid'=>5000,'hold'=>5000,'keep'=>0,'refund'=>0,'skip'=>true,'protected_cents'=>0,
    'uuid_original'=>'44444444-2222-4333-8444-555555555555','uuid_rectifying_invoice'=>'55555555-2222-4333-8444-555555555555',
    'parts_hash'=>hash('sha256',json_encode([$lot=>5000],JSON_THROW_ON_ERROR))];
$hash=fn($d)=>hash('sha256',json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));
$m=['event_uuid'=>$event,'edition_id'=>$edition,'actor'=>$actor,'reason'=>'CURS ANUL·LAT','target_state'=>'ANUL·LAT','operation_id'=>$op,
    'children'=>[['enrollment_id'=>42,'original_state'=>'0','child_key'=>$child]]];$m['digest']=hash('sha256',json_encode($m,JSON_THROW_ON_ERROR));
$case=['REQUEST_ID'=>$request,'UUID_CASE'=>$uuid,'STATE'=>'COMPLETED','COMPLETED_AT'=>'2026-12-28 18:01:02','ENROLLMENT_ID'=>42,'ACTOR_ID'=>$actor,'DECISION_HASH'=>$hash($d)];
$result=['reservation_id'=>$uuid,'refund_confirmed'=>false,'communication'=>['status'=>'SUPPRESSED'],
    'academic'=>['uuid_academic_event'=>$event,'legacy_status'=>'CANCELLED','result'=>'SUCCEEDED']];
$c=['manifest'=>$m,'child_key'=>$child,'baixa_request'=>$request,'baixa_decision_hash'=>$case['DECISION_HASH'],'uuid_academic_event'=>$event,
    'case'=>$case,'decision'=>$d,'result'=>$result,'individual_notice_excluded'=>true];
$display=['reference'=>$request,'origin'=>'Baixa','enrollment_ids'=>[42],'course_code'=>'ABC','invoices'=>[],'charges'=>[]];
$row=['case_id'=>$uuid,'origin_key'=>hash('sha256','BAIXA:42:'.$uuid,true),'version'=>'1','state'=>'DECISION_REQUIRED',
    'requested_cents'=>'5000','reserved_cents'=>'5000','confirmed_cents'=>'0','display_json'=>json_encode($display)];
$lots=[['enrollment_id'=>'42','lot_uuid'=>$lot,'reserved_cents'=>'5000']];$initial=['version'=>'1','actor_id'=>$actor,'action_name'=>'decision'];
$build=fn($c,$row,$link=null)=>Reservation::build($c,$event,$edition,42,$actor,$row,$lots,$initial,$link,[]);
$before=$build($c,$row);
ck(Child::historicalFullHold($c,$before['approval']),'historical fully held original certified');
$link=['version'=>'2','actor_id'=>$actor,'allocation_json'=>json_encode(['schema'=>'FAC044_CANCELLATION_LINK_V1','origin'=>hash('sha256',Child::originKey($edition,42,$event)),'proof'=>str_repeat('a',64)])];
$display=$before['approval']['display'];ksort($display);
$linked=array_replace($row,['version'=>'2','display_json'=>json_encode($display)]);
$after=$build($c,$linked,$link);
ck(Binding::digest($before)===Binding::digest($after)&&$after['approval']['case_id']===$uuid,'historical FAC044 origin update reconstructs exact canonical handoff with reordered JSON');
$bad=$c;$bad['decision']['historical_receipts']=false;$bad['case']['DECISION_HASH']=$bad['baixa_decision_hash']=$hash($bad['decision']);
try{$build($bad,$linked,$link);throw new RuntimeException('unverified historical relabel accepted');}catch(DomainException){ck(true,'linked historical display without genuine history rejected');}
