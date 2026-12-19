<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeCollectionEvidence as Evidence;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as AcademicClosure;
require dirname(__DIR__).'/src/autoload.php';

$event='11111111-1111-4111-8111-111111111111';
$operation='22222222-2222-4222-8222-222222222222';
$movement='33333333-3333-4333-8333-333333333333';
$source='44444444-4444-4444-8444-444444444444';
$target='55555555-5555-4555-8555-555555555555';
$sealId='66666666-6666-4666-8666-666666666666';
$ack1='77777777-7777-4777-8777-777777777777';
$ack2='88888888-8888-4888-8888-888888888888';
$charge='99999999-9999-4999-8999-999999999999';
$key='cc2007:'.str_repeat('a',48);$digest=str_repeat('b',64);$sealHash=str_repeat('c',64);
$e=['UUID_EVENT'=>$event,'SOURCE_ENROLLMENT_ID'=>11,'TARGET_ENROLLMENT_ID'=>12,'ACTOR_ID'=>'secretaria',
    'STATUS'=>'COMMUNICATION_PENDING','IDEMPOTENCY_KEY'=>$key,'PREVIEW_FINGERPRINT'=>$digest,
    'FISCAL_ACTION'=>'NONE','ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS',
    'DECISION_JSON'=>json_encode(['mode'=>'TRANSITIONAL_2007','approval_sha256'=>$digest,'target_enrollment_id'=>12,
        'uuid_operation'=>$operation,'fiscal_action'=>'NONE'],JSON_THROW_ON_ERROR)];
$seal=['sha256'=>$sealHash,'event_uuid'=>$sealId,'manifest'=>[
    'decision_event_uuid'=>$event,'decision_sha256'=>$digest,'movement_uuids'=>[$movement],
    'payload'=>['uuid_operation'=>$operation,'idempotency_key'=>$key],
    'proposal'=>['manifest'=>['source_enrollment_id'=>11,'target_enrollment_id'=>12,'operation_key'=>$key,
        'source_invoice'=>$source,'destination_invoice'=>$target,'amount_cents'=>8000]]]];
$batch=['manifest_sha256'=>$sealHash,'audit_event_uuid'=>$sealId,'movement_uuids'=>[$movement]];
$plan=Projection::plan('TRANSFER',[['movement_uuid'=>$movement,'origin'=>11,'destination'=>12,'cents'=>8000]],
    [11=>['idpag'=>101,'before_cents'=>8000],12=>['idpag'=>102,'before_cents'=>0]]);
$journal=['plan'=>$plan,'acknowledged'=>true,'ack_events'=>[11=>$ack1,12=>$ack2]];
$economic=['approval_sha256'=>$digest,'projection_operation'=>$plan['operation'],'projection_sha256'=>$plan['sha256'],
    'ack_events'=>$journal['ack_events']];
$academic=['approval_sha256'=>$digest,'target_enrollment_id'=>12,
    'economic_checkpoint_sha256'=>AcademicClosure::digest($economic),'web_closure_sha256'=>str_repeat('d',64),
    'moodle_ack_sha256'=>str_repeat('e',64)];
$phase=static fn(string $name,string $result,array $details):array=>['PHASE'=>$name,'RESULT'=>$result,
    'ACTOR_ID'=>'secretaria','DETAILS_JSON'=>json_encode($details,JSON_THROW_ON_ERROR)];
$phases=[$phase('CONFIRMATION','SUCCEEDED',['approval_sha256'=>$digest]),
    $phase('EVENT','COMMITTED',['target_enrollment_id'=>12]),$phase('ECONOMIC','ACKNOWLEDGED',$economic),
    $phase('ACADEMIC','COMPLETED',$academic)];
$r=['UUID_MOVEMENT'=>$movement,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','ID_INSC_ORIGEN'=>11,'ID_INSC_DESTI'=>12,
    'IMPORT'=>'80.00','SOURCE_UUID_FACTURA'=>$source,'DESTINATION_UUID_FACTURA'=>$target];
$rows=[$r];$n=0;
$check=static function(bool $ok)use(&$n):void{if(!$ok)throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(callable $fn)use($check):void{try{$fn();}catch(DomainException){$check(true);return;}throw new RuntimeException('Unexpected acceptance');};
$result=Evidence::validate(12,102,$e,$phases,$seal,$batch,$journal,$rows);
$check($result['already_paid_cents']===8000&&$result['invoice_uuid']===$target&&$result['movement_uuids']===[$movement]);
$check(Evidence::validate(12,null,$e,$phases,$seal,$batch,$journal,$rows)===$result);
$withCharge=$rows+[];$withCharge[]=['UUID_MOVEMENT'=>$charge,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
    'ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>12,'IMPORT'=>'20.00','SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null];
$check(Evidence::validate(12,102,$e,$phases,$seal,$batch,$journal,$withCharge)===$result);
$terminal=array_replace($e,['STATUS'=>'COMPLETED']);
$done=[...$phases,$phase('COMMUNICATIONS','COMPLETED',['academic_ack_sha256'=>AcademicClosure::digest($academic)])];
$check(Evidence::validate(12,102,$terminal,$done,$seal,$batch,$journal,$rows)===$result);
$reject(fn()=>Evidence::validate(12,103,$e,$phases,$seal,$batch,$journal,$rows));
$reject(fn()=>Evidence::validate(12,102,array_replace($e,['STATUS'=>'ACADEMIC_PENDING']),$phases,$seal,$batch,$journal,$rows));
$reject(fn()=>Evidence::validate(12,102,$terminal,$phases,$seal,$batch,$journal,$rows));
$reject(fn()=>Evidence::validate(12,102,$e,$phases,$seal,$batch,array_replace($journal,['acknowledged'=>false]),$rows));
$reject(fn()=>Evidence::validate(12,102,$e,$phases,$seal,array_replace($batch,['movement_uuids'=>[$charge]]),$journal,$rows));
$reject(fn()=>Evidence::validate(12,102,$e,$phases,$seal,$batch,$journal,[array_replace($r,['IMPORT'=>'79.99'])]));
$reject(fn()=>Evidence::validate(12,102,$e,$phases,$seal,$batch,$journal,[array_replace($r,['DESTINATION_UUID_FACTURA'=>null])]));
$reject(fn()=>Evidence::validate(12,102,$e,$phases,$seal,$batch,$journal,[array_replace($r,['ID_INSC_ORIGEN'=>13])]));
$reject(fn()=>Evidence::validate(12,102,$e,$phases,$seal,$batch,$journal,[...$rows,$r]));
$reject(fn()=>Evidence::validate(12,102,$e,$phases,$seal,$batch,$journal,[...$rows,array_replace($r,['UUID_MOVEMENT'=>$charge,'MOVEMENT_TYPE'=>'REFUND_EXIT'])]));
$bad=$phases;$bad[3]=$phase('ACADEMIC','COMPLETED',array_replace($academic,['economic_checkpoint_sha256'=>str_repeat('f',64)]));
$reject(fn()=>Evidence::validate(12,102,$e,$bad,$seal,$batch,$journal,$rows));
echo "PASS $n collection evidence assertions\n";
