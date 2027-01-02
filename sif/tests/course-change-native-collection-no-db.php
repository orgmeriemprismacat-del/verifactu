<?php
declare(strict_types=1);
// No database, environment flags, signatures, or real fiscal/payment effects.
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\TransitionalCourseChangeCollectionEvidence as Evidence;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Academic;
use Prisma\Sif\Service\TransitionalCourseChangeFiscalProducer as Producer;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy as Routing;

function same(mixed $expect,mixed $actual):void {
    if($expect!==$actual)throw new RuntimeException('Unexpected native collection result: '.json_encode($actual));
}
function refuses(callable $fn):void {
    try {$fn();} catch (DomainException) {return;}
    throw new RuntimeException('Native collection negative case accepted');
}
function id(int $n):string {return sprintf('00000000-0000-4000-8000-%012d',$n);}
$origin=18;$destination=19;$idpag=1019;$key='cc2007:'.str_repeat('a',48);$digest=str_repeat('b',64);
$eventId=id(1);$operation=id(2);$a=id(3);$b=id(4);$x=id(5);$y=id(6);$m=id(7);$n=id(8);$receipt=id(9);$receipt2=id(10);
$event=['UUID_EVENT'=>$eventId,'IDEMPOTENCY_KEY'=>$key,'PREVIEW_FINGERPRINT'=>$digest,
    'FISCAL_ACTION'=>'RECTIFY_AND_REISSUE','ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS','STATUS'=>'COMPLETED',
    'SOURCE_ENROLLMENT_ID'=>$origin,'TARGET_ENROLLMENT_ID'=>$destination,'ACTOR_ID'=>'qa'];
$decision=['mode'=>'TRANSITIONAL_2007','invoice_scope'=>'UC071_EXISTING_INVOICE_SCOPE_V1','fiscal_action'=>'RECTIFY_AND_REISSUE',
    'target_enrollment_id'=>$destination,'uuid_operation'=>$operation,'approval_sha256'=>$digest,'fiscal_target_cents'=>9000,
    'fiscal_documents'=>['schema'=>'UC071_MULTI_FISCAL_HANDOFF_V1','replacements'=>[$x=>4000,$y=>5000]]];
$event['DECISION_JSON']=json_encode($decision,JSON_THROW_ON_ERROR);
$child=static fn(string $s,string $t,string $amount):array=>['input'=>['source_invoice'=>$s,'destination_invoice'=>$t,'amount'=>$amount]];
$batch=['course_event'=>$eventId,'approval_sha256'=>$digest,'children'=>[$m=>$child($a,$x,'30.00'),$n=>$child($b,$y,'20.00')],
    'manifest'=>['payload'=>['uuid_operation'=>$operation,'idempotency_key'=>$key,'id_insc_origin'=>$origin,
        'id_insc_destination'=>$destination,'amount'=>'50.00'],'groups'=>[
        ['proposal'=>['manifest'=>['lots'=>[['uuid_payment'=>$receipt],['uuid_payment'=>$receipt2]]]]]]]];
$plan=Projection::plan('TRANSFER',[
    ['movement_uuid'=>$m,'origin'=>$origin,'destination'=>$destination,'cents'=>3000],
    ['movement_uuid'=>$n,'origin'=>$origin,'destination'=>$destination,'cents'=>2000]],
    [$origin=>['idpag'=>1018,'before_cents'=>5000],$destination=>['idpag'=>$idpag,'before_cents'=>0]]);
$acks=[$origin=>id(11),$destination=>id(12)];
$journal=['plan'=>$plan,'acknowledged'=>true,'ack_events'=>$acks];
$phase=static fn(string $phase,string $result,array $body):array=>['PHASE'=>$phase,'RESULT'=>$result,'ACTOR_ID'=>'qa',
    'DETAILS_JSON'=>json_encode($body,JSON_THROW_ON_ERROR)];
$economic=['approval_sha256'=>$digest,'projection_operation'=>$plan['operation'],'projection_sha256'=>$plan['sha256'],'ack_events'=>$acks];
$academic=['approval_sha256'=>$digest,'target_enrollment_id'=>$destination,'economic_checkpoint_sha256'=>Academic::digest($economic),
    'web_closure_sha256'=>str_repeat('c',64),'moodle_ack_sha256'=>str_repeat('d',64)];
