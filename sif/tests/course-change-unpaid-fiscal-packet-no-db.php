<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeUnpaidFiscalPacket as Packet;
use Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution as Fiscal;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Service\TransitionalCourseChangeUnpaidFiscalEvent as Event;
use Prisma\Sif\Service\TransitionalCourseChangeUnpaidFiscalOwner as Owner;
use Prisma\Sif\Service\TransitionalCourseChangeCollectionEvidence as Collection;
use Prisma\Sif\Service\TransitionalCourseChangeDestinationLink as Link;
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Academic;
use Prisma\Sif\Service\TransitionalCourseChangeMoodleCheckpoint as Moodle;
use Prisma\Sif\Service\TransitionalCourseChangeNoticeCompletion as Close;

require_once __DIR__.'/../src/autoload.php';

$n=0;
$ok=static function(Closure $f)use(&$n):void{$f();++$n;};
$reject=static function(Closure $f)use(&$n):void {
    try {$f();} catch (DomainException|JsonException) {++$n;return;}
    throw new RuntimeException('Unsafe unpaid fiscal packet accepted');
};
$k='cc2007:'.str_repeat('a',48);$actor='secretaria';
$from='11111111-1111-4111-8111-111111111111';$to='22222222-2222-4222-8222-222222222222';
$o=['enrollment_id'=>10,'idpag'=>101,'payment_cents'=>0,'price_cents'=>6000,'state'=>'0'];
$d=['enrollment_id'=>20,'idpag'=>202,'payment_cents'=>0,'price_cents'=>9500];
$r=['actor'=>$actor,'operation_key'=>$k,'input_hash'=>str_repeat('a',64)];
$s=['schema'=>'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1','origin'=>10,'actor'=>$actor,
    'operation_key'=>$k,'source_idpag'=>101,'paid_cents'=>0,'source_price_cents'=>6000,
    'destination_price_cents'=>9500,'source_edition'=>[2026,'11','ORIG'],'target_edition'=>[2026,'12','DEST'],
    'requires_invoice_scope'=>true,'fee_prior_cents'=>500,'fee_increment_cents'=>1000,
    'fiscal_plan'=>'MANUAL_UNPAID_NEW','source_invoice'=>null];
$m=['price'=>8000,'fee'=>1500,'paid'=>0,'due'=>9500,'fee_prior'=>500,'fee_increment'=>1000,
    'destination_paid'=>0,'reserved_at_origin'=>0,'refund'=>0,'treatment'=>''];
$i=['amounts'=>$m,'input'=>['target'=>['year'=>2026,'month'=>'12','course'=>'DEST'],'draft'=>['reason'=>'Fixture']]];
$hash=Binding::digest($s);$snapshot=str_repeat('b',64);
$reservation=['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$k,'origin'=>10,'actor'=>$actor,
 'source_idpag'=>101,'reserved_idpag'=>202,'request_hash'=>$hash,'snapshot_hash'=>$snapshot];
$stage=['schema'=>'UC071_STAGE_PROOF_V1','destination'=>20,'destination_idpag'=>202,
    'reservation_sha256'=>Binding::digest($reservation),'evidence_ref'=>'fixture-proof'];
$j=['phase'=>'PAID_DESTINATION_STAGED','actor'=>$actor,'source_id'=>10,'target_id'=>20,'old_idpag'=>101,
    'new_idpag'=>202,'request_hash'=>$hash,'snapshot_hash'=>$snapshot,
    'paid_preparation'=>json_encode(['scope'=>$s,'reserved_idpag'=>202],JSON_THROW_ON_ERROR),
    'paid_stage'=>json_encode($stage,JSON_THROW_ON_ERROR)];
$actual=Packet::staged($j,$r,$i,$o,$d);
$ok(function()use($actual,$s,$stage):void {
    if ($actual!==['unpaid_preparation_scope'=>$s,'unpaid_stage'=>$stage]) throw new RuntimeException('Wrong scope');
});
foreach (['phase'=>'PAID_PAY_BLOCKED','actor'=>'other','source_id'=>20,'target_id'=>10,'old_idpag'=>202,
    'new_idpag'=>101,'request_hash'=>str_repeat('c',64),'snapshot_hash'=>str_repeat('d',64)] as $f=>$v)
    $reject(fn()=>Packet::staged(array_replace($j,[$f=>$v]),$r,$i,$o,$d));
