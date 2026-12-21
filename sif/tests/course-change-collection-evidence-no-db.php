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
$studentClaims=[['UUID_FACTURA'=>$target]];
$check(Evidence::preissuedStudentClaim($result,$studentClaims,12,102,8000,10000)===$target);
$check(Evidence::preissuedStudentClaim($result,$studentClaims,12,102,9000,10000)===$target);
foreach ([null,array_replace($result,['invoice_uuid'=>$source]),array_replace($result,['destination'=>13]),
    array_replace($result,['idpag'=>101]),array_replace($result,['already_paid_cents'=>0])] as $badProof)
    $reject(fn()=>Evidence::preissuedStudentClaim($badProof,$studentClaims,12,102,8000,10000));
foreach ([[],[['UUID_FACTURA'=>$source]],[$studentClaims[0],$studentClaims[0]]] as $badClaims)
    $reject(fn()=>Evidence::preissuedStudentClaim($result,$badClaims,12,102,8000,10000));
$reject(fn()=>Evidence::preissuedStudentClaim($result,$studentClaims,12,102,7999,10000));
$reject(fn()=>Evidence::preissuedStudentClaim($result,$studentClaims,12,102,10000,10000));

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
// Consumers share the same exact movement partition. 80 euros
// transferred + 20 newly charged is 100 paid, not 20 or 180.
$check(Evidence::partitionMovements($rows,$result)===['direct'=>[],'transferred_cents'=>8000]);
$check(Evidence::partitionMovements($withCharge,$result)===['direct'=>[$withCharge[1]],'transferred_cents'=>8000]);
$check(Evidence::partitionMovements($rows,null)===['direct'=>$rows,'transferred_cents'=>0]);
$reject(fn()=>Evidence::partitionMovements([],$result));
$reject(fn()=>Evidence::partitionMovements([$r,$r],$result));
$reject(fn()=>Evidence::partitionMovements([array_replace($r,['ID_INSC_DESTI'=>13])],$result));
$reject(fn()=>Evidence::partitionMovements([array_replace($r,['UUID_MOVEMENT'=>$charge])],$result));
$reject(fn()=>Evidence::partitionMovements([array_replace($r,['IMPORT'=>'79.99'])],$result));

$check(Evidence::invoicePaid($result,$target,0,10000)===8000);
$check(Evidence::invoicePaid($result,$target,1000,10000)===9000);
$check(Evidence::invoicePaid($result,$source,1000,10000)===1000);
$check(Evidence::invoicePaid(null,$target,1000,10000)===1000);
$reject(fn()=>Evidence::invoicePaid($result,$target,2001,10000));
$reject(fn()=>Evidence::invoicePaid($result,$target,-1,10000));

$row=['UUID_FACTURA'=>$target,'TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED',
    'EMESA_ABANS_COBRAMENT'=>0,'TOTAL'=>'80.00','ISSUE_ORDER'=>1,
    'HAS_OTHER_RELATIONS'=>0,'HAS_RECTIFICATION'=>0];
$check(Evidence::receiptOnlyExistingCoverage($result,$row));
foreach (['UUID_FACTURA'=>$source,'TIPUS_SERIE'=>'R','TIPUS_FACTURA'=>'R1','ESTAT_FACTURA'=>'RECTIFIED',
    'EMESA_ABANS_COBRAMENT'=>1,'TOTAL'=>'100.00','ISSUE_ORDER'=>0,'HAS_OTHER_RELATIONS'=>1,'HAS_RECTIFICATION'=>1] as $k=>$v) {
    $check(!Evidence::receiptOnlyExistingCoverage($result,array_replace($row,[$k=>$v])));
}
$check(!Evidence::receiptOnlyExistingCoverage(null,$row));

// Independently signed UC071 fee coverage on one real prior F1.
$feeEvent=$e;$decision=json_decode($e['DECISION_JSON'],true,16,JSON_THROW_ON_ERROR);
$decision['management_fee_breakdown']=['price'=>10000,'prior'=>0,'increment'=>1500,'total'=>11500];
$decision['manual_fiscal_resolution']=['schema'=>'UC071_MANUAL_FISCAL_RESOLUTION_V1',
    'source_fee_line_id'=>null,'destination_fee_line_id'=>22,'fee_transfer_cents'=>1500];