$phases=[$phase('CONFIRMATION','SUCCEEDED',['approval_sha256'=>$digest]),$phase('EVENT','COMMITTED',['target_enrollment_id'=>$destination]),
    $phase('ECONOMIC','ACKNOWLEDGED',$economic),$phase('ACADEMIC','COMPLETED',$academic),
    $phase('COMMUNICATIONS','COMPLETED',['academic_ack_sha256'=>Academic::digest($academic)])];
$move=static fn(string $uuid,string $s,string $t,string $amount):array=>['UUID_MOVEMENT'=>$uuid,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER',
    'ID_INSC_ORIGEN'=>$origin,'ID_INSC_DESTI'=>$destination,'IMPORT'=>$amount,'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null,
    'UUID_PAYMENT'=>null,'SOURCE_UUID_FACTURA'=>$s,'DESTINATION_UUID_FACTURA'=>$t];
$rows=[$move($m,$a,$x,'30.00'),$move($n,$b,$y,'20.00')];
$validate=static fn(array $e,array $ba,array $j,array $r,?int $pay=1019):array=>
    Evidence::validateNativeFiscal($destination,$pay,$e,$phases,$ba,$j,$r);
$proof=$validate($event,$batch,$journal,$rows);
same([$x=>3000,$y=>2000],$proof['native_transferred_by_invoice']);
same(5000,$proof['already_paid_cents']);
same(null,$proof['invoice_uuid']);
same(3000,Evidence::invoicePaid($proof,$x,0,4000));
same(2000,Evidence::invoicePaid($proof,$y,0,5000));
same(5000,Evidence::partitionMovements($rows,$proof)['transferred_cents']);
$invoices=[$x=>['TOTAL'=>'40.00'],$y=>['TOTAL'=>'50.00']];
Evidence::assertNativePortfolio($proof,$invoices,9000);
refuses(static fn()=>Evidence::assertNativePortfolio($proof,[$x=>['TOTAL'=>'90.00']],9000));
refuses(static fn()=>Evidence::invoicePaid($proof,$x,1001,4000));
refuses(static fn()=>Evidence::invoicePaid($proof,id(99),0,100));
$coverage=[['uuid_factura'=>$x,'issue_order'=>31,'covered_amount'=>'40.00','allocated_before'=>'30.00'],
    ['uuid_factura'=>$y,'issue_order'=>32,'covered_amount'=>'50.00','allocated_before'=>'20.00']];
$route=(new Routing())->plan('90.00','50.00','25.00',$coverage,$idpag,'TEST-ONLY');
same(null,$route['new_invoice_amount']);
same([['uuid_factura'=>$x,'amount'=>'10.00'],['uuid_factura'=>$y,'amount'=>'15.00']],$route['invoice_allocations']);
$direct=static fn(string $uuid,string $invoice,string $p,string $amount):array=>['UUID_MOVEMENT'=>$uuid,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
    'ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>$destination,'IMPORT'=>$amount,'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$p];
$new=id(30);$newMoves=[...$rows,$direct(id(31),$x,$new,'10.00'),$direct(id(32),$y,$new,'15.00')];
$alloc=static fn(string $i,string $p,string $amount):array=>['UUID_FACTURA'=>$i,'UUID_PAYMENT'=>$p,'IMPORT_ASSIGNAT'=>$amount,
    'TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT','IDPAG'=>$idpag,'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE'];
$allocs=[$alloc($x,$new,'10.00'),$alloc($y,$new,'15.00')];
Evidence::assertNativeDirectReceipts($proof,$newMoves,$allocs);
same(4000,Evidence::invoicePaid($proof,$x,1000,4000));
same(3500,Evidence::invoicePaid($proof,$y,1500,5000));
refuses(static fn()=>Evidence::assertNativeDirectReceipts($proof,$newMoves,[$alloc($x,$new,'15.00'),$alloc($y,$new,'10.00')]));
refuses(static fn()=>Evidence::assertNativeDirectReceipts($proof,$newMoves,[...$allocs,$alloc($x,$receipt,'1.00')]));
refuses(static fn()=>Evidence::assertNativeDirectReceipts($proof,$newMoves,[$allocs[0]]));
$bad=$event;$bad['STATUS']='COMMUNICATION_PENDING';refuses(static fn()=>$validate($bad,$batch,$journal,$rows));
$bad=$batch;$bad['approval_sha256']=str_repeat('e',64);refuses(static fn()=>$validate($event,$bad,$journal,$rows));
$bad=$rows;$bad[1]['DESTINATION_UUID_FACTURA']=$x;refuses(static fn()=>$validate($event,$batch,$journal,$bad));
refuses(static fn()=>$validate($event,$batch,$journal,[$rows[0]]));
refuses(static fn()=>$validate($event,$batch,$journal,$rows,2020));
$bad=$journal;$bad['acknowledged']=false;refuses(static fn()=>$validate($event,$batch,$bad,$rows));
// Multiple original F1s can converge on a single explicitly covered F1.
$single=$decision;$single['fiscal_documents']['replacements']=[$x=>9000];
$singleEvent=$event;$singleEvent['DECISION_JSON']=json_encode($single,JSON_THROW_ON_ERROR);
$singleBatch=$batch;$singleBatch['children'][$n]=$child($b,$x,'20.00');
$singleRows=[$rows[0],$move($n,$b,$x,'20.00')];
$singleProof=$validate($singleEvent,$singleBatch,$journal,$singleRows);
same($x,$singleProof['invoice_uuid']);
same(5000,Evidence::invoicePaid($singleProof,$x,0,9000));