foreach (['destination'=>21,'destination_idpag'=>203,'reservation_sha256'=>str_repeat('c',64),
    'evidence_ref'=>"bad\nref"] as $f=>$v)
    $reject(fn()=>Packet::staged(array_replace($j,['paid_stage'=>json_encode(array_replace($stage,[$f=>$v]),JSON_THROW_ON_ERROR)]),$r,$i,$o,$d));
foreach (['payment_cents'=>1,'price_cents'=>9499,'idpag'=>101] as $f=>$v)
    $reject(fn()=>Packet::staged($j,$r,$i,$o,array_replace($d,[$f=>$v])));
foreach (['price'=>7999,'fee'=>1499,'paid'=>1,'due'=>9499,'destination_paid'=>1,
    'reserved_at_origin'=>1,'refund'=>1,'treatment'=>'RETURN','fee_prior'=>501,'fee_increment'=>999] as $f=>$v)
    $reject(fn()=>Packet::staged($j,$r,array_replace($i,['amounts'=>array_replace($m,[$f=>$v])]),$o,$d));

$academic=['source_state'=>'0','source_perenne'=>'0','source_identity_sha256'=>str_repeat('1',64),
    'destination_identity_sha256'=>str_repeat('2',64),'moodle_plan_sha256'=>str_repeat('3',64),
    'preparation_request_hash'=>$hash,'preparation_snapshot_hash'=>$snapshot,'reason'=>'Fixture'];
$p=['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'INDEPENDENT_APPROVAL_REQUIRED',
    'operation_key'=>$k,'actor'=>$actor,'origin'=>$o,'destination'=>$d,'input_hash'=>$r['input_hash'],'intent'=>$i,
    'preparation_phase'=>'PAID_DESTINATION_STAGED','stage_sha256'=>Binding::digest($stage),
    'unpaid_no_money'=>true,'receipt_candidates'=>[],'unresolved_lots'=>[],'reservations'=>[],
    'destination_reservations'=>[],'notice_data_sha256'=>str_repeat('e',64),'unpaid_academic'=>$academic]+$actual;
$a=['schema'=>'UC071_UNPAID_FISCAL_FINAL_V1','origin_kind'=>'COURSE_CHANGE','approved'=>true,
    'actor'=>$actor,'operation_key'=>$k,'request_input_hash'=>$r['input_hash'],'origin'=>10,'destination'=>20,
    'source_idpag'=>101,'destination_idpag'=>202,'stage_sha256'=>$p['stage_sha256'],'prepared_scope_sha256'=>$hash,
    'fiscal_resolved'=>true,'requires_invoice_scope'=>true,'fiscal_action'=>'NONE','notice_data_sha256'=>str_repeat('e',64),
    'academic'=>$academic,'amounts'=>array_intersect_key($m,array_flip(['price','fee','paid','due','fee_prior','fee_increment'])),
    'unpaid_fiscal_resolution'=>['schema'=>'UC071_UNPAID_FISCAL_RESOLUTION_V1','source_invoice'=>null,
        'destination_invoice'=>$to,'destination_fee_line_id'=>22]];
$ok(fn()=>Packet::assertFinal($p,$a));
$unsigned=Packet::unsignedCandidate($p,$a['unpaid_fiscal_resolution']);
$ok(function()use($unsigned,$a):void{
    if (array_key_exists('approved',$unsigned)||Binding::digest($unsigned+['approved'=>true])!==Binding::digest($a))
        throw new RuntimeException('Candidate must be unsigned and exact');
});
$discovered=$p+['unpaid_fiscal_candidate'=>$unsigned];
$ok(fn()=>Packet::assertFinal($discovered,$a));
$reject(fn()=>Packet::assertFinal($discovered,array_replace($a,['unpaid_fiscal_resolution'=>array_replace(
    $a['unpaid_fiscal_resolution'],['destination_invoice'=>$from])])));
