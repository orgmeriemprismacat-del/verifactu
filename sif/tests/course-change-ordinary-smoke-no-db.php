<?php
declare(strict_types=1);
// Synthetic, isolated smoke test using production pure owners. NO database,
// signatures, credentials, real payments, fiscal effects, Moodle or email.
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__,2).'/intranet/app/IntranetCourseChangeCommand.php';
use Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution as Fiscal;
use Prisma\Sif\Service\TransitionalCourseChangeCollectionEvidence as Evidence;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Academic;
use Prisma\Sif\Service\TransitionalCourseChangeDriver as Driver;
use Prisma\Sif\Service\TransitionalCourseChangeDestinationLink as Link;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy as Routing;

function same(mixed $expect,mixed $actual):void {
    if($expect!==$actual)throw new RuntimeException('Unexpected ordinary smoke result: '.json_encode($actual));
}
function refuses(callable $fn):void {
    try {$fn();} catch (DomainException) {return;}
    throw new RuntimeException('Unsafe ordinary smoke case accepted');
}
function id(int $n):string {return sprintf('00000000-0000-4000-8000-%012d',$n);}
$origin=7;$destination=12;$oldPay=1007;$newPay=1012;
$source=id(1);$rect=id(2);$invoice=id(3);$move=id(4);$eventId=id(5);$operation=id(6);$sealId=id(7);
$key='cc2007:'.str_repeat('a',48);$digest=str_repeat('b',64);$actor='fixture';
$input=['target'=>['year'=>'2027','month'=>'02','course'=>'AD'],
    'draft'=>['version'=>str_repeat('a',64),'kind'=>4,'reason'=>'Canvi','notes'=>'Test','skip'=>false,
        'price'=>8000,'fee'=>1500,'why'=>'','choice'=>'NONE','partial'=>0,'expected'=>[8000,1500,8000],'paid'=>3000]];
$clean=IntranetCourseChangeCommand::input($input);
same(8000,$clean['draft']['price']);
same(1500,$clean['draft']['fee']);
same(IntranetCourseChangeCommand::hash($input,$actor,$origin,$oldPay),
    IntranetCourseChangeCommand::hash(array_reverse($input,true),$actor,$origin,$oldPay));
$baseline=[$origin=>['idpag'=>$oldPay,'before_cents'=>3000],$destination=>['idpag'=>$newPay,'before_cents'=>0]];
$plan=Projection::plan('TRANSFER',[['movement_uuid'=>$move,'origin'=>$origin,'destination'=>$destination,'cents'=>3000]],$baseline);
same([0,3000],array_column($plan['rows'],'after_cents'));
same([$oldPay,$newPay],array_column($plan['rows'],'idpag'));
refuses(static fn()=>Projection::plan('TRANSFER',[['movement_uuid'=>$move,'origin'=>$origin,'destination'=>$destination,'cents'=>3001]],$baseline));
same('NEW',Driver::nextMode(false,null,'PAID_DESTINATION_STAGED'));
same('RECOVER',Driver::nextMode(true,'ECONOMIC_PENDING','PAID_DESTINATION_STAGED'));
same('RECOVER',Driver::nextMode(true,'ACADEMIC_PENDING','PAID_MOODLE_PENDING'));
same('NOTICE',Driver::nextMode(true,'COMMUNICATION_PENDING','PAID_MOODLE_ACKNOWLEDGED'));
same('TERMINAL',Driver::nextMode(true,'COMPLETED','COMPLETE'));
refuses(static fn()=>Driver::nextMode(true,null,'PAID_DESTINATION_STAGED'));
$prior=null;
foreach(['PROJECTION_PENDING','MONETARY_ACKNOWLEDGED','ACADEMIC_PENDING','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','COMMUNICATION_PENDING'] as $status) {
    $checkpoint=['status'=>$status,'event'=>$eventId];
    same(true,Driver::canContinue($prior,$checkpoint));
    same(false,Driver::canContinue($checkpoint,$checkpoint));
    $prior=$checkpoint;
}
$manifest=['source_invoice'=>$source,'destination_invoice'=>$invoice,'source_enrollment_id'=>$origin,
    'target_enrollment_id'=>$destination,'amount_cents'=>3000,'operation_key'=>$key];