$bad=$rows;$bad[1]=$direct($n,$y,$new,'20.00');refuses(static fn()=>$validate($event,$batch,$journal,$bad));
// Signed ordinary replacement portfolio: one positive attribution anchor
// per F1 even if all money was already paid. Existing CURS discount rows
// are eligible when unlinked, negative, and exactly reconciled.
$positive=static fn(string $total,string $discount='0.00'):array=>[
    'source_type'=>'INSCRIPCIO','source_id'=>(string)$destination,
    'total'=>$total,'discount_amount'=>$discount];
$discountLine=['source_type'=>null,'source_id'=>null,'total'=>'-10.00',
    'import_base'=>'0.00','discount_amount'=>'10.00'];
$payload=['totals'=>['total'=>'90.00'],'lines'=>[$positive('90.00')]];
$approval=['destination'=>$destination,'amounts'=>['paid'=>5000,'price'=>9000],
    'parts'=>[$m=>5000]];
$fiscalPlan=['replacements'=>[$x=>$payload],
    'by_lot'=>[$m=>['source_invoice'=>$a,'destination_invoice'=>$x]]];
$check=static fn(array $p,array $ap)=>Producer::assertCollectibleReplacements($ap,$p);
$check($fiscalPlan,$approval);
$discounted=$fiscalPlan;$discounted['replacements'][$x]['lines']=[$positive('100.00'),$discountLine];
$check($discounted,$approval); // partial payment of the 90 EUR net obligation
$full=$approval;$full['parts'][$m]=9000;$full['amounts']['paid']=9000;
$check($discounted,$full);
$bad=$fiscalPlan;$bad['replacements'][$x]['lines']=[$positive('45.00'),$positive('45.00')];
refuses(static fn()=>$check($bad,$approval));
refuses(static fn()=>$check($bad,$full)); // previously reached fiscal issuance
foreach ([
    ['source_type'=>'INSCRIPCIO','source_id'=>(string)$destination],
    ['source_type'=>'CURS'],['source_id'=>'other'],['total'=>'10.00'],
    ['discount_amount'=>'9.99'],['import_base'=>'1.00'],['uuid_operation_line'=>id(99)],
] as $patch) {
    $bad=$discounted;$bad['replacements'][$x]['lines'][1]=array_replace($discountLine,$patch);
    refuses(static fn()=>$check($bad,$approval));
}
$bad=$discounted;$bad['replacements'][$x]['totals']['total']='89.99';
refuses(static fn()=>$check($bad,$approval));
$bad=$fiscalPlan;$bad['replacements'][$x]['lines']=[$positive('90.00','10.00')];
refuses(static fn()=>$check($bad,$approval));
$check($bad,$full); // existing fully funded embedded discount stays valid
// A fully covered discounted F1 need not be rejected just because a second
// F1 in the same portfolio still needs direct collection.
$portfolio=['replacements'=>[
    $x=>['totals'=>['total'=>'40.00'],'lines'=>[$positive('40.00','10.00')]],
    $y=>['totals'=>['total'=>'50.00'],'lines'=>[$positive('50.00')]]],
    'by_lot'=>[$m=>['source_invoice'=>$a,'destination_invoice'=>$x],
        $n=>['source_invoice'=>$b,'destination_invoice'=>$y]]];
$ap=$approval;$ap['parts']=[$m=>4000,$n=>1000];
$check($portfolio,$ap);
$ap['parts']=[$m=>3000,$n=>2000];refuses(static fn()=>$check($portfolio,$ap));
echo "PASS native multi-F1 collection, exact direct receipts and rejection matrix\n";