$reject(fn()=>Packet::assertFinal($discovered,$a+['external_claim'=>'unsupported']));
$reject(fn()=>Packet::assertFinal(array_replace($discovered,['unpaid_fiscal_candidate'=>null]),$a));
$reject(fn()=>Packet::unsignedCandidate(array_replace($p,['status'=>'AWAITING_FISCAL_DOCUMENTS']),$a['unpaid_fiscal_resolution']));
// Renewal makes the original unsigned content available; no new
// business authorization or changed fiscal documents are accepted.
$renewal=['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'INDEPENDENT_RENEWAL_REQUIRED',
    'operation_key'=>$k,'actor'=>$actor,'event'=>'33333333-3333-4333-8333-333333333333',
    'preparation_phase'=>'PAID_DESTINATION_STAGED','sif_status'=>'ACADEMIC_PENDING',
    'previous_issued'=>1000,'previous_expires'=>1900,'original_approval_sha256'=>Binding::digest($a),
    'event_approval_sha256'=>str_repeat('8',64),'commercial_sha256'=>str_repeat('9',64),
    'academic_sha256'=>null,'moodle_sha256'=>null,'notice_sha256'=>null,'unpaid_fiscal_candidate'=>$unsigned];
$ok(fn()=>Packet::assertRenewalCandidate($renewal,$a));
$mid=array_replace($renewal,['preparation_phase'=>'PAID_MOODLE_PENDING','academic_sha256'=>str_repeat('1',64)]);
$ok(fn()=>Packet::assertRenewalCandidate($mid,$a));
$ack=array_replace($mid,['preparation_phase'=>'PAID_MOODLE_ACKNOWLEDGED','moodle_sha256'=>str_repeat('2',64)]);
$ok(fn()=>Packet::assertRenewalCandidate($ack,$a));
$done=array_replace($ack,['sif_status'=>'COMPLETED','notice_sha256'=>str_repeat('3',64)]);
$ok(fn()=>Packet::assertRenewalCandidate($done,$a));
foreach (['schema'=>'OTHER','status'=>'INDEPENDENT_APPROVAL_REQUIRED','actor'=>'other',
    'operation_key'=>'cc2007:'.str_repeat('b',48),'event'=>'not-uuid','preparation_phase'=>'COMPLETE',
    'sif_status'=>'COMMUNICATION_PENDING','previous_expires'=>1901,'original_approval_sha256'=>str_repeat('0',64),
    'event_approval_sha256'=>'missing','commercial_sha256'=>null,'academic_sha256'=>str_repeat('1',64),
    'moodle_sha256'=>str_repeat('2',64),'unpaid_fiscal_candidate'=>$a] as $f=>$v)
    $reject(fn()=>Packet::assertRenewalCandidate(array_replace($renewal,[$f=>$v]),$a));
$reject(fn()=>Packet::assertRenewalCandidate(array_replace($done,['notice_sha256'=>null]),$a));
$reject(fn()=>Packet::assertRenewalCandidate($renewal,$a+['event'=>$renewal['event']]));
$reject(fn()=>Packet::assertRenewalCandidate($renewal,$a+['parts'=>[]]));
$reject(fn()=>Packet::assertRenewalCandidate($renewal,array_replace($a,['source_idpag'=>102])));
$reject(fn()=>Packet::assertRenewalCandidate($renewal,array_replace($a,['amounts'=>array_replace($a['amounts'],['fee'=>1501])])));
$reject(fn()=>Packet::assertRenewalCandidate($renewal,array_replace($a,['unpaid_fiscal_resolution'=>array_replace(
    $a['unpaid_fiscal_resolution'],['destination_invoice'=>$from])])));
