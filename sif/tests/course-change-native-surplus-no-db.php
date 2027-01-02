<?php
declare(strict_types=1);
// No database, real payment, signature or invoice effects.
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\TransitionalCourseChangeDriver as Driver;
use Prisma\Sif\Service\TransitionalCourseChangeFiscalProducer as Producer;
use Prisma\Sif\Service\TransitionalCourseChangeFunds as Funds;
use Prisma\Sif\Service\PendingRefundCourseChange as Change;
use Prisma\Sif\Service\TransitionalCourseChangeMultiFiscalHandoff as Multi;
use Prisma\Sif\Service\TransitionalCourseChangeFiscalHandoff as Handoff;
function same(mixed $expect,mixed $actual):void {
    if($expect!==$actual)throw new RuntimeException('Unexpected native surplus result');
}
function rejects(callable $fn):void {
    try {$fn();} catch (DomainException) {return;}
    throw new RuntimeException('Unsafe native surplus accepted');
}
function id(int $n):string {return sprintf('00000000-0000-4000-8000-%012d',$n);}
$l1=id(1);$l2=id(2);$l3=id(3);$f1=id(4);$f2=id(5);$slot=id(6);$payment=id(7);$case=id(8);$event=id(9);
$m=['paid'=>9000,'price'=>6000,'fee'=>0,'due'=>-3000,'refund'=>0,'treatment'=>'decisio-pendent',
    'destination_paid'=>6000,'reserved_at_origin'=>3000];