// Fully covered first native management fee must not create another charge.
// Same genuine child history; the new F1 covers tuition + separate fee.
$feeDecision=$single;
$feeDecision['fiscal_target_cents']=5000;
$feeDecision['management_fee_breakdown']=['price'=>4500,'prior'=>0,'increment'=>500,'total'=>5000];
$feeDecision['fiscal_documents']=['schema'=>'UC071_MULTI_FISCAL_HANDOFF_V4',
    'replacements'=>[$x=>5000],'fee_scope'=>['course_cents'=>4500,'fee_cents'=>500],
    'fee_line_id'=>35,'fee_lines_sha256'=>str_repeat('a',64)];
$feeEvent=$event;$feeEvent['DECISION_JSON']=json_encode($feeDecision,JSON_THROW_ON_ERROR);
$feeProof=$validate($feeEvent,$singleBatch,$journal,$singleRows);
same(5000,$feeProof['already_paid_cents']);
same(5000,Evidence::invoicePaid($feeProof,$x,0,5000));
Evidence::assertNativeDirectReceipts($feeProof,$singleRows,[]);
refuses(static fn()=>Evidence::invoicePaid($feeProof,$x,1,5000));
foreach ([
    ['fee_line_id'=>0],['fee_lines_sha256'=>''],['fee_scope'=>['course_cents'=>4501,'fee_cents'=>499]],
    ['schema'=>'UC071_MULTI_FISCAL_HANDOFF_V3'],
] as $patch) {
    $bad=$feeDecision;$bad['fiscal_documents']=array_replace($bad['fiscal_documents'],$patch);
    $e=$event;$e['DECISION_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
    refuses(static fn()=>$validate($e,$singleBatch,$journal,$singleRows));
}
$bad=$feeDecision;$bad['fiscal_target_cents']=5100;$bad['management_fee_breakdown']['total']=5100;
$bad['management_fee_breakdown']['increment']=600;$bad['fiscal_documents']['fee_scope']['fee_cents']=600;
$bad['fiscal_documents']['replacements'][$x]=5100;
$e=$event;$e['DECISION_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
refuses(static fn()=>$validate($e,$singleBatch,$journal,$singleRows));
echo "PASS native V4 collection evidence, full coverage and rejection of altered or underfunded fees\n";

// V5 preserves the fully funded V4 collection contract while proving
// the distinct original UC004 document had no receipt of its own.
$unpaid='00000000-0000-4000-8000-000000000091';
$feeMixed=$feeDecision;
$feeMixed['fiscal_documents']=array_replace($feeDecision['fiscal_documents'],[
    'schema'=>'UC071_MULTI_FISCAL_HANDOFF_V5','unfunded_originals'=>[$unpaid],
    'unfunded_sha256'=>str_repeat('b',64),
    'corrections'=>[
        $a=>['rectification_invoice_uuid'=>id(80),'classification_event_uuid'=>id(81)],
        $b=>['rectification_invoice_uuid'=>id(82),'classification_event_uuid'=>id(83)],
        $unpaid=>['rectification_invoice_uuid'=>id(92),'classification_event_uuid'=>id(93)]],
    'pairs'=>[$a=>[$x],$b=>[$x]],'reserve_by_lot'=>[],
]);
$e=$event;$e['DECISION_JSON']=json_encode($feeMixed,JSON_THROW_ON_ERROR);
$proof=$validate($e,$singleBatch,$journal,$singleRows);
same(5000,$proof['already_paid_cents']);
Evidence::assertNativeDirectReceipts($proof,$singleRows,[]);
refuses(static fn()=>Evidence::invoicePaid($proof,$x,1,5000));
foreach ([
    ['unfunded_originals'=>[]],['unfunded_sha256'=>''],['corrections'=>[]],
    ['pairs'=>[$unpaid=>[$x]]],['pairs'=>[$a=>[$x]]],['reserve_by_lot'=>['lot'=>$unpaid]],
    ['schema'=>'UC071_MULTI_FISCAL_HANDOFF_V4'],
] as $patch) {
    $bad=$feeMixed;$bad['fiscal_documents']=array_replace($bad['fiscal_documents'],$patch);
    $e=$event;$e['DECISION_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
    refuses(static fn()=>$validate($e,$singleBatch,$journal,$singleRows));
}
$e=$event;$e['DECISION_JSON']=json_encode($feeMixed,JSON_THROW_ON_ERROR);
$badBatch=$singleBatch;$badBatch['children'][$m]=$child($unpaid,$x,'30.00');
$badRows=[$move($m,$unpaid,$x,'30.00'),$singleRows[1]];
refuses(static fn()=>$validate($e,$badBatch,$journal,$badRows));
echo "PASS native V5 collection seal and no new charge; reject missing unpaid proof or fabricated receipt\n";

// Multiple individually reconciled unpaid original F1s retain the same
// collection proof without allowing any of them to fund the destination.
$unpaid2=id(94);
$feeMixed2=$feeMixed;
$feeMixed2['fiscal_documents']['unfunded_originals']=[$unpaid,$unpaid2];
$feeMixed2['fiscal_documents']['corrections'][$unpaid2]=[
    'rectification_invoice_uuid'=>id(95),'classification_event_uuid'=>id(96)];
$e=$event;$e['DECISION_JSON']=json_encode($feeMixed2,JSON_THROW_ON_ERROR);
same(5000,$validate($e,$singleBatch,$journal,$singleRows)['already_paid_cents']);
foreach ([[$unpaid,$unpaid],[$unpaid2,$unpaid],[$unpaid,$a],[$unpaid,id(99)]] as $wrong) {
    $bad=$feeMixed2;$bad['fiscal_documents']['unfunded_originals']=$wrong;
    $e=$event;$e['DECISION_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
    refuses(static fn()=>$validate($e,$singleBatch,$journal,$singleRows));
}
$e=$event;$e['DECISION_JSON']=json_encode($feeMixed2,JSON_THROW_ON_ERROR);
$badBatch=$singleBatch;$badBatch['children'][$m]=$child($unpaid2,$x,'30.00');
$badRows=[$move($m,$unpaid2,$x,'30.00'),$singleRows[1]];
refuses(static fn()=>$validate($e,$badBatch,$journal,$badRows));
echo "PASS V5 multiple unpaid originals excluded from PAY coverage\n";

// V6: same 50.00 transferred receipts, 65.00 actual UC004 obligation,
// first fee still unpaid. PAY must collect 15.00, not 65.00 a second time.
$partial=$feeMixed;
$partial['fiscal_target_cents']=6500;
$partial['management_fee_breakdown']=['price'=>6000,'prior'=>0,'increment'=>500,'total'=>6500];
$partial['fiscal_documents']=[
    'schema'=>'UC071_MULTI_FISCAL_HANDOFF_V6','replacements'=>[$x=>6500],
    'corrections'=>[$a=>$feeMixed['fiscal_documents']['corrections'][$a],$b=>$feeMixed['fiscal_documents']['corrections'][$b]],
    'pairs'=>[$a=>[$x],$b=>[$x]],'fee_scope'=>['course_cents'=>6000,'fee_cents'=>500,
        'transferred_cents'=>5000,'fee_transfer_cents'=>0,'destination_idpag'=>$idpag],
    'course_line_id'=>34,'fee_line_id'=>35,'fee_lines_sha256'=>str_repeat('a',64)];
$e=$event;$e['DECISION_JSON']=json_encode($partial,JSON_THROW_ON_ERROR);
$proof=$validate($e,$singleBatch,$journal,$singleRows);
same(true,$proof['partial_multi_fee']);
same(5000,$proof['already_paid_cents']);
same(5000,Evidence::invoicePaid($proof,$x,0,6500));
same(6500,Evidence::invoicePaid($proof,$x,1500,6500));
refuses(static fn()=>Evidence::invoicePaid($proof,$x,1501,6500));
$one=$alloc($x,$new,'15.00');
$pending=Evidence::priorFeeAllocations($proof,$singleRows,[$one],$new);
same([],$pending);
Evidence::assertNativeDirectReceipts($proof,$singleRows,$pending);
$feeDirect=$direct(id(97),$x,$new,'15.00')+['ID_FACTURA_LINIA'=>34];
$proof['fee_collection']['direct_by_payment']=Evidence::feeDirectMovements($proof,$singleRows);
Evidence::assertFeeReceipt($proof,$new,1500,[$one]);
refuses(static fn()=>Evidence::assertFeeReceipt($proof,$new,1500,[$one,$one]));
refuses(static fn()=>Evidence::assertFeeReceipt($proof,$receipt,1500,[$alloc($x,$receipt,'15.00')]));
refuses(static fn()=>Evidence::priorFeeAllocations($proof,$singleRows,[$one,$one],$new));
refuses(static fn()=>Evidence::priorFeeAllocations($proof,$singleRows,[$alloc($x,$receipt,'15.00')],$receipt));
same([$new=>1500],Evidence::feeDirectMovements($proof,[...$singleRows,$feeDirect]));
Evidence::assertNativeDirectReceipts($proof,[...$singleRows,$feeDirect],[$one]);
$wrongType=$one;$wrongType['TIPUS_ASSIGNACIO']='INVOICE_PAYMENT';
refuses(static fn()=>Evidence::assertNativeDirectReceipts($proof,[...$singleRows,$feeDirect],[$wrongType]));

same([$one],Evidence::priorFeeAllocations($proof,[...$singleRows,$feeDirect],[$one],$new));
foreach ([
    ['fee_transfer_cents'=>1],['destination_idpag'=>1018],['transferred_cents'=>4999],
] as $patch) {
    $bad=$partial;$bad['fiscal_documents']['fee_scope']=array_replace($bad['fiscal_documents']['fee_scope'],$patch);
    $be=$event;$be['DECISION_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
    refuses(static fn()=>$validate($be,$singleBatch,$journal,$singleRows));
}
foreach ([
    ['course_line_id'=>35],['pairs'=>[$a=>[$x]]],['reserve_by_lot'=>[]],
    ['corrections'=>[$a=>$partial['fiscal_documents']['corrections'][$a],id(98)=>$partial['fiscal_documents']['corrections'][$b]]],
] as $patch) {
    $bad=$partial;$bad['fiscal_documents']=array_replace($bad['fiscal_documents'],$patch);
    $be=$event;$be['DECISION_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
    refuses(static fn()=>$validate($be,$singleBatch,$journal,$singleRows));
}
// Course covered, 2.00 of fee covered, 3.00 only to pay.
$partial['fiscal_target_cents']=5300;
$partial['management_fee_breakdown']=['price'=>4800,'prior'=>0,'increment'=>500,'total'=>5300];
$partial['fiscal_documents']['replacements']=[$x=>5300];
$partial['fiscal_documents']['fee_scope']=array_replace($partial['fiscal_documents']['fee_scope'],['course_cents'=>4800,'fee_transfer_cents'=>200]);
$e=$event;$e['DECISION_JSON']=json_encode($partial,JSON_THROW_ON_ERROR);
$proof=$validate($e,$singleBatch,$journal,$singleRows);
same(5300,Evidence::invoicePaid($proof,$x,300,5300));
refuses(static fn()=>Evidence::invoicePaid($proof,$x,301,5300));
echo "PASS V6 multi-original partially funded first fee, pending receipt callback, replay and fee-only remainder\n";

// V7 adds real unpaid proof without altering V6 pending fee collection.
$mix=$partial;
$mix['fiscal_documents']['schema']='UC071_MULTI_FISCAL_HANDOFF_V7';
$mix['fiscal_documents']['corrections']+=array_intersect_key($feeMixed2['fiscal_documents']['corrections'],array_fill_keys([$unpaid,$unpaid2],true));
$mix['fiscal_documents']['unfunded_originals']=[$unpaid,$unpaid2];
$mix['fiscal_documents']['unfunded_sha256']=str_repeat('b',64);
$e=$event;$e['DECISION_JSON']=json_encode($mix,JSON_THROW_ON_ERROR);
$proof=$validate($e,$singleBatch,$journal,$singleRows);
same(5000,$proof['already_paid_cents']);
same(5300,Evidence::invoicePaid($proof,$x,300,5300));
refuses(static fn()=>Evidence::invoicePaid($proof,$x,301,5300));
foreach ([['unfunded_originals'=>[]],['unfunded_originals'=>[$unpaid]],['unfunded_sha256'=>''],
    ['unfunded_originals'=>[$a,$unpaid]],['reserve_by_lot'=>[]],['pairs'=>[$a=>[$x],$unpaid=>[$x]]],
    ['schema'=>'UC071_MULTI_FISCAL_HANDOFF_V6']] as $patch){
    $bad=$mix;$bad['fiscal_documents']=array_replace($bad['fiscal_documents'],$patch);
    $be=$event;$be['DECISION_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
    refuses(static fn()=>$validate($be,$singleBatch,$journal,$singleRows));
}
$badBatch=$singleBatch;$badBatch['children'][$m]=$child($unpaid,$x,'30.00');
$badRows=[$move($m,$unpaid,$x,'30.00'),$singleRows[1]];
refuses(static fn()=>$validate($e,$badBatch,$journal,$badRows));
echo "PASS V7 PAY excludes all unfunded originals and collects only the real remaining fee\n";