$sourceLines=[['ID'=>'21','CONCEPTE'=>'Curs','TOTAL'=>'80.00','DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'20'],
    ['ID'=>'22','CONCEPTE'=>'Despeses de gestió acumulades','TOTAL'=>'15.00','DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>null,'SOURCE_ID'=>null]];
$ok(function()use($sourceLines):void {
    if (Fiscal::identifyFeeLine($sourceLines,20,8000,1500,true)!==22) throw new RuntimeException('Wrong discovered fee line');
    if (Fiscal::identifyFeeLine(array_reverse($sourceLines),20,8000,1500,true)!==22) throw new RuntimeException('Unstable fee identity');
});
$reject(fn()=>Fiscal::identifyFeeLine($sourceLines,10,8000,1500,true));
$reject(fn()=>Fiscal::identifyFeeLine($sourceLines,20,8000,1499,true));
$reject(fn()=>Fiscal::identifyFeeLine(array_merge($sourceLines,[array_replace($sourceLines[1],['ID'=>'23'])]),20,8000,1500,true));
$reject(fn()=>Fiscal::identifyFeeLine([$sourceLines[0],array_replace($sourceLines[1],['SOURCE_ID'=>'20','SOURCE_TYPE'=>'INSCRIPCIO'])],20,8000,1500,true));
$reject(fn()=>Fiscal::identifyFeeLine([$sourceLines[0],array_replace($sourceLines[1],['CONCEPTE'=>'Curs'])],20,8000,1500,true));
$reject(fn()=>Fiscal::identifyFeeLine([$sourceLines[0],array_replace($sourceLines[1],['DESC_IMPORT'=>'1.00'])],20,8000,1500,true));
$original=['UUID_EVENT'=>$from,'evidence_status'=>'SUCCEEDED'];$reused=['UUID_EVENT'=>$to,'evidence_status'=>'REUSED'];
$ok(function()use($original,$reused):void{
    if (Fiscal::originalEvidence([$reused,$original],'SUCCEEDED','REUSED','UUID_EVENT')!==$original
        ||Fiscal::originalEvidence([$reused],'SUCCEEDED','REUSED','UUID_EVENT')!==$reused)
        throw new RuntimeException('Canonical rectification reference differs');
});
foreach ([[],[$original,$original],[$original,array_replace($reused,['evidence_status'=>'SUCCEEDED'])],
    [$reused,array_replace($original,['evidence_status'=>'REUSED'])],
    [array_replace($original,['UUID_EVENT'=>'bad'])]] as $rows)
    $reject(fn()=>Fiscal::originalEvidence($rows,'SUCCEEDED','REUSED','UUID_EVENT'));

foreach (['actor'=>'other','destination'=>10,'source_idpag'=>202,'destination_idpag'=>101,
    'stage_sha256'=>str_repeat('c',64),'request_input_hash'=>str_repeat('c',64),'prepared_scope_sha256'=>str_repeat('c',64),
    'fiscal_resolved'=>false,'fiscal_action'=>'RECTIFY','requires_invoice_scope'=>false,'notice_data_sha256'=>str_repeat('f',64),'academic'=>[],
    'event'=>null,'parts'=>[],'reserve_parts'=>[],'uuid_operation'=>null] as $f=>$v)
    $reject(fn()=>Packet::assertFinal($p,array_replace($a,[$f=>$v])));
foreach (['unpaid_no_money'=>false,'receipt_candidates'=>['lot'],'unresolved_lots'=>['lot'],
    'reservations'=>['refund'],'destination_reservations'=>['refund']] as $f=>$v)
    $reject(fn()=>Packet::assertFinal(array_replace($p,[$f=>$v]),$a));
foreach (['price'=>8001,'fee'=>1501,'paid'=>1,'due'=>9499,'fee_prior'=>0,'fee_increment'=>1500,'refund'=>0] as $f=>$v)
    $reject(fn()=>Packet::assertFinal($p,array_replace($a,['amounts'=>array_replace($a['amounts'],[$f=>$v])])));
foreach (['source_state'=>'1','source_perenne'=>'1','source_identity_sha256'=>str_repeat('f',64),
    'destination_identity_sha256'=>str_repeat('f',64),'moodle_plan_sha256'=>str_repeat('f',64),
    'preparation_request_hash'=>str_repeat('f',64),'preparation_snapshot_hash'=>str_repeat('f',64),'reason'=>'Other'] as $f=>$v)
    $reject(fn()=>Packet::assertFinal($p,array_replace($a,['academic'=>array_replace($academic,[$f=>$v])])));
$bad=$a;$bad['unpaid_fiscal_resolution']['source_invoice']=$from;
$reject(fn()=>Packet::assertFinal($p,$bad));


// Zero-money event and consumer. All values are synthetic, no DB,
 // no signing or actual payment, Moodle, transport or fiscal write.
$bound=Packet::bind($a,$j);
$ok(function()use($bound,$s,$j):void{
    if (Packet::jobScope($bound,$j)!==$s) throw new RuntimeException('Scope changed');
});
$reject(fn()=>Packet::bind($a,array_replace($j,['new_idpag'=>203])));
$reject(fn()=>Packet::bind($a,array_replace($j,['snapshot_hash'=>str_repeat('f',64)])));
$event='33333333-3333-4333-8333-333333333333';
$bound['event']=$event;
$fiscal=['invoice_uuid'=>$to,'course_price_cents'=>8000,'fee_prior_cents'=>500,
    'fee_increment_cents'=>1000,'total_cents'=>9500,'course_line_id'=>21,'fee_line_id'=>22];
$decision=Event::decision($bound,$fiscal);
$cp=Event::checkpoint($decision);
$closure=Owner::closure($bound,$j,$cp);
$context=Owner::context($bound,$decision);
$ok(function()use($decision,$cp,$fiscal,$closure,$context):void {
    if ($decision['commercial']['paid_cents']!==0||$cp['paid_cents']!==0
        ||array_key_exists('uuid_operation',$decision)||array_key_exists('parts',$decision)
        ||$decision['commercial']['fiscal']!==$fiscal||$context['projection_sha256']!==$decision['commercial_sha256']
        ||$context['destination_paid_cents']!==0||$context['fee_cents']!==1500
        ||$closure['checkpoint_sha256']!==Academic::digest($cp)) throw new RuntimeException('Invented monetary operation');
});
foreach (['invoice_uuid'=>$from,'total_cents'=>9499,'fee_line_id'=>21,'course_line_id'=>22] as $f=>$v)
    $reject(fn()=>Event::decision($bound,array_replace($fiscal,[$f=>$v])));
$makePhase=static fn(string $phase,string $result,array $v):array=>['PHASE'=>$phase,'RESULT'=>$result,
    'ACTOR_ID'=>$actor,'DETAILS_JSON'=>json_encode($v,JSON_THROW_ON_ERROR)];
$phases=[$makePhase('CONFIRMATION','SUCCEEDED',['approval_sha256'=>$decision['approval_sha256']]),
    $makePhase('EVENT','COMMITTED',['target_enrollment_id'=>20]),$makePhase('ECONOMIC','SKIPPED',$cp)];
$row=['UUID_EVENT'=>$event,'ACTOR_ID'=>$actor,'IDEMPOTENCY_KEY'=>$k,'SOURCE_ENROLLMENT_ID'=>10,
    'TARGET_ENROLLMENT_ID'=>20,'STATUS'=>'ACADEMIC_PENDING','SOURCE_COURSE'=>'ORIG','TARGET_COURSE'=>'DEST',
    'ECONOMIC_ACTION'=>'COLLECT_DIFFERENCE','FISCAL_ACTION'=>'NONE','PREVIEW_FINGERPRINT'=>$decision['approval_sha256'],
    'DECISION_JSON'=>json_encode($decision,JSON_THROW_ON_ERROR)];
$ok(fn()=>Event::validate($row,$phases,20,202,$bound,false));
$reject(fn()=>Event::validate($row,$phases,20,202)); // no checkout before academic ACK
$academicAck=['target_enrollment_id'=>20,'approval_sha256'=>$decision['approval_sha256'],
    'economic_checkpoint_sha256'=>$closure['checkpoint_sha256'],'web_closure_sha256'=>Academic::digest($closure),
    'moodle_ack_sha256'=>str_repeat('f',64)];
$phases[]=$makePhase('ACADEMIC','COMPLETED',$academicAck);
$row['STATUS']='COMMUNICATION_PENDING';
$ok(fn()=>Event::validate($row,$phases,20,202,$bound));
$proof=Event::collectionProof(Event::validate($row,$phases,20,202),$event);
$ok(function()use($proof,$to):void {
    if ($proof['already_paid_cents']!==0||$proof['movement_uuids']!==[]||$proof['zero_fiscal']!==true
        ||Collection::partitionMovements([],$proof)!==['direct'=>[],'transferred_cents'=>0]
        ||Collection::invoicePaid($proof,$to,4000,9500)!==4000
        ||Collection::feeReceiptCapacity($proof,8000)!==9500
        ||Collection::preissuedStudentClaim($proof,[['UUID_FACTURA'=>$to]],20,202,0,9500)!==$to)
        throw new RuntimeException('Zero-fiscal collection must preserve only actual direct receipts');
});
$reject(fn()=>Collection::preissuedStudentClaim(array_replace($proof,['zero_fiscal'=>false]),[['UUID_FACTURA'=>$to]],20,202,0,9500));
$reject(fn()=>Collection::invoicePaid($proof,$to,9501,9500));
$reject(fn()=>Collection::partitionMovements([['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','UUID_MOVEMENT'=>$event,
    'ID_INSC_DESTI'=>20,'IMPORT'=>'1.00']],$proof));
$reject(fn()=>Event::validate($row,$phases,20,201));
foreach (['STATUS'=>'ECONOMIC_PENDING','ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS','ACTOR_ID'=>'other',
    'PREVIEW_FINGERPRINT'=>str_repeat('a',64),'TARGET_ENROLLMENT_ID'=>21] as $f=>$v)
    $reject(fn()=>Event::validate(array_replace($row,[$f=>$v]),$phases,20,202));
$bad=$phases;$bad[2]['RESULT']='ACKNOWLEDGED';$reject(fn()=>Event::validate($row,$bad,20,202));
$bad=$phases;$bad[3]['DETAILS_JSON']='{}';$reject(fn()=>Event::validate($row,$bad,20,202));
$payment=['event'=>$event,'destination'=>20,'idpag'=>202,'due_cents'=>9500,'recipient_sha256'=>str_repeat('9',64)];
$ok(fn()=>Link::assertScope($context,$payment));
foreach (['destination'=>21,'idpag'=>203,'due_cents'=>8000] as $f=>$v)
    $reject(fn()=>Link::assertScope($context,array_replace($payment,[$f=>$v])));
$reject(fn()=>Link::assertScope(array_replace($context,['original_paid_cents'=>1]),$payment));
$reject(fn()=>Link::assertScope(array_replace($context,['fee_increment_cents'=>999]),$payment));
require_once dirname(__DIR__,2).'/intranet/app/CanviCursMail.php';
$ok(function()use($context):void {
    $a=CanviCursMail::confirmedAmounts($context);
    if ($a['paid']!==0||$a['fee']!==1500||$a['price']!==8000||$a['fee_prior']!==500) throw new RuntimeException('Incorrect notice debt');
});
$reject(fn()=>CanviCursMail::confirmedAmounts(array_replace($context,['schema'=>'UC071_TRANSITIONAL_NOTICE_CONTEXT_V1'])));
$reject(fn()=>CanviCursMail::confirmedAmounts(array_replace($context,['fee_increment_cents'=>999])));
$reject(fn()=>CanviCursMail::confirmedAmounts(array_replace($context,['fee_transfer_cents'=>0])));
// Terminal replay uses original real acknowledgement + durable receipts,
// never an invented economic projection to reconstruct the event.
$scope=Close::scopeDigest($event,$context['approval_sha256'],$context['projection_sha256'],$context['notice_data_sha256']);
$receipt=['event_id'=>$event,'scope_sha256'=>$scope,'manifest'=>str_repeat('8',64),'revision'=>0,'progress'=>'[]'];
$details=Close::receipt($event,$scope,$receipt)+['academic_ack_sha256'=>Academic::digest($academicAck)];
$phases[]=$makePhase('COMMUNICATIONS','COMPLETED',$details);
$row['STATUS']='COMPLETED';
$ok(fn()=>Event::validate($row,$phases,20,202,$bound));
$reject(fn()=>Event::validate($row,array_slice($phases,0,4),20,202));
// A prior issued invoice with no money and no management expense.
// Same, cheaper and dearer courses retain the same zero-money semantics.
foreach ([5000,6000,8000] as $course) {
    $zScope=array_replace($s,['fiscal_plan'=>'MANUAL_UNPAID_REPLACEMENT','source_invoice'=>$from,
        'destination_price_cents'=>$course]);
    unset($zScope['fee_prior_cents'],$zScope['fee_increment_cents']);
    $zHash=Binding::digest($zScope);
    $zRes=array_replace($reservation,['request_hash'=>$zHash]);
    $zStage=array_replace($stage,['reservation_sha256'=>Binding::digest($zRes)]);
    $zJob=array_replace($j,['request_hash'=>$zHash,'paid_preparation'=>json_encode(['scope'=>$zScope,'reserved_idpag'=>202],JSON_THROW_ON_ERROR),
        'paid_stage'=>json_encode($zStage,JSON_THROW_ON_ERROR)]);
    $zMoney=array_replace($m,['price'=>$course,'fee'=>0,'due'=>$course]);
    unset($zMoney['fee_prior'],$zMoney['fee_increment']);
    $zIntent=array_replace($i,['amounts'=>$zMoney]);
    $zDest=array_replace($d,['price_cents'=>$course]);
    $zActual=Packet::staged($zJob,$r,$zIntent,$o,$zDest);
    $zPacket=array_replace($p,$zActual,['destination'=>$zDest,'intent'=>$zIntent,
        'stage_sha256'=>Binding::digest($zStage),'unpaid_academic'=>array_replace($academic,['preparation_request_hash'=>$zHash])]);
    $zFiscalProof=['schema'=>'UC071_UNPAID_FISCAL_RESOLUTION_V1','source_invoice'=>$from,'destination_invoice'=>$to,
        'destination_fee_line_id'=>null,'source_fee_line_id'=>null,
        'classification_event_uuid'=>'44444444-4444-4444-8444-444444444444',
        'rectification_invoice_uuid'=>'55555555-5555-4555-8555-555555555555',
        'rectification_audit_event_uuid'=>'66666666-6666-4666-8666-666666666666',
        'rectification_operational_event_uuid'=>'77777777-7777-4777-8777-777777777777'];
    $zApproval=Packet::unsignedCandidate($zPacket,$zFiscalProof)+['approved'=>true];
    $ok(fn()=>Packet::assertFinal($zPacket,$zApproval));
    $zBound=Packet::bind($zApproval,$zJob)+['event'=>$event];
    $zFiscal=['invoice_uuid'=>$to,'course_price_cents'=>$course,'fee_prior_cents'=>0,'fee_increment_cents'=>0,
        'total_cents'=>$course,'course_line_id'=>21,'fee_line_id'=>null];
    $zDec=Event::decision($zBound,$zFiscal);
    $zCtx=Owner::context($zBound,$zDec);
    $zProof=Event::collectionProof($zDec,$event);
    $ok(function()use($zCtx,$zProof,$course,$to,$event):void {
        if (isset($zProof['fee_collection'])||$zProof['movement_uuids']!==[]||$zProof['already_paid_cents']!==0
            ||$zProof['course_only_collection']['total']!==$course
            ||Collection::invoicePaid($zProof,$to,100,$course)!==100
            ||Collection::preissuedStudentClaim($zProof,[['UUID_FACTURA'=>$to]],20,202,0,$course)!==$to)
            throw new RuntimeException('Unexpected receipt or fee');
        Link::assertScope($zCtx,['event'=>$event,'destination'=>20,'idpag'=>202,'due_cents'=>$course,'recipient_sha256'=>str_repeat('9',64)]);
        $amounts=CanviCursMail::confirmedAmounts($zCtx);
        if ($amounts['fee']!==0||$amounts['paid']!==0||$amounts['price']!==$course)
            throw new RuntimeException('Unexpected zero fee notice');
    });
    foreach (['source_invoice'=>null,'rectification_invoice_uuid'=>$from,'source_fee_line_id'=>22,'destination_fee_line_id'=>22] as $f=>$v)
        $reject(fn()=>Packet::unsignedCandidate($zPacket,array_replace($zFiscalProof,[$f=>$v])));
    $reject(fn()=>Collection::invoicePaid($zProof,$to,$course+1,$course));
    $reject(fn()=>Collection::invoicePaid($zProof,$from,100,$course));
    $reject(fn()=>Packet::staged($zJob,$r,array_replace($zIntent,['amounts'=>$zMoney+['fee_prior'=>0,'fee_increment'=>0]]),$o,$zDest));
    $reject(fn()=>Packet::assertFinal($zPacket,array_replace($zApproval,['amounts'=>array_replace($zApproval['amounts'],['fee_increment'=>1])])));
}
$base=['ID'=>'21','CONCEPTE'=>'Curs','TOTAL'=>'80.00','DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'20','IMPORT_BASE'=>'80.00'];
$discount=['ID'=>'22','CONCEPTE'=>'Alumne PrisMa','TOTAL'=>'-10.00','DESC_IMPORT'=>'10.00','SOURCE_TYPE'=>null,'SOURCE_ID'=>null,'IMPORT_BASE'=>'0.00'];
$ok(function()use($base,$discount):void {
    if (Fiscal::assertCourseOnlyLine([$base],20,8000)!==21
        ||Fiscal::assertCourseOnlyLine([$base,$discount],20,7000)!==21
        ||Fiscal::assertCourseOnlyLine([$discount,$base],20,7000)!==21)
        throw new RuntimeException('Wrong ordinary course anchor');
});
foreach (['ID'=>'21','TOTAL'=>'10.00','DESC_IMPORT'=>'1.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'22',
    'IMPORT_BASE'=>'1.00','CONCEPTE'=>'Despeses de gestió'] as $f=>$v)
    $reject(fn()=>Fiscal::assertCourseOnlyLine([$base,array_replace($discount,[$f=>$v])],20,7000));
$reject(fn()=>Fiscal::assertCourseOnlyLine([$base,$discount],20,8000));
echo "PASS $n unpaid fiscal packet / event / collection / notification assertions (no DB)\n";