$proof=['rectification_invoice_uuid'=>$rect];
$row=static fn(string $id,string $status,int $order,string $total):array=>['UUID_FACTURA'=>$id,'ESTAT_FACTURA'=>$status,
    'NUM_VISIBLE'=>'TEST','DATA_EMISSIO'=>'2027-01-02','ISSUE_ORDER'=>$order,'TOTAL'=>$total];
$old=$row($source,'RECTIFIED',100,'80.00');$corr=$row($rect,'ISSUED',101,'-80.00');$dest=$row($invoice,'ISSUED',102,'95.00');
$rel=static fn(int $id,int $pay):array=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id,'RELATION_TYPE'=>'ORIGIN','IDPAG'=>(string)$pay]];
$identity=static fn(array $o,array $r,array $d,array $or,array $dr,int $sp=1007,int $dp=1012)=>
    Fiscal::assertPaidFiscalIdentity($manifest,$proof,$o,$r,$d,$or,$dr,$sp,$dp);
$identity($old,$corr,$dest,$rel($origin,$oldPay),$rel($destination,$newPay));
refuses(static fn()=>$identity($old,$corr,$dest,$rel($origin,$newPay),$rel($destination,$newPay)));
refuses(static fn()=>$identity($old,$corr,$dest,$rel($origin,$oldPay),$rel($destination,$oldPay)));
refuses(static fn()=>$identity($old,$corr,$dest,$rel($origin,$oldPay),$rel($destination,$newPay),$oldPay,$oldPay));
refuses(static fn()=>$identity(array_replace($old,['ESTAT_FACTURA'=>'ISSUED']),$corr,$dest,$rel($origin,$oldPay),$rel($destination,$newPay)));
refuses(static fn()=>$identity($old,array_replace($corr,['ISSUE_ORDER'=>99]),$dest,$rel($origin,$oldPay),$rel($destination,$newPay)));
refuses(static fn()=>$identity($old,$corr,array_replace($dest,['ISSUE_ORDER'=>101]),$rel($origin,$oldPay),$rel($destination,$newPay)));
refuses(static fn()=>$identity($old,$corr,$dest,$rel($origin,$oldPay),$rel($origin,$newPay)));
$acks=[$origin=>id(8),$destination=>id(9)];
$journal=['plan'=>$plan,'acknowledged'=>true,'ack_events'=>$acks];
$phase=static fn(string $phase,string $result,array $body):array=>['PHASE'=>$phase,'RESULT'=>$result,'ACTOR_ID'=>$actor,
    'DETAILS_JSON'=>json_encode($body,JSON_THROW_ON_ERROR)];
$economic=['approval_sha256'=>$digest,'projection_operation'=>$plan['operation'],'projection_sha256'=>$plan['sha256'],'ack_events'=>$acks];
$academic=['approval_sha256'=>$digest,'target_enrollment_id'=>$destination,'economic_checkpoint_sha256'=>Academic::digest($economic),
    'web_closure_sha256'=>str_repeat('c',64),'moodle_ack_sha256'=>str_repeat('d',64)];
$phases=[$phase('CONFIRMATION','SUCCEEDED',['approval_sha256'=>$digest]),$phase('EVENT','COMMITTED',['target_enrollment_id'=>$destination]),
    $phase('ECONOMIC','ACKNOWLEDGED',$economic),$phase('ACADEMIC','COMPLETED',$academic),
    $phase('COMMUNICATIONS','COMPLETED',['academic_ack_sha256'=>Academic::digest($academic)])];
$decision=['mode'=>'TRANSITIONAL_2007','fiscal_action'=>'NONE','target_enrollment_id'=>$destination,
    'uuid_operation'=>$operation,'approval_sha256'=>$digest];
$event=['UUID_EVENT'=>$eventId,'IDEMPOTENCY_KEY'=>$key,'PREVIEW_FINGERPRINT'=>$digest,'FISCAL_ACTION'=>'NONE',
    'ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS','STATUS'=>'COMPLETED','SOURCE_ENROLLMENT_ID'=>$origin,
    'TARGET_ENROLLMENT_ID'=>$destination,'ACTOR_ID'=>$actor];