$feeEvent['DECISION_JSON']=json_encode($decision,JSON_THROW_ON_ERROR);
$feeProof=Evidence::validate(12,102,$feeEvent,$phases,$seal,$batch,$journal,$rows);
$check($feeProof['already_paid_cents']===8000&&$feeProof['fee_collection']===['price'=>10000,
    'fee'=>1500,'total'=>11500,'fee_line_id'=>22]);

$check(Evidence::preissuedStudentClaim($feeProof,$studentClaims,12,102,8000,11500)===$target);
$reject(fn()=>Evidence::preissuedStudentClaim($feeProof,$studentClaims,12,102,8000,10000));
$feeProof['fee_collection']['course_line_id']=21;
$feeProof['fee_collection']['direct_by_payment']=[];
$feeLines=[
    ['ID'=>21,'CONCEPTE'=>'Curs de formació','TOTAL'=>'100.00','DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'12'],
    ['ID'=>22,'CONCEPTE'=>'Despeses de gestió','TOTAL'=>'15.00','DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>null,'SOURCE_ID'=>null]];
$check(Evidence::collectibleFeeLine($feeProof,$target,12,11500,$feeLines)===21);
$check(Evidence::collectibleFeeLine($result,$target,12,11500,$feeLines)===null);
$reject(fn()=>Evidence::collectibleFeeLine($feeProof,$source,12,11500,$feeLines));
$reject(fn()=>Evidence::collectibleFeeLine($feeProof,$target,13,11500,$feeLines));
$reject(fn()=>Evidence::collectibleFeeLine($feeProof,$target,12,11499,$feeLines));
$bad=$feeLines;$bad[1]['SOURCE_ID']='12';$bad[1]['SOURCE_TYPE']='INSCRIPCIO';
$reject(fn()=>Evidence::collectibleFeeLine($feeProof,$target,12,11500,$bad));
$bad=$feeLines;$bad[0]['ID']=23;$reject(fn()=>Evidence::collectibleFeeLine($feeProof,$target,12,11500,$bad));
$check(Evidence::invoicePaid($feeProof,$target,0,11500)===8000);
$check(Evidence::invoicePaid($feeProof,$target,3500,11500)===11500);
$reject(fn()=>Evidence::invoicePaid($feeProof,$target,3501,11500));
$reject(fn()=>Evidence::invoicePaid($feeProof,$target,0,11501));
$reject(fn()=>Evidence::invoicePaid($feeProof,$source,0,11500));
$bad=$decision;unset($bad['manual_fiscal_resolution']['fee_transfer_cents']);
$reject(fn()=>Evidence::validate(12,102,array_replace($feeEvent,['DECISION_JSON'=>json_encode($bad)]),$phases,$seal,$batch,$journal,$rows));
$allocation=static fn(string $id,string $amount):array=>['UUID_PAYMENT'=>$id,'IMPORT_ASSIGNAT'=>$amount,
    'IDPAG'=>'102','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED'];
$secondPayment='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
// A new payment, then idempotent retry; first 20, then 15 exactly.
$receipt1=$allocation($charge,'20.00');$receipt2=$allocation($secondPayment,'15.00');
Evidence::assertFeeReceipt($feeProof,$charge,2000,[$receipt1]);$check(true);
$withDirect=[...$rows,$withCharge[1]+['UUID_PAYMENT'=>$charge,'UUID_FACTURA'=>$target,'ID_FACTURA_LINIA'=>21]];
$feeProof['fee_collection']['direct_by_payment']=Evidence::feeDirectMovements($feeProof,$withDirect);
$check($feeProof['fee_collection']['direct_by_payment']===[$charge=>2000]);
Evidence::assertFeeReceipt($feeProof,$charge,2000,[$receipt1]);$check(true);
Evidence::assertFeeReceipt($feeProof,$secondPayment,1500,[$receipt1,$receipt2]);$check(true);
$reject(fn()=>Evidence::assertFeeReceipt($feeProof,$secondPayment,1501,[$receipt1,$allocation($secondPayment,'15.01')]));
$reject(fn()=>Evidence::assertFeeReceipt($feeProof,$secondPayment,1500,[$receipt2]));
$reject(fn()=>Evidence::assertFeeReceipt($feeProof,$charge,1999,[$receipt1]));
foreach (['IDPAG'=>'101','TIPUS_MOVIMENT'=>'REFUND','ESTAT'=>'REVERSED','IMPORT_ASSIGNAT'=>'14.99'] as $k=>$v)
    $reject(fn()=>Evidence::assertFeeReceipt($feeProof,$secondPayment,1500,[$receipt1,array_replace($receipt2,[$k=>$v])]));
$bad=$withDirect;$bad[1]['ID_FACTURA_LINIA']=22;
$reject(fn()=>Evidence::feeDirectMovements($feeProof,$bad));
$bad=$withDirect;$bad[1]['UUID_FACTURA']=$source;
$reject(fn()=>Evidence::feeDirectMovements($feeProof,$bad));

// The exact predecessor can become a new source before all debt is
// paid. The original 15 fee came from the signed 80 transfer. A direct
// receipt of 20 is new course money, and the same 15 is carried once.
$closedFeeEvent=array_replace($feeEvent,['STATUS'=>'COMPLETED']);
$closedProof=Evidence::validate(12,102,$closedFeeEvent,$done,$seal,$batch,$journal,$withDirect);
$reuse=static fn(array $p,string $state='COMPLETED',int $id=12,int $pag=102,
    ?string $invoice=null,int $total=11500,int $fee=1500,int $line=22,int $paid=10000,
    ?array $fiscal=null,?array $movementRows=null):array=>Evidence::carriedFeeProof(
    $p,$state,$id,$pag,$invoice??$target,$total,$fee,$line,$paid,$fiscal??$feeLines,$movementRows??$withDirect);
$check($reuse($closedProof)['fee_collection']['direct_by_payment']===[$charge=>2000]);
$check($reuse($closedProof,paid:8000,movementRows:$rows)['fee_collection']['direct_by_payment']===[]);
$reject(fn()=>$reuse($closedProof,state:'COMMUNICATION_PENDING'));
$reject(fn()=>$reuse($result));
$reject(fn()=>$reuse($closedProof,id:13));
$reject(fn()=>$reuse($closedProof,pag:101));
$reject(fn()=>$reuse($closedProof,invoice:$source));
$reject(fn()=>$reuse($closedProof,total:11501));
$reject(fn()=>$reuse($closedProof,fee:1499));
$reject(fn()=>$reuse($closedProof,line:21));
$reject(fn()=>$reuse($closedProof,paid:9999));
$reject(fn()=>$reuse($closedProof,paid:10001));
$reject(fn()=>$reuse($closedProof,paid:11500));
$bad=$withDirect;$bad[0]['IMPORT']='79.99';
$reject(fn()=>$reuse($closedProof,movementRows:$bad));
$bad=$withDirect;$bad[1]['ID_FACTURA_LINIA']=22;
$reject(fn()=>$reuse($closedProof,movementRows:$bad));
$bad=$withDirect;$bad[1]['MOVEMENT_TYPE']='REFUND_EXIT';
$reject(fn()=>$reuse($closedProof,movementRows:$bad));
$bad=$feeLines;$bad[1]['TOTAL']='14.99';
$reject(fn()=>$reuse($closedProof,fiscal:$bad));

// V2: 80 transferred stays with the course, later 20 + 15 covers
// the course remainder and the fee. One actual invoice receipt per payment.
$v2=$decision;$v2['manual_fiscal_resolution']['schema']='UC071_MANUAL_FISCAL_RESOLUTION_V2';
$v2['manual_fiscal_resolution']['fee_transfer_cents']=0;
$v2Event=array_replace($closedFeeEvent,['DECISION_JSON'=>json_encode($v2,JSON_THROW_ON_ERROR)]);
$v2Proof=Evidence::validate(12,102,$v2Event,$done,$seal,$batch,$journal,$withDirect);
$check($v2Proof['fee_collection']['course_first']===true);
$v2Proof['fee_collection']['course_line_id']=21;
$v2Proof['fee_collection']['direct_by_payment']=[];
$check(Evidence::feeReceiptCapacity($v2Proof,10000)===11500);
$check(Evidence::feeReceiptCapacity($feeProof,10000)===10000);
$reject(fn()=>Evidence::feeReceiptCapacity($v2Proof,9999));
Evidence::assertFeeReceipt($v2Proof,$charge,3500,[$allocation($charge,'35.00')]);$check(true);
$reject(fn()=>Evidence::assertFeeReceipt($v2Proof,$charge,3501,[$allocation($charge,'35.01')]));
$check($reuse($v2Proof)['fee_collection']['direct_by_payment']===[$charge=>2000]);
// A prior transfer below the accumulated fee is still a valid commercial
// history if the entire signed predecessor and exact receipts reconcile.
$low=$v2Proof;$low['already_paid_cents']=1000;
$lowRows=[array_replace($r,['IMPORT'=>'10.00'])];
$check($reuse($low,paid:1000,movementRows:$lowRows)['fee_collection']['direct_by_payment']===[]);
$bad=$v2;$bad['manual_fiscal_resolution']['fee_transfer_cents']=1500;
$reject(fn()=>Evidence::validate(12,102,array_replace($v2Event,['DECISION_JSON'=>json_encode($bad)]),$done,$seal,$batch,$journal,$rows));
$policy=new \Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy();
$coverage=static fn(string $id,int $order,int $total,int $direct,?array $proof):array=>[
    'uuid_factura'=>$id,'issue_order'=>$order,
    'covered_amount'=>number_format($total/100,2,'.',''),
    'allocated_before'=>number_format(Evidence::invoicePaid($proof,$id,$direct,$total)/100,2,'.','')];
// Fully invoiced 115 includes a covered 15 fee; only the 35 course
// remainder can be collected on the original invoice, in one or two payments.
$feePlan=$policy->plan('115.00','80.00','35.00',[$coverage($target,1,11500,0,$feeProof)],102,'FEE-35');
$check($feePlan['new_invoice_amount']===null&&$feePlan['invoice_allocations']===[['uuid_factura'=>$target,'amount'=>'35.00']]);
$feePart=$policy->plan('115.00','80.00','20.00',[$coverage($target,1,11500,0,$feeProof)],102,'FEE-20');
$check($feePart['new_invoice_amount']===null&&$feePart['invoice_allocations'][0]['amount']==='20.00');
$feePart=$policy->plan('115.00','100.00','15.00',[$coverage($target,1,11500,2000,$feeProof)],102,'FEE-15');
$check($feePart['new_invoice_amount']===null&&$feePart['invoice_allocations'][0]['amount']==='15.00');
// Full prior F1: collect 20 on it. No F1 for the transfer or the difference.
$full=$policy->plan('100.00','80.00','20.00',[$coverage($target,1,10000,0,$result)],102,'20-A');
$check($full['new_invoice_amount']===null&&$full['invoice_allocations']===[['uuid_factura'=>$target,'amount'=>'20.00']]);
$first=$policy->plan('100.00','80.00','10.00',[$coverage($target,1,10000,0,$result)],102,'10-A');
$check($first['new_invoice_amount']===null&&$first['invoice_allocations'][0]['amount']==='10.00');
$second=$policy->plan('100.00','90.00','10.00',[$coverage($target,1,10000,1000,$result)],102,'10-B');
$check($second['new_invoice_amount']===null&&$second['invoice_allocations'][0]['amount']==='10.00');
// Receipt-only F1 for transferred 80: issue only newly received 20
// (or two separate 10s) through the existing canonical policy.
$receipt=$coverage($target,1,8000,0,$result);
$partialInvoice=$policy->plan('100.00','80.00','20.00',[$receipt],102,'20-C');
$check($partialInvoice['new_invoice_amount']==='20.00'&&$partialInvoice['invoice_allocations']===[]);
$firstInvoice=$policy->plan('100.00','80.00','10.00',[$receipt],102,'10-C');
$check($firstInvoice['new_invoice_amount']==='10.00'&&$firstInvoice['invoice_allocations']===[]);
$newInvoice='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$secondInvoice=$policy->plan('100.00','90.00','10.00',
    [$receipt,$coverage($newInvoice,2,1000,1000,$result)],102,'10-D');
$check($secondInvoice['new_invoice_amount']==='10.00'&&$secondInvoice['invoice_allocations']===[]);
foreach ([['100.00','80.00','20.01',[$receipt]],['80.00','80.00','0.01',[$receipt]],
    ['100.00','80.00','20.00',[$coverage($target,1,8000,0,null)]]] as $bad) {
    try {$policy->plan($bad[0],$bad[1],$bad[2],$bad[3],102,'bad');}
    catch (\Prisma\Sif\Exception\SifException) {$check(true);continue;}
    throw new RuntimeException('Unexpected fiscal acceptance');
}

echo "PASS $n collection evidence assertions\n";