$parts=[$l1=>3000,$l2=>3000];$reserve=[$l2=>1000,$l3=>2000];$roots=[$l1=>$l1,$l2=>$l2];
same(['transfer'=>6000,'reserve'=>3000],Driver::nativeAmountSplit($m));
Driver::assertNativeAmounts($m,$parts,$reserve);
$refund=array_replace($m,['treatment'=>'devolucio-total','refund'=>3000]);
Driver::assertNativeAmounts($refund,$parts,$reserve);
foreach ([
    ['due'=>-2999],['fee'=>100],['refund'=>100],['destination_paid'=>7000],
    ['reserved_at_origin'=>2000],['treatment'=>'reserva'],
    ['treatment'=>'devolucio-parcial','refund'=>1000],
] as $patch) rejects(static fn()=>Driver::nativeAmountSplit(array_replace($m,$patch)));
rejects(static fn()=>Driver::assertNativeAmounts($m,$parts,[$l2=>1000]));
rejects(static fn()=>Driver::assertNativeAmounts($m,[$l1=>3001,$l2=>3000],$reserve));
rejects(static fn()=>Driver::assertNativeAmounts($m,$parts,[$l2=>1000,$l3=>'2000']));
$pair=static fn(string $f):array=>['source_invoice'=>$f,'destination_invoice'=>$slot];
$scope=[$l1=>$pair($f1),$l2=>$pair($f2)];
$c=static fn(int $i):array=>['case_uuid'=>id($i),'proposal_fingerprint'=>str_repeat('a',64),'confirmed'=>true];
$payload=['series'=>'A','type'=>'F1','source_channel'=>'INTRANET','billing'=>['nif'=>'TEST'],
    'totals'=>['total'=>'60.00'],'lines'=>[['source_type'=>'INSCRIPCIO','source_id'=>'20','total'=>'60.00']],
    'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>'20','relation_type'=>'ORIGIN','idpag'=>1020]]];
$display=['reference'=>'R','student'=>'Fixture','dni'=>'TEST','course'=>'C','course_code'=>'TEST','invoices'=>[],'charges'=>[]];
$plan=['schema'=>Producer::SCHEMA,'corrections'=>[$f1=>$c(10),$f2=>$c(11)],'replacements'=>[$slot=>$payload],'by_lot'=>$scope];
$a=['origin'=>10,'destination'=>20,'actor'=>'qa','origin_kind'=>'COURSE_CHANGE','approved'=>true,
    'fiscal_resolved'=>false,'fiscal_action'=>'RECTIFY_AND_REISSUE','requires_invoice_scope'=>true,
    'uuid_operation'=>id(12),'operation_key'=>'TEST-ONLY-UC071','amounts'=>$m,'parts'=>$parts,'roots'=>$roots,
    'reserve_parts'=>$reserve,'baseline'=>[10=>['idpag'=>1010,'before_cents'=>9000],20=>['idpag'=>1020,'before_cents'=>0]],
    'case_id'=>$case,'actor_name'=>'QA','display'=>$display,'grants'=>[['actor_id'=>'qa','manage'=>true,'decide'=>false]],
    'fiscal_issue_plan'=>$plan];
same($plan,Producer::plan($a));
Producer::assertCollectibleReplacements($a,$plan);
// The actual signed native plan admits CURS's explicit negative discount
// line without changing the amount, physical lots, or independent approval.
$discounted=$a;
$discounted['fiscal_issue_plan']['replacements'][$slot]['lines']=[
    ['source_type'=>'INSCRIPCIO','source_id'=>'20','total'=>'70.00','discount_amount'=>'0.00'],
    ['source_type'=>null,'source_id'=>null,'total'=>'-10.00','discount_amount'=>'10.00','import_base'=>'0.00']];
$discountPlan=Producer::plan($discounted);
same($discounted['fiscal_issue_plan'],$discountPlan);
Producer::assertCollectibleReplacements($discounted,$discountPlan);
$bad=$discounted;$bad['fiscal_issue_plan']['replacements'][$slot]['lines'][1]['source_id']='20';
rejects(static fn()=>Producer::plan($bad));
$bad=$a;$bad['grants'][0]['actor_id']='other';rejects(static fn()=>Producer::plan($bad));
$bad=$a;unset($bad['display']['dni']);rejects(static fn()=>Producer::plan($bad));
$bad=$a;$bad['fiscal_issue_plan']['corrections'][id(99)]=$c(13);rejects(static fn()=>Producer::plan($bad));
$bad=$a;$bad['fiscal_issue_plan']['by_lot'][$l2]=$pair($f1);rejects(static fn()=>Producer::plan($bad)); // reserve-only source F1
$resolved=array_replace($a,['fiscal_resolved'=>true,'event'=>$event,
    'invoice_scope'=>['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>$scope]]);
$p=Funds::approvedPartition($resolved,$event,'qa',10,20);
$receipt=static fn(string $lot,string $invoice,int $n):array=>['current_invoice_uuid'=>$invoice,
    'root_movement_uuid'=>$lot,'uuid_payment'=>$payment,'uuid_factura'=>$invoice,'line_id'=>1,'root_enrollment_id'=>10,'remaining_cents'=>$n];
$source=['receipt_attributions_by_lot'=>[$l1=>$receipt($l1,$f1,3000),$l2=>$receipt($l2,$f2,4000),$l3=>$receipt($l3,$f2,2000)]];
Funds::assertScopedSurplusAttribution($p,$source);
$cmd=Change::beforeTransferCommand($event,'qa',$resolved);
same('CANVI:'.$event,$cmd['origin_key']);same(true,$cmd['decision']);
same([$l2=>['enrollment_id'=>10,'cents'=>1000],$l3=>['enrollment_id'=>10,'cents'=>2000]],$cmd['lots']);
$resolved['amounts']=$refund;same(false,Change::beforeTransferCommand($event,'qa',$resolved)['decision']);
foreach ([
    [$l2,'current_invoice_uuid',$f1],[$l3,'current_invoice_uuid',id(100)],
    [$l2,'remaining_cents',3000],[$l3,'root_movement_uuid',id(100)],[$l3,'uuid_factura',$f1],
] as [$lot,$field,$value]){
    $bad=$source;$bad['receipt_attributions_by_lot'][$lot][$field]=$value;
    rejects(static fn()=>Funds::assertScopedSurplusAttribution($p,$bad));
}
// A corrected F1 whose entire receipt remains held at origin need not
// pretend to fund a replacement. Put it first in canonical UUID order.
$explicitPlan=array_replace($plan,[
    'schema'=>Producer::RESERVE_SCHEMA,'by_lot'=>[$l2=>$pair($f2)],
    'reserve_by_lot'=>[$l1=>$f1]]);
$whole=array_replace($a,['parts'=>[$l2=>6000],'roots'=>[$l2=>$l2],
    'reserve_parts'=>[$l1=>3000],'fiscal_issue_plan'=>$explicitPlan]);
same($explicitPlan,Producer::plan($whole));
$bad=$whole;$bad['fiscal_issue_plan']['schema']=Producer::SCHEMA;
unset($bad['fiscal_issue_plan']['reserve_by_lot']);rejects(static fn()=>Producer::plan($bad));
$bad=$whole;$bad['fiscal_issue_plan']['reserve_by_lot']=[$l1=>$f2];rejects(static fn()=>Producer::plan($bad));
$bad=$whole;$bad['fiscal_issue_plan']['reserve_by_lot']=[$l2=>$f1];rejects(static fn()=>Producer::plan($bad));
$bad=$whole;$bad['fiscal_issue_plan']['reserve_by_lot'][$l2]=$f2;rejects(static fn()=>Producer::plan($bad));
$replacement=id(40);
$docs=['schema'=>Multi::RESERVE_SCHEMA,'corrections'=>[
    $f1=>['rectification_invoice_uuid'=>id(41),'classification_event_uuid'=>id(42)],
    $f2=>['rectification_invoice_uuid'=>id(43),'classification_event_uuid'=>id(44)]],
    'replacements'=>[$replacement=>6000],'reserve_by_lot'=>[$l1=>$f1]];
$done=array_replace($whole,['fiscal_resolved'=>true,'event'=>$event,'fiscal_documents'=>$docs,
    'invoice_scope'=>['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>[
        $l2=>['source_invoice'=>$f2,'destination_invoice'=>$replacement]]]]);
$sealed=Handoff::envelope($done);
same([$f2=>[$replacement]],$sealed['pairs']);
same([$l1=>$f1],$sealed['reserve_by_lot']);
Multi::assertPair($sealed,$f2,$replacement);
rejects(static fn()=>Multi::assertPair($sealed,$f1,$replacement));
$bad=$done;$bad['fiscal_documents']['reserve_by_lot'][$l1]=$f2;rejects(static fn()=>Handoff::envelope($bad));
$bad=$done;$bad['fiscal_documents']['schema']=Multi::SCHEMA;
unset($bad['fiscal_documents']['reserve_by_lot']);rejects(static fn()=>Handoff::envelope($bad));
$partition=Funds::approvedPartition($done,$event,'qa',10,20);
$physical=['receipt_attributions_by_lot'=>[$l1=>$receipt($l1,$f1,3000),$l2=>$receipt($l2,$f2,6000)]];
Funds::assertScopedSurplusAttribution($partition,$physical);
$bad=$physical;$bad['receipt_attributions_by_lot'][$l1]=$receipt($l1,$f2,3000);
rejects(static fn()=>Funds::assertScopedSurplusAttribution($partition,$bad));
$cmd=Change::beforeTransferCommand($event,'qa',$done);
same([$l1=>['enrollment_id'=>10,'cents'=>3000]],$cmd['lots']);
$orig=['TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'RECTIFIED','BILLING_NIF_CIF'=>'TEST','TOTAL'=>'30.00'];
$r=['TIPUS_FACTURA'=>'R1','ESTAT_FACTURA'=>'ISSUED','BILLING_NIF_CIF'=>'TEST','TOTAL'=>'-30.00'];
Handoff::assertFullCorrection($orig,$r);
rejects(static fn()=>Handoff::assertFullCorrection($orig,array_replace($r,['TOTAL'=>'-29.99'])));
rejects(static fn()=>Handoff::assertSameHolder($orig,['BILLING_NIF_CIF'=>'OTHER']));

// A paid original and a genuinely unfunded dedicated UC004 invoice.
// The latter is corrected but never enters the monetary parts or pairs.
$mixedPlan=array_replace($explicitPlan,['schema'=>Producer::UNFUNDED_SCHEMA,
    'reserve_by_lot'=>[],'unfunded_originals'=>[$f1]]);
$mixed=array_replace($whole,['parts'=>[$l2=>6000],'reserve_parts'=>[],
    'amounts'=>['paid'=>6000,'price'=>6000,'fee'=>0,'due'=>0,'refund'=>0,'treatment'=>'',
        'destination_paid'=>6000,'reserved_at_origin'=>0],
    'baseline'=>[10=>['idpag'=>1010,'before_cents'=>6000],20=>['idpag'=>1020,'before_cents'=>0]],
    'fiscal_issue_plan'=>$mixedPlan]);
same($mixedPlan,Producer::plan($mixed));
foreach ([[],[$f2],[$f1,$f1],[id(99)]] as $wrong) {
    $bad=$mixed;$bad['fiscal_issue_plan']['unfunded_originals']=$wrong;
    rejects(static fn()=>Producer::plan($bad));
}
$bad=$mixed;$bad['fiscal_issue_plan']['reserve_by_lot']=[$l2=>$f1];rejects(static fn()=>Producer::plan($bad));
$mixDocs=array_replace($docs,['schema'=>Multi::UNFUNDED_SCHEMA,'reserve_by_lot'=>[],'unfunded_originals'=>[$f1]]);
$mixDone=array_replace($mixed,['fiscal_resolved'=>true,'event'=>$event,'fiscal_documents'=>$mixDocs,
    'invoice_scope'=>$done['invoice_scope']]);
$mixSeal=Handoff::envelope($mixDone);
same([$f2=>[$replacement]],$mixSeal['pairs']);
same([$f1],$mixSeal['unfunded_originals']);
same([],$mixSeal['reserve_by_lot']);
rejects(static fn()=>Multi::assertPair($mixSeal,$f1,$replacement));
$bad=$mixDone;$bad['fiscal_documents']['unfunded_originals']=[$f2];rejects(static fn()=>Handoff::envelope($bad));
$bad=$mixDone;unset($bad['fiscal_documents']['unfunded_originals']);rejects(static fn()=>Handoff::envelope($bad));
$context='Prisma\\Sif\\Service\\TransitionalCourseChangeEvidenceContext';
$packet=['source_documents'=>[['uuid_factura'=>$f1,'native_unfunded_original'=>true,
    'historical'=>false,'issued_before_payment'=>true,'status'=>'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE',
    'receipt_roots'=>[],'attributed_charge_cents'=>null,'document_line_status'=>'DIRECT_DOCUMENT_NET']]];
same([$f1],$context::nativeUnfundedOriginals($packet));
$packet['intent']['amounts']=$mixed['amounts'];
$packet['origin']['enrollment_id']=10;
$packet['destination_documents']=$packet['unresolved_lots']=$packet['reservations']=[];
$packet['source_documents'][]=['uuid_factura'=>$f2,'historical'=>false,'status'=>'ATTRIBUTED_CHARGE',
    'document_line_status'=>'DIRECT_DOCUMENT_NET','attributed_charge_cents'=>6000,
    'receipt_roots'=>[['root_movement_uuid'=>$l2,'uuid_payment'=>$payment,'line_id'=>1,'original_cents'=>6000]]];
$packet['receipt_fiscal_groups']=[['current_invoice_uuid'=>$f2,'cents'=>6000,'lots'=>[
    $l2=>['root'=>$l2,'original_invoice'=>$f2,'original_enrollment'=>10,'payment'=>$payment,'original_line'=>1,'cents'=>6000]]]];
same([$l2=>$f2],$context::nativeFiscalGroups($packet));
$bad=$packet;unset($bad['source_documents'][0]['native_unfunded_original']);rejects(static fn()=>$context::nativeFiscalGroups($bad));
$bad=$packet;unset($bad['source_documents'][0]['native_unfunded_original']);same([],$context::nativeUnfundedOriginals($bad));
$bad=$packet;$bad['source_documents'][0]['receipt_roots']=[$l1];rejects(static fn()=>$context::nativeUnfundedOriginals($bad));
$bad=$packet;$bad['source_documents'][0]['historical']=true;rejects(static fn()=>$context::nativeUnfundedOriginals($bad));

$lot=static fn(string $id,string $invoice,string $n):array=>['UUID_MOVEMENT'=>$id,'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,'IMPORT'=>$n];
$alloc=static fn(string $invoice,string $n,string $type):array=>['UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,
    'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','TIPUS_ASSIGNACIO'=>$type,'IDPAG'=>1010,'IMPORT'=>'90.00','IMPORT_ASSIGNAT'=>$n];
$lots=[$lot($l1,$f1,'30.00'),$lot($l2,$f2,'40.00'),$lot($l3,$f2,'20.00')];
$allocs=[$alloc($f1,'30.00','INVOICE_PAYMENT'),$alloc($f2,'60.00','INSTALLMENT_PAYMENT')];
$integrity=['uuid_payment'=>$payment,'amount'=>'90.00','invoice_count'=>2,'lot_count'=>3];
Producer::receiptPartition($payment,1010,$lots,$allocs,$integrity);
foreach (['TIPUS_ASSIGNACIO'=>'REFUND','ESTAT'=>'PENDING','IDPAG'=>999,'IMPORT_ASSIGNAT'=>'59.99'] as $field=>$value) {
    $bad=$allocs;$bad[1][$field]=$value;
    rejects(static fn()=>Producer::receiptPartition($payment,1010,$lots,$bad,$integrity));
}
echo "PASS native surplus split, fiscal plan, FAC044 authority, original lot scope and installment CHARGE\n";

// Native V4: several separately attributed original F1s and the first,
// fully funded fee. All excess remains on the original receipts in FAC044.
$feeAmounts=array_replace($m,['fee'=>500,'fee_prior'=>0,'fee_increment'=>500,
    'due'=>-2500,'destination_paid'=>6500,'reserved_at_origin'=>2500]);
$feePayload=$payload;
$feePayload['totals']['total']='65.00';
$feePayload['lines']=[
    ['concept'=>'Curs','source_type'=>'INSCRIPCIO','source_id'=>'20','total'=>'70.00','discount_amount'=>'0.00'],
    ['concept'=>'Descompte Alumne PrisMa','source_type'=>null,'source_id'=>null,'total'=>'-10.00','discount_amount'=>'10.00','base'=>'0.00'],
    ['concept'=>'Despeses de gestió de canvi de curs','source_type'=>null,'source_id'=>null,'total'=>'5.00','discount_amount'=>'0.00','base'=>'5.00'],
];
$feePlan=array_replace($plan,['schema'=>Producer::FEE_SCHEMA,'replacements'=>[$slot=>$feePayload],
    'reserve_by_lot'=>[$l2=>$f2,$l3=>$f2]]);
$feeApproval=array_replace($a,['amounts'=>$feeAmounts,'parts'=>[$l1=>3000,$l2=>3500],
    'reserve_parts'=>[$l2=>500,$l3=>2000],'fiscal_issue_plan'=>$feePlan]);
same(['transfer'=>6500,'reserve'=>2500],Driver::nativeAmountSplit($feeAmounts));
same($feePlan,Producer::plan($feeApproval));
Producer::assertCollectibleReplacements($feeApproval,$feePlan);
same(['price'=>6000,'prior'=>0,'increment'=>500,'total'=>6500],
    \Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution::feePlan($feeApproval));
foreach ([
    ['fee_prior'=>100,'fee_increment'=>400],
    ['paid'=>6400,'due'=>100,'destination_paid'=>6400,'reserved_at_origin'=>0],
    ['fee_increment'=>501],
] as $patch) {
    $bad=$feeApproval;$bad['amounts']=array_replace($feeAmounts,$patch);rejects(static fn()=>Producer::plan($bad));
}
foreach ([
    ['concept'=>'Altres conceptes'],
    ['source_type'=>'INSCRIPCIO','source_id'=>'20'],
    ['discount_amount'=>'1.00'],
    ['total'=>'4.99'],
] as $patch) {
    $bad=$feeApproval;$bad['fiscal_issue_plan']['replacements'][$slot]['lines'][2]=array_replace($feePayload['lines'][2],$patch);
    rejects(static fn()=>Producer::plan($bad));
}
$bad=$feeApproval;$bad['fiscal_issue_plan']['replacements'][$slot]['lines'][]=$feePayload['lines'][2];rejects(static fn()=>Producer::plan($bad));
$bad=$feeApproval;$bad['fiscal_issue_plan']['schema']=Producer::RESERVE_SCHEMA;rejects(static fn()=>Producer::plan($bad));
$bad=$feeApproval;$bad['fiscal_issue_plan']['reserve_by_lot'][$l3]=$f1;
// The pure plan does not know the physical receipt owner of a reserve-only
// lot, but the subsequent candidate/locked verification must reject it.
$bad['fiscal_issue_plan']['reserve_by_lot'][$l2]=$f1;rejects(static fn()=>Producer::plan($bad));
$feeDocs=array_replace($docs,['schema'=>Multi::FEE_SCHEMA,'replacements'=>[$replacement=>6500],
    'reserve_by_lot'=>$feePlan['reserve_by_lot'],'fee_scope'=>['course_cents'=>6000,'fee_cents'=>500]]);
$feeDone=array_replace($feeApproval,['fiscal_resolved'=>true,'event'=>$event,'fiscal_documents'=>$feeDocs,
    'invoice_scope'=>['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>[
        $l1=>['source_invoice'=>$f1,'destination_invoice'=>$replacement],
        $l2=>['source_invoice'=>$f2,'destination_invoice'=>$replacement]]]]);
$feeSeal=Handoff::envelope($feeDone);
same(true,Multi::feeScopeMatches($feeSeal,6500));
same([$l2=>$f2,$l3=>$f2],$feeSeal['reserve_by_lot']);
same(null,\Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution::envelope($feeDone));
$fp=Funds::approvedPartition($feeDone,$event,'qa',10,20);
Funds::assertScopedSurplusAttribution($fp,$source);
same([$l2=>['enrollment_id'=>10,'cents'=>500],$l3=>['enrollment_id'=>10,'cents'=>2000]],
    Change::beforeTransferCommand($event,'qa',$feeDone)['lots']);
$bad=$feeDone;$bad['fiscal_documents']['fee_scope']['course_cents']=5999;rejects(static fn()=>Handoff::envelope($bad));
$bad=$feeDone;$bad['fiscal_documents']['replacements'][$replacement]=6000;rejects(static fn()=>Handoff::envelope($bad));
$bad=$feeDone;$bad['fiscal_documents']['schema']=Multi::RESERVE_SCHEMA;rejects(static fn()=>Handoff::envelope($bad));
// First fee with a single receipt and no surplus: V4 still requires a
// separate fee line and canonical signed empty reserve map.
$onePlan=array_replace($feePlan,['corrections'=>[$f1=>$c(10)],'by_lot'=>[$l1=>$pair($f1)],'reserve_by_lot'=>[]]);
$one=array_replace($feeApproval,['fiscal_issue_plan'=>$onePlan,'parts'=>[$l1=>6500],'roots'=>[$l1=>$l1],'reserve_parts'=>[],
    'baseline'=>[10=>['idpag'=>1010,'before_cents'=>6500],20=>['idpag'=>1020,'before_cents'=>0]],
    'amounts'=>array_replace($feeAmounts,['paid'=>6500,'due'=>0,'reserved_at_origin'=>0,'treatment'=>''])]);
same($onePlan,Producer::plan($one));
Producer::assertCollectibleReplacements($one,$onePlan);
echo "PASS native V4 first fully funded management fee, multi/original reserve, discount and fail-closed cases\n";
$feePacket=$packet;
$feePacket['intent']['amounts']=$feeAmounts;
$feePacket['source_documents']=[
    ['uuid_factura'=>$f1,'historical'=>false,'status'=>'ATTRIBUTED_CHARGE','document_line_status'=>'DIRECT_DOCUMENT_NET',
        'attributed_charge_cents'=>3000,'receipt_roots'=>[
            ['root_movement_uuid'=>$l1,'uuid_payment'=>$payment,'line_id'=>1,'original_cents'=>3000]]],
    ['uuid_factura'=>$f2,'historical'=>false,'status'=>'ATTRIBUTED_CHARGE','document_line_status'=>'DIRECT_DOCUMENT_NET',
        'attributed_charge_cents'=>6000,'receipt_roots'=>[
            ['root_movement_uuid'=>$l2,'uuid_payment'=>$payment,'line_id'=>2,'original_cents'=>4000],
            ['root_movement_uuid'=>$l3,'uuid_payment'=>$payment,'line_id'=>2,'original_cents'=>2000]]],
];
$entry=static fn(string $lot,string $invoice,int $line,int $cents):array=>[
    'root'=>$lot,'original_invoice'=>$invoice,'original_enrollment'=>10,'payment'=>$payment,'original_line'=>$line,'cents'=>$cents];
$feePacket['receipt_fiscal_groups']=[
    ['current_invoice_uuid'=>$f1,'cents'=>3000,'lots'=>[$l1=>$entry($l1,$f1,1,3000)]],
    ['current_invoice_uuid'=>$f2,'cents'=>6000,'lots'=>[$l2=>$entry($l2,$f2,2,4000),$l3=>$entry($l3,$f2,2,2000)]],
];
same([$l1=>$f1,$l2=>$f2,$l3=>$f2],$context::nativeFiscalGroups($feePacket));
$bad=$feePacket;$bad['source_documents'][1]['historical']=true;rejects(static fn()=>$context::nativeFiscalGroups($bad));
$bad=$feePacket;$bad['receipt_fiscal_groups'][1]['lots'][$l2]['original_enrollment']=99;rejects(static fn()=>$context::nativeFiscalGroups($bad));
$bad=$feePacket;$bad['source_documents'][]=$packet['source_documents'][0];rejects(static fn()=>$context::nativeFiscalGroups($bad));
echo "PASS native V4 evidence candidate exact source lot set and historical rejection\n";

// V5: combine the existing independent UC004 unpaid original with the
// fully covered first fee. No imaginary payment or destination lot.
$unpaid=id(90);
$mixedFeePlan=array_replace($feePlan,[
    'schema'=>Producer::FEE_UNFUNDED_SCHEMA,
    'corrections'=>$feePlan['corrections']+[$unpaid=>$c(91)],
    'unfunded_originals'=>[$unpaid],
]);
$mixedFee=array_replace($feeApproval,['fiscal_issue_plan'=>$mixedFeePlan]);
same($mixedFeePlan,Producer::plan($mixedFee));
Producer::assertCollectibleReplacements($mixedFee,$mixedFeePlan);
same([$unpaid],Producer::unfundedScope($mixedFeePlan));
$mixedFeeDocs=array_replace($feeDocs,[
    'schema'=>Multi::FEE_UNFUNDED_SCHEMA,
    'corrections'=>$feeDocs['corrections']+[$unpaid=>[
        'rectification_invoice_uuid'=>id(92),'classification_event_uuid'=>id(93)]],
    'unfunded_originals'=>[$unpaid],
]);
$mixedFeeDone=array_replace($feeDone,['fiscal_issue_plan'=>$mixedFeePlan,'fiscal_documents'=>$mixedFeeDocs]);
$mixedFeeSeal=Handoff::envelope($mixedFeeDone);
same([$unpaid],$mixedFeeSeal['unfunded_originals']);
same($feeSeal['pairs'],$mixedFeeSeal['pairs']);
same($feeSeal['reserve_by_lot'],$mixedFeeSeal['reserve_by_lot']);
same(true,Multi::feeScopeMatches($mixedFeeSeal,6500));
rejects(static fn()=>Multi::assertPair($mixedFeeSeal,$unpaid,$replacement));
$fp5=Funds::approvedPartition($mixedFeeDone,$event,'qa',10,20);
Funds::assertScopedSurplusAttribution($fp5,$source);
same(Change::beforeTransferCommand($event,'qa',$feeDone)['lots'],Change::beforeTransferCommand($event,'qa',$mixedFeeDone)['lots']);
foreach ([[],[$f1],[$f2],[$unpaid,$unpaid],[id(99)]] as $wrong) {
    $bad=$mixedFee;$bad['fiscal_issue_plan']['unfunded_originals']=$wrong;
    rejects(static fn()=>Producer::plan($bad));
    $bad=$mixedFeeDone;$bad['fiscal_documents']['unfunded_originals']=$wrong;
    rejects(static fn()=>Handoff::envelope($bad));
}
$bad=$mixedFee;$bad['fiscal_issue_plan']['schema']=Producer::FEE_SCHEMA;
rejects(static fn()=>Producer::plan($bad));
$bad=$mixedFeeDone;$bad['fiscal_documents']['schema']=Multi::FEE_SCHEMA;
rejects(static fn()=>Handoff::envelope($bad));
$bad=$mixedFeeDone;$bad['fiscal_issue_plan']['schema']=Producer::FEE_SCHEMA;
rejects(static fn()=>Handoff::envelope($bad));
$bad=$mixedFee;$bad['fiscal_issue_plan']['reserve_by_lot'][$l3]=$unpaid;
rejects(static fn()=>Producer::plan($bad));
$bad=$mixedFee;$bad['fiscal_issue_plan']['by_lot'][$l1]['source_invoice']=$unpaid;
rejects(static fn()=>Producer::plan($bad));
$bad=$mixedFee;$bad['amounts']['paid']=6400;
rejects(static fn()=>Producer::plan($bad));
$bad=$mixedFee;$bad['amounts']['fee_prior']=100;$bad['amounts']['fee_increment']=400;
rejects(static fn()=>Producer::plan($bad));
// No surplus also works without inventing any reservation.
$oneMixPlan=array_replace($onePlan,['schema'=>Producer::FEE_UNFUNDED_SCHEMA,
    'corrections'=>$onePlan['corrections']+[$unpaid=>$c(91)],'unfunded_originals'=>[$unpaid]]);
$oneMix=array_replace($one,['fiscal_issue_plan'=>$oneMixPlan]);
same($oneMixPlan,Producer::plan($oneMix));
Producer::assertCollectibleReplacements($oneMix,$oneMixPlan);
$mixedFeePacket=$feePacket;
$mixedFeePacket['source_documents'][]=array_replace($packet['source_documents'][0],['uuid_factura'=>$unpaid]);
same([$unpaid],$context::nativeUnfundedOriginals($mixedFeePacket));
same([$l1=>$f1,$l2=>$f2,$l3=>$f2],$context::nativeFiscalGroups($mixedFeePacket));
$bad=$mixedFeePacket;$bad['source_documents'][2]['receipt_roots']=[$l1];
rejects(static fn()=>$context::nativeFiscalGroups($bad));
$bad=$mixedFeePacket;$bad['source_documents'][2]['native_unfunded_original']=false;
rejects(static fn()=>$context::nativeFiscalGroups($bad));
echo "PASS native V5 mixed paid/unpaid F1 with first fee; exact receipt/reserve coverage, no fake payment or role downgrade\n";

// More than one independently proven F1 without a receipt. Preserve the
// existing signed V3/V5 lists and never create transfer pairs for either.
$unpaid2=id(94);
$twoFeePlan=$mixedFeePlan;
$twoFeePlan['corrections'][$unpaid2]=$c(95);
$twoFeePlan['unfunded_originals']=[$unpaid,$unpaid2];
$twoFee=array_replace($mixedFee,['fiscal_issue_plan'=>$twoFeePlan]);
same($twoFeePlan,Producer::plan($twoFee));
$twoFeeDocs=$mixedFeeDocs;
$twoFeeDocs['corrections'][$unpaid2]=['rectification_invoice_uuid'=>id(96),'classification_event_uuid'=>id(97)];
$twoFeeDocs['unfunded_originals']=[$unpaid,$unpaid2];
$twoFeeDone=array_replace($mixedFeeDone,['fiscal_issue_plan'=>$twoFeePlan,'fiscal_documents'=>$twoFeeDocs]);
$seal=Handoff::envelope($twoFeeDone);
same([$unpaid,$unpaid2],$seal['unfunded_originals']);
same($mixedFeeSeal['pairs'],$seal['pairs']);
rejects(static fn()=>Multi::assertPair($seal,$unpaid2,$replacement));
$twoPacket=$mixedFeePacket;
$twoPacket['source_documents'][]=array_replace($mixedFeePacket['source_documents'][2],['uuid_factura'=>$unpaid2]);
same([$unpaid,$unpaid2],$context::nativeUnfundedOriginals($twoPacket));
same([$l1=>$f1,$l2=>$f2,$l3=>$f2],$context::nativeFiscalGroups($twoPacket));
foreach ([[$unpaid,$unpaid],[$unpaid2,$unpaid],[$unpaid,$f1],[$unpaid]] as $wrong) {
    $bad=$twoFee;$bad['fiscal_issue_plan']['unfunded_originals']=$wrong;
    rejects(static fn()=>Producer::plan($bad));
}
$bad=$twoPacket;$bad['source_documents'][3]['receipt_roots']=[$l1];
rejects(static fn()=>$context::nativeFiscalGroups($bad));
// V3 (without fees) uses the same exhaustive unpaid list.
$twoNoFeePlan=$mixedPlan;
$twoNoFeePlan['corrections'][$unpaid2]=$c(95);
$twoNoFeePlan['unfunded_originals']=[$f1,$unpaid2];
$twoNoFee=array_replace($mixed,['fiscal_issue_plan'=>$twoNoFeePlan]);
same($twoNoFeePlan,Producer::plan($twoNoFee));
echo "PASS V3/V5 multiple unpaid originals with independent correction and exact monetary exclusion\n";

// The partial route is explicitly manual, with every original already
// rectified. It must not impersonate a native full-funded plan.
$F=\Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution::class;
$p=$a;unset($p['fiscal_issue_plan'],$p['case_id'],$p['display'],$p['grants']);
$p['amounts']=['paid'=>5000,'price'=>6000,'fee'=>500,'due'=>1500,'refund'=>0,'treatment'=>'',
    'fee_prior'=>0,'fee_increment'=>500];
$p['parts']=[$l1=>3000,$l2=>2000];$p['roots']=[$l1=>$l1,$l2=>$l2];$p['reserve_parts']=[];
$p['baseline'][10]['before_cents']=5000;$p['fiscal_resolved']=true;$p['source_invoices']=[$f1,$f2];
$p['fiscal_plan']=$F::PARTIAL_MULTI_MODE;
$p['invoice_scope']=['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>[$l1=>['source_invoice'=>$f1,'destination_invoice'=>$slot],
    $l2=>['source_invoice'=>$f2,'destination_invoice'=>$slot]]];
$p['fiscal_documents']=['schema'=>Multi::PARTIAL_FEE_SCHEMA,'corrections'=>[
    $f1=>['rectification_invoice_uuid'=>id(101),'classification_event_uuid'=>id(102)],
    $f2=>['rectification_invoice_uuid'=>id(103),'classification_event_uuid'=>id(104)]],
    'replacements'=>[$slot=>6500],'fee_scope'=>['course_cents'=>6000,'fee_cents'=>500,'transferred_cents'=>5000,
        'fee_transfer_cents'=>0,'destination_idpag'=>1020]];
same(['price'=>6000,'prior'=>0,'increment'=>500,'total'=>6500],$F::feePlan($p));
$F::assertNewFeePolicy($p);same(null,$F::envelope($p));
same([$f1=>[$slot],$f2=>[$slot]],Handoff::envelope($p)['pairs']);
foreach ([
    ['source_invoices'=>[$f1,$f1]],['source_invoices'=>[$f2,$f1]],['source_invoices'=>[$f1]],
    ['fiscal_plan'=>'MANUAL_REPLACEMENT'],['reserve_parts'=>[$l1=>1]],['parts'=>[$l1=>5000]],
    ['baseline'=>[20=>['idpag'=>1021]]],
] as $patch)rejects(static fn()=>Handoff::envelope(array_replace($p,$patch)));
foreach ([['fee_transfer_cents'=>1],['transferred_cents'=>5001],['destination_idpag'=>0]] as $patch){
    $bad=$p;$bad['fiscal_documents']['fee_scope']=array_replace($p['fiscal_documents']['fee_scope'],$patch);
    rejects(static fn()=>Handoff::envelope($bad));
}
$bad=$p;$bad['amounts']['fee_prior']=100;$bad['amounts']['fee_increment']=400;
rejects(static fn()=>Handoff::envelope($bad));
echo "PASS V6 exact signed first-fee partial multi scope, reject mixed modes, reserves and changed fiscal parts\n";

// Physical receipt evidence must remain complete and dedicated before the
// approval can name this fiscal family. Neither the number of documents
// nor matching totals suffice to approve roots.
$pp=$feePacket;$pp['intent']['amounts']=$p['amounts']+['destination_paid'=>5000,'reserved_at_origin'=>0];
$pp['source_documents'][0]['issued_before_payment']=false;
$pp['source_documents'][0]['document_line_net_cents']=3000;
$pp['source_documents'][1]['issued_before_payment']=false;
$pp['source_documents'][1]['attributed_charge_cents']=2000;
$pp['source_documents'][1]['document_line_net_cents']=2000;
$pp['source_documents'][1]['receipt_roots']=[['root_movement_uuid'=>$l2,'uuid_payment'=>$payment,'line_id'=>2,'original_cents'=>2000]];
$pp['receipt_fiscal_groups'][1]=['current_invoice_uuid'=>$f2,'cents'=>2000,'lots'=>[$l2=>$entry($l2,$f2,2,2000)]];
same([$l1=>$f1,$l2=>$f2],$context::nativeFiscalGroups($pp,true));
foreach ([
    ['historical'=>true],['issued_before_payment'=>true],['document_line_net_cents'=>2001],['attributed_charge_cents'=>2001],
] as $patch){
    $bad=$pp;$bad['source_documents'][1]=array_replace($bad['source_documents'][1],$patch);
    rejects(static fn()=>$context::nativeFiscalGroups($bad,true));
}
$bad=$pp;$bad['receipt_fiscal_groups'][1]['lots'][$l2]['original_invoice']=$f1;
rejects(static fn()=>$context::nativeFiscalGroups($bad,true));
$bad=$pp;$bad['source_documents'][]=$pp['source_documents'][0];
rejects(static fn()=>$context::nativeFiscalGroups($bad,true));
echo "PASS V6 pre-approval physical receipt groups require exact nonhistorical receipt-only documents\n";

// V7: unpaid documents require rectification but are never receipt roots.
$mix=$p;
$mix['fiscal_plan']=$F::PARTIAL_MIXED_MODE;
$mix['source_invoices']=[$f1,$f2,$unpaid,$unpaid2];sort($mix['source_invoices'],SORT_STRING);
$mix['source_unfunded_invoices']=[$unpaid,$unpaid2];
$mix['fiscal_documents']['schema']=Multi::PARTIAL_MIXED_SCHEMA;
$mix['fiscal_documents']['unfunded_originals']=[$unpaid,$unpaid2];
$mix['fiscal_documents']['corrections']+=[$unpaid=>['rectification_invoice_uuid'=>id(105),'classification_event_uuid'=>id(106)],
    $unpaid2=>['rectification_invoice_uuid'=>id(107),'classification_event_uuid'=>id(108)]];
$sealed=Handoff::envelope($mix);
same([$f1=>[$slot],$f2=>[$slot]],$sealed['pairs']);
same([$unpaid,$unpaid2],$sealed['unfunded_originals']);
rejects(static fn()=>Multi::assertPair($sealed,$unpaid,$slot));
$portfolio=$mix+['source_price_cents'=>7200,'paid_cents'=>5000];
$F::assertPartialMultiPortfolio($portfolio,[$f1=>3000,$f2=>2000,$unpaid=>700,$unpaid2=>500]);
rejects(static fn()=>$F::assertPartialMultiPortfolio($portfolio,[$f1=>3000,$f2=>2000,$unpaid=>2000,$unpaid2=>201]));
rejects(static fn()=>$F::assertPartialMultiPortfolio($portfolio,[$f1=>3000,$f2=>1999,$unpaid=>700,$unpaid2=>500]));
foreach ([[],[$f1],[$unpaid,$unpaid],[$unpaid2,$unpaid],[$unpaid,id(999)],$mix['source_invoices']] as $wrong)
    rejects(static fn()=>Handoff::envelope(array_replace($mix,['source_unfunded_invoices'=>$wrong])));
$bad=$mix;$bad['invoice_scope']['by_lot'][$l2]['source_invoice']=$unpaid;
rejects(static fn()=>Handoff::envelope($bad));
$bad=$mix;$bad['fiscal_documents']['schema']=Multi::PARTIAL_FEE_SCHEMA;
rejects(static fn()=>Handoff::envelope($bad));
$mp=$pp;$mp['origin']['price_cents']=7200;
$unpaidDoc=['native_unfunded_original'=>true,'historical'=>false,'issued_before_payment'=>true,
    'status'=>'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE','document_line_status'=>'DIRECT_DOCUMENT_NET',
    'document_line_net_cents'=>700,'attributed_charge_cents'=>null,'receipt_roots'=>[],'uuid_factura'=>$unpaid];
$mp['source_documents'][]=$unpaidDoc;
$mp['source_documents'][]=array_replace($unpaidDoc,['uuid_factura'=>$unpaid2,'document_line_net_cents'=>500]);
same($F::partialMultiIdentity($mix),$context::partialMultiDocumentIdentity($mp,true));
rejects(static fn()=>$context::partialMultiDocumentIdentity($mp,false));
$bad=$mp;$bad['origin']['price_cents']=6199;
rejects(static fn()=>$context::partialMultiDocumentIdentity($bad,true));
$bad=$mp;$bad['source_documents'][2]['receipt_roots']=[$l1];
rejects(static fn()=>$context::partialMultiDocumentIdentity($bad,true));
$bad=$mp;$bad['source_documents'][2]['native_unfunded_original']=false;
same(true,$context::hasUnfundedCandidate($bad));
rejects(static fn()=>$context::partialMultiDocumentIdentity($bad,true));
// One paid + one unpaid is also a mixed family, not a single manual F1.
$single=$mp;$single['source_documents']=[$mp['source_documents'][0],$unpaidDoc];
$single['receipt_fiscal_groups']=[$mp['receipt_fiscal_groups'][0]];
$single['intent']['amounts']=array_replace($mp['intent']['amounts'],['paid'=>3000,'destination_paid'=>3000,'due'=>3500]);
$ids=[$f1,$unpaid];sort($ids,SORT_STRING);
same(['source_invoices'=>$ids,'source_unfunded_invoices'=>[$unpaid]],$context::partialMultiDocumentIdentity($single,true));
echo "PASS V7 mixed partial source family, exact funded sum and commercial cap; one or multiple paid and unpaid originals\n";
// Final independent approval cannot add, drop or swap the staged subset.
$facts=['academic'=>[],'receipt_scope_sha256'=>[],'fiscal_plan'=>$mix['fiscal_plan'],
    'source_invoices'=>$mix['source_invoices'],'source_unfunded_invoices'=>$mix['source_unfunded_invoices']];
$context::assertPaidFacts($facts,$facts);
$bad=$facts;unset($bad['source_unfunded_invoices']);
rejects(static fn()=>$context::assertPaidFacts($facts,$bad));
$bad=$facts;$bad['source_unfunded_invoices']=[$unpaid];
rejects(static fn()=>$context::assertPaidFacts($facts,$bad));
echo "PASS final paid approval binds staged funded/unfunded document identity\n";