$seal=['sha256'=>str_repeat('e',64),'event_uuid'=>$sealId,'manifest'=>['proposal'=>['manifest'=>$manifest],
    'payload'=>['uuid_operation'=>$operation,'idempotency_key'=>$key],'decision_event_uuid'=>$eventId,'decision_sha256'=>$digest,
    'movement_uuids'=>[$move]]];
$batch=['manifest_sha256'=>$seal['sha256'],'audit_event_uuid'=>$sealId,'movement_uuids'=>[$move]];
$rows=[['UUID_MOVEMENT'=>$move,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','ID_INSC_ORIGEN'=>$origin,'ID_INSC_DESTI'=>$destination,
    'IMPORT'=>'30.00','SOURCE_UUID_FACTURA'=>$source,'DESTINATION_UUID_FACTURA'=>$invoice]];
foreach ([0,1500] as $fee) {
    $total=8000+$fee;$due=$total-3000;
    $amounts=['price'=>8000,'fee'=>$fee,'paid'=>3000,'due'=>$due,'destination_paid'=>3000,'reserved_at_origin'=>0];
    same(['mode'=>'FULL_OBLIGATION','destination_line_cents'=>$total],Fiscal::paidCoverage($amounts,1,$total));
    refuses(static fn()=>Fiscal::paidCoverage($amounts,0,$total));
    if ($fee===0) same(['mode'=>'RECEIVED_ONLY','destination_line_cents'=>3000],Fiscal::paidCoverage($amounts,0,3000));
    else refuses(static fn()=>Fiscal::paidCoverage($amounts,0,3000));
    same(['course_paid'=>3000,'fee_paid'=>0,'course_pending'=>5000,'fee_pending'=>$fee,'excess'=>0],Fiscal::courseFirst(8000,$fee,3000));
    $d=$decision;
    if($fee>0) $d+=['management_fee_breakdown'=>['price'=>8000,'prior'=>0,'increment'=>$fee,'total'=>$total],
        'manual_fiscal_resolution'=>['schema'=>'UC071_MANUAL_FISCAL_RESOLUTION_V2','fee_transfer_cents'=>0,'destination_fee_line_id'=>42]];
    $e=$event+['DECISION_JSON'=>json_encode($d,JSON_THROW_ON_ERROR)];
    $col=Evidence::validate($destination,$newPay,$e,$phases,$seal,$batch,$journal,$rows);
    same(3000,$col['already_paid_cents']);
    same($invoice,$col['invoice_uuid']);
    $paid=Evidence::invoicePaid($col,$invoice,0,$total);
    same(3000,$paid);
    // Actual atomic repository balance is gross fiscal coverage minus
    // both the transferred receipt and the later directly allocated charges.
    $payload=['inscription_id'=>$destination,'idpag'=>$newPay,'movement_type'=>'CHARGE',
        'method'=>'REDSYS','source_channel'=>'REDSYS','ds_order'=>'FIXTURE',
        'allocations'=>[['uuid_factura'=>$invoice,'allocation_type'=>'INSTALLMENT_PAYMENT','amount'=>'10.00']]];
    same(3000,Evidence::manualAtomicPaidFromProof($col,$invoice,$payload,0,$total));
    same(4000,Evidence::manualAtomicPaidFromProof($col,$invoice,$payload,1000,$total));
    same($total,Evidence::manualAtomicPaidFromProof($col,$invoice,$payload,$due,$total));
    refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$invoice,$payload,$due+1,$total));
    foreach(['inscription_id'=>$origin,'idpag'=>$oldPay,'movement_type'=>'COMPENSATION','method'=>'TRANSFER',
        'source_channel'=>'INTRANET','ds_order'=>''] as $field=>$bad)
        refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$invoice,array_replace($payload,[$field=>$bad]),0,$total));
    $bad=$payload;$bad['allocations'][0]['allocation_type']='INVOICE_PAYMENT';
    refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$invoice,$bad,0,$total));
    $bad=$payload;$bad['allocations']=[];
    refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$invoice,$bad,0,$total));
    $bad=$payload;$bad['allocations'][0]['uuid_factura']=id(72);
    refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$invoice,$bad,0,$total));
    $bad=$payload;$bad['allocations'][]=$bad['allocations'][0];
    refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$invoice,$bad,0,$total));
    same($due,$total-Evidence::manualAtomicPaidFromProof($col,$invoice,$payload,0,$total));
    same(0,$total-Evidence::manualAtomicPaidFromProof($col,$invoice,$payload,$due,$total));
    // A prior-issued replacement must never receive new duplicate coverage.
    $next=id(70);
    $oldInvoice=['UUID_FACTURA'=>$invoice,'TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED',
        'EMESA_ABANS_COBRAMENT'=>1,'TOTAL'=>$fee===0?'80.00':'95.00','ISSUE_ORDER'=>102,
        'HAS_OTHER_RELATIONS'=>0,'HAS_RECTIFICATION'=>0];
    $fraction=$payload;$fraction['allocations']=[['uuid_factura'=>$next,'allocation_type'=>'INVOICE_PAYMENT','amount'=>'10.00']];
    refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$next,$fraction,0,1000,$oldInvoice));
    refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$next,$fraction,0,1000));
    // A purely receipt-only prior F1 *does* allow a later fresh fraction.
    $receiptOnly=array_replace($oldInvoice,['EMESA_ABANS_COBRAMENT'=>0,'TOTAL'=>'30.00']);
    if($fee===0){
        same(0,Evidence::manualAtomicPaidFromProof($col,$next,$fraction,0,1000,$receiptOnly));
        same(3000,Evidence::manualAtomicPaidFromProof($col,$invoice,$payload,0,3000));
        foreach(['TOTAL'=>'29.99','HAS_OTHER_RELATIONS'=>1,'HAS_RECTIFICATION'=>1,'ESTAT_FACTURA'=>'RECTIFIED',
            'UUID_FACTURA'=>id(71),'ISSUE_ORDER'=>0] as $field=>$value)
            refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$next,$fraction,0,1000,array_replace($receiptOnly,[$field=>$value])));
    }else refuses(static fn()=>Evidence::manualAtomicPaidFromProof($col,$next,$fraction,0,1000,$receiptOnly));
    $decimal=static fn(int $c):string=>sprintf('%d.%02d',intdiv($c,100),$c%100);
    $route=(new Routing())->plan($decimal($total),'30.00',$decimal($due),
        [['uuid_factura'=>$invoice,'issue_order'=>102,'covered_amount'=>$decimal($total),'allocated_before'=>'30.00']],$newPay,'TEST-ONLY');
    same(null,$route['new_invoice_amount']);
    same([['uuid_factura'=>$invoice,'amount'=>$decimal($due)]],$route['invoice_allocations']);
    $c=['schema'=>'UC071_TRANSITIONAL_NOTICE_CONTEXT_V1','event'=>$eventId,'origin'=>$origin,'destination'=>$destination,
        'origin_idpag'=>$oldPay,'destination_idpag'=>$newPay,'price_cents'=>8000,'fee_cents'=>$fee,'destination_paid_cents'=>3000];
    Link::assertScope($c,['event'=>$eventId,'destination'=>$destination,'idpag'=>$newPay,'due_cents'=>$due,'recipient_sha256'=>str_repeat('f',64)]);
    refuses(static fn()=>Evidence::validate($destination,$oldPay,$e,$phases,$seal,$batch,$journal,$rows));
    $bad=$journal;$bad['acknowledged']=false;
    refuses(static fn()=>Evidence::validate($destination,$newPay,$e,$phases,$seal,$batch,$bad,$rows));
    $bad=$rows;$bad[]=$rows[0];refuses(static fn()=>Evidence::validate($destination,$newPay,$e,$phases,$seal,$batch,$journal,$bad));
    echo 'PASS ordinary single F1 partial: total '.$decimal($total).', transfer 30.00, due '.$decimal($due).', same F1 collection, terminal ACK and PAY scope'.PHP_EOL;
}
