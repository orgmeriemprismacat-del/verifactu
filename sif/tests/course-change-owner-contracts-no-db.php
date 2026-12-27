<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\TransitionalCourseChangeFunds as Funds;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Evidence;
use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopePlan as Scope;
use Prisma\Sif\Service\TransitionalMassCancellationFundPlan as Mass;

foreach (['PendingRefundCases','PendingRefundCourseChange','TransitionalCourseChangeFunds',
    'TransitionalEnrollmentFundTransferGuard','TransitionalEnrollmentInvoiceScopePlan','TransitionalCourseChangeEventBinding',
    'EnrollmentFundTransferPayloadBuilder','TransitionalMassCancellationFundPlan','TransitionalEnrollmentCommercialEvidence'] as $name)
    require_once __DIR__.'/../src/Service/'.$name.'.php';

$lot='11111111-1111-4111-8111-111111111111';
$lot2='22222222-2222-4222-8222-222222222222';
$root='33333333-3333-4333-8333-333333333333';
$from='44444444-4444-4444-8444-444444444444';
$to='55555555-5555-4555-8555-555555555555';
$payment='66666666-6666-4666-8666-666666666666';
$event='77777777-7777-4777-8777-777777777777';
$operation='88888888-8888-4888-8888-888888888888';
$n=0;
$check=static function(bool $ok)use(&$n):void {
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(callable $fn)use($check):void {
    try {$fn();}catch(DomainException){$check(true);return;}
    throw new RuntimeException('Unexpected acceptance');
};

$case=['state'=>'DECISION_REQUIRED','authorized_cents'=>0,'confirmed_cents'=>0,'requested_cents'=>4000,'reserved_cents'=>4000];
$gross=[$lot=>6000,$lot2=>2500];$held=[$lot=>5000,$lot2=>1000];$own=[$lot=>4000];
$partial=Mass::reservationPartition($gross,$held,$own,[$lot=>2500],'TRANSFER',false);
$check($partial['pending_by_lot']===[$lot=>1500]);
$check($partial['foreign_reserved_by_lot']===[$lot=>1000,$lot2=>1000]);
$check(Mass::reservationPartition($gross,$held,$own,$own,'TRANSFER',false)['pending_by_lot']===[]);
$reject(fn()=>Mass::reservationPartition($gross,$held,$own,[$lot2=>100],'TRANSFER',false));
$reject(fn()=>Mass::reservationPartition($gross,$held,$own,[$lot=>4001],'TRANSFER',false));
Mass::assertTransferReservationPostcondition($gross,$held,$own,[$lot=>2500],[$lot=>3500,$lot2=>2500],
    [$lot=>2500,$lot2=>1000],[$lot=>1500]);$check(true);
$reject(fn()=>Mass::assertTransferReservationPostcondition($gross,$held,$own,[$lot=>2500],
    [$lot=>3500,$lot2=>2500],[$lot=>1500,$lot2=>1000],[$lot=>1500]));

$key='cc2007:'.str_repeat('a',48);

$producer=str_repeat('b',64);
$baseline=[11=>['idpag'=>101,'before_cents'=>6000],12=>['idpag'=>102,'before_cents'=>0]];
$massScope=['case_id'=>$from,'case_version'=>2,'actor_id'=>'secretaria','edition'=>'2026-12-123',
    'cancellation_event'=>$event,'origin'=>11,'destination'=>12,'operation_key'=>$key,
    'context'=>['uuid_event'=>$event,'uuid_operation'=>$operation,
        'authorization_ref'=>'uc071-mass:'.hash('sha256',$key."\n".$producer),
        'source_enrollment_id'=>11,'destination_enrollment_id'=>12,'source_idpag'=>101,'destination_idpag'=>102],
    'baseline'=>$baseline,'parts'=>$own,'roots'=>[$lot=>$root],
    'money_rows'=>[11=>['enrollment_id'=>11,'idpag'=>101,'state'=>'X','payment_cents'=>6000,'price_cents'=>6000],
        12=>['enrollment_id'=>12,'idpag'=>102,'state'=>'0','payment_cents'=>0,'price_cents'=>4500]],
    'academic_sha256'=>str_repeat('d',64),'economic_sha256'=>str_repeat('e',64),'change_discount_percent'=>0];
$execution=['schema'=>'FAC044_RESERVED_TRANSFER_EXECUTION_V1','approved'=>true,'executable'=>true,
    'fiscal_resolved'=>true,'requires_invoice_scope'=>false,'scope'=>$massScope,'approval_ref'=>'test-fixture'];
$approved=['operation_key'=>$key,'actor'=>'secretaria','origin_kind'=>'COURSE_CHANGE','approved'=>true,
    'origin'=>11,'destination'=>12,'uuid_operation'=>$operation,'actor_name'=>'Fixture','fiscal_resolved'=>true,
    'fiscal_action'=>'NONE','requires_invoice_scope'=>false,'fiscal_evidence_ref'=>'test-fixture','fee_cents'=>0,
    'mass_producer_sha256'=>$producer,'fac044_execution'=>$execution];
$check(Funds::massExecutionScope($approved,$key,'secretaria')===$massScope);
$reject(fn()=>Funds::massExecutionScope(array_replace($approved,['mass_producer_sha256'=>str_repeat('c',64)]),$key,'secretaria'));
$reject(fn()=>Funds::massExecutionScope(array_replace($approved,['fac044_execution'=>array_replace($execution,['executable'=>false])]),$key,'secretaria'));
$reject(fn()=>Funds::massExecutionScope(array_replace($approved,['fee_cents'=>1]),$key,'secretaria'));
$reject(fn()=>Funds::massExecutionScope($approved,$key,'other'));
$changed=array_replace($massScope,['parts'=>[$lot=>4501]]);
$reject(fn()=>Funds::massExecutionScope(array_replace($approved,['fac044_execution'=>array_replace($execution,['scope'=>$changed])]),$key,'secretaria'));
$changed=$massScope;unset($changed['money_rows']);
$reject(fn()=>Funds::massExecutionScope(array_replace($approved,['fac044_execution'=>array_replace($execution,['scope'=>$changed])]),$key,'secretaria'));

$proof=[$lot=>['current_invoice_uuid'=>$from,'remaining_cents'=>3000,'root_movement_uuid'=>$root,
    'uuid_payment'=>$payment,'uuid_factura'=>$from,'line_id'=>42,'root_enrollment_id'=>11]];
$proposal=Scope::prepare(11,12,$from,$to,$key,3000,[$lot=>3000],$proof);
$a=['event'=>$event,'actor'=>'secretaria','origin'=>11,'destination'=>12,'origin_kind'=>'COURSE_CHANGE',
    'approved'=>true,'fiscal_resolved'=>true,'fiscal_action'=>'NONE','requires_invoice_scope'=>true,
    'invoice_scope_proposal'=>$proposal,'amounts'=>['price'=>5000,'fee'=>0,'paid'=>3000,'due'=>2000,'refund'=>0,'treatment'=>''],
    'parts'=>[$lot=>3000],'roots'=>[$lot=>$root],'baseline'=>[11=>['idpag'=>101,'before_cents'=>3000],
        12=>['idpag'=>102,'before_cents'=>0]],'operation_key'=>$key,'uuid_operation'=>$operation];
$run=static fn(array $p):array=>Funds::approvedPartition($p,$event,'secretaria',11,12);
$check($run($a)['invoice_scope_proposal']===$proposal);
$check($run($a)['invoice_destination_coverage']===['mode'=>'FULL_OBLIGATION','destination_line_cents'=>5000]);
$receiptOnly=array_replace($a,['invoice_coverage_mode'=>'RECEIVED_ONLY']);
$check($run($receiptOnly)['invoice_destination_coverage']===['mode'=>'RECEIVED_ONLY','destination_line_cents'=>3000]);
$reject(fn()=>$run(array_replace($a,['invoice_coverage_mode'=>null])));
$reject(fn()=>$run(array_replace($a,['invoice_coverage_mode'=>'UNKNOWN'])));
$reject(fn()=>$run(array_replace($receiptOnly,['requires_invoice_scope'=>false])));
$reject(fn()=>Funds::invoiceCoverage(array_replace($receiptOnly,['amounts'=>['price'=>3000]]),$run($a)));
$reject(fn()=>Funds::invoiceCoverage($receiptOnly,array_replace($run($a),['reserve_parts'=>[$lot2=>1]])));
$reject(fn()=>Funds::invoiceCoverage($receiptOnly,[]));
$reject(fn()=>$run(array_replace($a,['requires_invoice_scope'=>false])));
$reject(fn()=>$run(array_replace($a,['roots'=>[$lot=>$lot2]])));
$reject(fn()=>$run(array_replace($a,['fiscal_action'=>'RECTIFY'])));
$bad=$a;$bad['invoice_scope_proposal']['manifest']['destination_invoice']=$from;
$reject(fn()=>$run($bad));
$bad=$a;$bad['amounts']['price']=2500;$bad['amounts']['due']=-500;$bad['amounts']['treatment']='reserva';
$reject(fn()=>$run($bad));
// Same physical receipt can fund the destination and an exact held
// return. No additional fiscal write is authorized by this partition.
$surplus=$a;
$surplus['amounts']=['price'=>2500,'fee'=>0,'paid'=>3000,'due'=>-500,'refund'=>500,'treatment'=>'devolucio-total'];
$surplus['parts']=[$lot=>2500];$surplus['reserve_parts']=[$lot=>500];
$surplus['invoice_scope_proposal']=Scope::prepare(11,12,$from,$to,$key,2500,[$lot=>2500],$proof);
$surplus['case_id']='99999999-9999-4999-8999-999999999999';
$surplus['actor_name']='Secretaria';$surplus['display']=[];
$surplus['grants']=[['actor_id'=>'secretaria','manage'=>true,'decide'=>true]];
$partition=$run($surplus);
$check($partition['reserve_parts']===[$lot=>500]&&!$partition['decision']);
$sourceProof=['receipt_attributions_by_lot'=>$proof];
Funds::assertScopedSurplusAttribution($partition,$sourceProof);$check(true);
$command=\Prisma\Sif\Service\PendingRefundCourseChange::beforeTransferCommand($event,'secretaria',$surplus);
$check($command['lots']===[$lot=>['enrollment_id'=>11,'cents'=>500]]);
$reject(fn()=>Funds::approvedTransfer($surplus,$event,'secretaria',11,12));
$wrong=$sourceProof;$wrong['receipt_attributions_by_lot'][$lot]['current_invoice_uuid']=$to;
$reject(fn()=>Funds::assertScopedSurplusAttribution($partition,$wrong));
$wrong=$sourceProof;$wrong['receipt_attributions_by_lot'][$lot]['remaining_cents']=2999;
$reject(fn()=>Funds::assertScopedSurplusAttribution($partition,$wrong));
$bad=$surplus;$bad['invoice_scope_proposal']=Scope::prepare(11,12,$from,$to,$key,2500,[$lot=>2500],
    [$lot=>array_replace($proof[$lot],['remaining_cents'=>2500])]);
$reject(fn()=>$run($bad));
$bad=$surplus;$bad['fiscal_resolved']=false;
$reject(fn()=>$run($bad));
$bad=$surplus;$bad['fiscal_action']='RECTIFY_DIFFERENCE';
$reject(fn()=>$run($bad));
$pending=$surplus;$pending['amounts']['treatment']='decisio-pendent';$pending['amounts']['refund']=0;
$check($run($pending)['decision']===true);
$separate=$surplus;$separate['reserve_parts']=[$lot2=>500];
$separateProof=[$lot=>array_replace($proof[$lot],['remaining_cents'=>2500]),
    $lot2=>array_replace($proof[$lot],['remaining_cents'=>500])];
$separate['invoice_scope_proposal']=Scope::prepare(11,12,$from,$to,$key,2500,[$lot=>2500],$separateProof);
Funds::assertScopedSurplusAttribution($run($separate),['receipt_attributions_by_lot'=>$separateProof]);$check(true);
$reject(fn()=>Funds::assertScopedSurplusAttribution($run($separate),['receipt_attributions_by_lot'=>$proof]));
$bad=$separateProof;$bad[$lot2]['current_invoice_uuid']=$to;
$reject(fn()=>Funds::assertScopedSurplusAttribution($run($separate),['receipt_attributions_by_lot'=>$bad]));
// A foreign or later-version reservation must never piggyback on this path.
$held=[$lot=>500];
$caseProof=['case_id'=>$surplus['case_id'],'version'=>1,'lots'=>$held,'reserved_cents'=>500];
$check(Funds::assertRecoveryReservations($partition,$surplus['case_id'],$caseProof,$held,[])===$surplus['case_id']);
$reject(fn()=>Funds::assertRecoveryReservations($partition,$surplus['case_id'],$caseProof,$held+[$lot2=>1],[]));
$reject(fn()=>Funds::assertRecoveryReservations($partition,$surplus['case_id'],array_replace($caseProof,['version'=>2]),$held,[]));
// Only the specifically bound, independently verified replacement
// earmarks active protection for the atomic course operation.
$source=['enrollment_id'=>11,'idpag'=>101,'state'=>'1','price_cents'=>5000,'payment_cents'=>3000];
$target=['enrollment_id'=>12,'idpag'=>102,'state'=>'0','price_cents'=>7000,'payment_cents'=>0];
$decision=['operation'=>'COURSE_CHANGE','authorized'=>true,'authorization_ref'=>'uc071:'.str_repeat('a',64),
    'uuid_event'=>$event,'uuid_operation'=>$operation,'source_enrollment_id'=>11,'source_idpag'=>101,
    'destination_enrollment_id'=>12,'destination_idpag'=>102,'replace_original_obligation'=>true];
$expected=['uuid_event'=>$event,'uuid_operation'=>$operation,'replace_original_obligation'=>true];
$check(Evidence::operationProtectedAmount(5000,$source,$target,$decision,$expected)===0);
$check(Evidence::operationProtectedAmount(null,$source,$target,$decision,$expected)===null);
$check(Evidence::operationProtectedAmount(5000,$source,$target,$decision,[])===5000);
$check(Evidence::operationProtectedAmount(5000,$source,$target,array_replace($decision,['replace_original_obligation'=>false]),$expected)===5000);
$check(Evidence::operationProtectedAmount(5000,$source,array_replace($target,['payment_cents'=>1]),$decision,$expected)===5000);
$check(Evidence::operationProtectedAmount(1500,array_replace($source,['state'=>'X']),$target,$decision,$expected)===1500);
echo "PASS $n owner contract assertions\n";
