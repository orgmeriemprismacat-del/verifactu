<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\TransitionalCourseChangeFunds as Funds;
use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopePlan as Scope;
use Prisma\Sif\Service\TransitionalMassCancellationFundPlan as Mass;

foreach (['PendingRefundCases','PendingRefundCourseChange','TransitionalCourseChangeFunds',
    'TransitionalEnrollmentFundTransferGuard','TransitionalEnrollmentInvoiceScopePlan',
    'EnrollmentFundTransferPayloadBuilder','TransitionalMassCancellationFundPlan'] as $name)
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
$partial=Cases::courseTransferPartition($case,$gross,$held,$own,[$lot=>2500]);
$check($partial['pending_by_lot']===[$lot=>1500]);
$check($partial['foreign_reserved_by_lot']===[$lot=>1000,$lot2=>1000]);
$check(Cases::courseTransferPartition($case,$gross,$held,$own,$own)['pending_by_lot']===[]);
$reject(fn()=>Cases::courseTransferPartition($case,$gross,$held,$own,[$lot2=>100]));
$reject(fn()=>Cases::courseTransferPartition($case,$gross,$held,$own,[$lot=>4001]));
$reject(fn()=>Cases::courseTransferPartition(array_replace($case,['authorized_cents'=>1]),$gross,$held,$own,[$lot=>1]));
Mass::assertTransferReservationPostcondition($gross,$held,$own,[$lot=>2500],[$lot=>3500,$lot2=>2500],
    [$lot=>2500,$lot2=>1000],[$lot=>1500]);$check(true);
$reject(fn()=>Mass::assertTransferReservationPostcondition($gross,$held,$own,[$lot=>2500],
    [$lot=>3500,$lot2=>2500],[$lot=>1500,$lot2=>1000],[$lot=>1500]));

$key='cc2007:'.str_repeat('a',48);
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
$reject(fn()=>$run(array_replace($a,['requires_invoice_scope'=>false])));
$reject(fn()=>$run(array_replace($a,['roots'=>[$lot=>$lot2]])));
$reject(fn()=>$run(array_replace($a,['fiscal_action'=>'RECTIFY'])));
$bad=$a;$bad['invoice_scope_proposal']['manifest']['destination_invoice']=$from;
$reject(fn()=>$run($bad));
$bad=$a;$bad['amounts']['price']=2500;$bad['amounts']['due']=-500;$bad['amounts']['treatment']='reserva';
$reject(fn()=>$run($bad));
echo "PASS $n owner contract assertions\n";
