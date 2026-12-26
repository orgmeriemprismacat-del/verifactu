<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution as Fiscal;

require_once __DIR__.'/../src/autoload.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeFiscalResolution.php';
$from='11111111-1111-4111-8111-111111111111';
$to='22222222-2222-4222-8222-222222222222';
$r='33333333-3333-4333-8333-333333333333';
$c='44444444-4444-4444-8444-444444444444';
$ae='55555555-5555-4555-8555-555555555555';
$op='66666666-6666-4666-8666-666666666666';
$a=['requires_invoice_scope'=>true,'fiscal_plan'=>'MANUAL_REPLACEMENT','fiscal_resolved'=>true,'fiscal_action'=>'NONE',
    'manual_fiscal_resolution'=>['schema'=>'UC071_MANUAL_FISCAL_RESOLUTION_V1','rectification_invoice_uuid'=>$r,
        'classification_event_uuid'=>$c,'rectification_audit_event_uuid'=>$ae,'rectification_operational_event_uuid'=>$op],
    'invoice_scope_proposal'=>['manifest'=>['source_invoice'=>$from,'destination_invoice'=>$to,'source_enrollment_id'=>11,
        'target_enrollment_id'=>12,'amount_cents'=>3000]],'amounts'=>['price'=>5000,'paid'=>3000]];
$before=['UUID_FACTURA'=>$from,'ESTAT_FACTURA'=>'RECTIFIED','NUM_VISIBLE'=>'A-1','DATA_EMISSIO'=>'2026-12-01',
    'ISSUE_ORDER'=>1,'TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','BILLING_NIF_CIF'=>'NIF-FIXTURE','TOTAL'=>'30.00',
    'EMESA_ABANS_COBRAMENT'=>0];
$rect=array_replace($before,['UUID_FACTURA'=>$r,'ESTAT_FACTURA'=>'ISSUED','NUM_VISIBLE'=>'R-1','ISSUE_ORDER'=>2,
    'TIPUS_SERIE'=>'R','TIPUS_FACTURA'=>'R1','TOTAL'=>'-30.00']);
$dest=array_replace($before,['UUID_FACTURA'=>$to,'ESTAT_FACTURA'=>'ISSUED','NUM_VISIBLE'=>'A-2','ISSUE_ORDER'=>3]);
$rel=static fn(int $id):array=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id,'RELATION_TYPE'=>'ORIGIN']];
$cf=str_repeat('a',64);$sf=str_repeat('b',64);
$decision=['decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'FIXTURE','invoice_type'=>'R1','rectification_mode'=>'DIFERENCIES'];
$json=static fn(array $p):string=>json_encode($p,JSON_THROW_ON_ERROR);
$class=['UUID_EVENT'=>$c,'ACTION'=>'FISCAL_CORRECTION_CLASSIFIED','RESULT'=>'SUCCEEDED','RESOURCE_TYPE'=>'FACTURA',
    'RESOURCE_ID'=>$from,'SOURCE_ENVIRONMENT'=>'DEV','REASON_CODE'=>'FIXTURE',
    'CHANGESET_JSON'=>$json(['classification'=>$decision,'correction_fingerprint'=>$cf,'source_fingerprint'=>$sf])];
$audit=['UUID_EVENT'=>$ae,'ACTION'=>'RECTIFICATION_CONFIRM','RESULT'=>'SUCCEEDED','RESOURCE_TYPE'=>'FACTURA',
    'RESOURCE_ID'=>$r,'SOURCE_ENVIRONMENT'=>'DEV','REASON_CODE'=>'FIXTURE','CORRELATION_ID'=>'test',
    'CHANGESET_JSON'=>$json(['classification'=>$decision+['decision_event_uuid'=>$c,'correction_fingerprint'=>$cf,
        'source_fingerprint'=>$sf,'source_fingerprints'=>[$from=>$sf]]])];
$oper=['UUID_OPERATIONAL_EVENT'=>$op,'OPERATION_TYPE'=>'RECTIFICATION','UUID_FACTURA'=>$r,'STATUS'=>'COMMITTED',
    'REASON_CODE'=>'FIXTURE','CORRELATION_ID'=>'test','AFTER_SNAPSHOT_JSON'=>$json(['uuid_factura_rectificada'=>$from,
        'uuid_factura_rectificativa'=>$r,'mode'=>'DIFERENCIES','total'=>'-30.00'])];
$part=['invoice_destination_coverage'=>['mode'=>'RECEIVED_ONLY','destination_line_cents'=>3000]];
$args=[$a,$part,6000,$before,$rect,$dest,$rel(11),$rel(12),[$r],[$from],[],$class,$audit,$oper,[]];
$n=0;
$ok=static function(array $v)use(&$n):void{Fiscal::verify(...$v);++$n;};
$reject=static function(array $v)use(&$n):void{try{Fiscal::verify(...$v);}catch(DomainException|JsonException){++$n;return;}throw new RuntimeException('Unsafe manual fiscal resolution accepted');};
$ok($args); // one paid original receipt, outstanding remainder
$full=$args;$full[1]['invoice_destination_coverage']=['mode'=>'FULL_OBLIGATION','destination_line_cents'=>5000];
$full[3]['EMESA_ABANS_COBRAMENT']=1;$full[3]['TOTAL']='60.00';$full[4]['TOTAL']='-60.00';
$full[5]['EMESA_ABANS_COBRAMENT']=1;$full[5]['TOTAL']='50.00';
$full[13]['AFTER_SNAPSHOT_JSON']=$json(['uuid_factura_rectificada'=>$from,'uuid_factura_rectificativa'=>$r,'mode'=>'DIFERENCIES','total'=>'-60.00']);
$ok($full); // invoice before collection: rectify full obligation, not just receipt
foreach ([
 [3,'TOTAL','29.99'],[3,'ISSUE_ORDER',0],[4,'TOTAL','-29.99'],[4,'ESTAT_FACTURA','DRAFT'],
 [5,'TOTAL','30.01'],[5,'BILLING_NIF_CIF','OTHER'],[5,'TIPUS_FACTURA','R1'],[5,'ESTAT_FACTURA','RECTIFIED'],
 [5,'EMESA_ABANS_COBRAMENT',1],[11,'RESOURCE_ID',$to],[11,'RESULT','REQUESTED'],[11,'SOURCE_ENVIRONMENT','PRO'],
 [12,'RESOURCE_ID',$from],[12,'REASON_CODE','OTHER'],[12,'CORRELATION_ID','other'],[13,'STATUS','FAILED']
] as [$idx,$field,$value]) {$bad=$args;$bad[$idx][$field]=$value;$reject($bad);}
foreach ([[6,[$rel(11)[0],$rel(12)[0]]],[7,$rel(11)],[8,[]],[8,[$r,$to]],[9,[$to]],[10,[$r]],[14,[['UUID_PAYMENT'=>$op]]]] as [$idx,$value]){
    $bad=$args;$bad[$idx]=$value;$reject($bad);
}
foreach (['fiscal_resolved'=>false,'fiscal_plan'=>'OTHER','fiscal_action'=>'RECTIFY_AND_REISSUE',
    'manual_fiscal_resolution'=>[],'requires_invoice_scope'=>false] as $k=>$v){$bad=$args;$bad[0][$k]=$v;$reject($bad);}
$bad=$args;$bad[12]['CHANGESET_JSON']=$json(['classification'=>$decision+['decision_event_uuid'=>$c,
    'correction_fingerprint'=>str_repeat('c',64),'source_fingerprint'=>$sf,'source_fingerprints'=>[$from=>$sf]]]);$reject($bad);
$bad=$full;$bad[4]['TOTAL']='-30.00';$reject($bad); // do not confuse cash with invoice coverage
$bad=$full;$bad[5]['EMESA_ABANS_COBRAMENT']=0;$reject($bad);
// Full prior replacement 50 = course 45 + fee 5, paid 30. The
// independently attested fee coverage is required; the outstanding
// course debt is then collected on the issued F1, not a new invoice.
$fee=$full;$fee[0]['amounts']=['price'=>4500,'fee'=>500,'fee_prior'=>0,'fee_increment'=>500,
    'paid'=>3000,'due'=>2000,'refund'=>0,'treatment'=>''];
$fee[0]['manual_fiscal_resolution']+=['source_fee_line_id'=>null,'destination_fee_line_id'=>22,'fee_transfer_cents'=>500];
$ok($fee);
$bad=$fee;$bad[5]['EMESA_ABANS_COBRAMENT']=0;$reject($bad);
$bad=$fee;$bad[0]['manual_fiscal_resolution']['fee_transfer_cents']=499;$reject($bad);
$bad=$fee;unset($bad[0]['manual_fiscal_resolution']['fee_transfer_cents']);$reject($bad);
$v2=$fee;$v2[0]['manual_fiscal_resolution']['schema']='UC071_MANUAL_FISCAL_RESOLUTION_V2';
$v2[0]['manual_fiscal_resolution']['fee_transfer_cents']=0;
$ok($v2);
$bad=$v2;$bad[0]['manual_fiscal_resolution']['fee_transfer_cents']=500;$reject($bad);
$low=$v2;$low[0]['amounts']['paid']=499;$low[0]['amounts']['due']=4501;
$ok($low);
if (Fiscal::envelope(['requires_invoice_scope'=>false])!==null) throw new RuntimeException('Unscoped regression');

// Zero collection is deliberately not the paid fiscal route.
$zeroScope=['schema'=>'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1','origin'=>11,'paid_cents'=>0,
    'source_price_cents'=>6000,'destination_price_cents'=>5000,'fee_prior_cents'=>0,'fee_increment_cents'=>500,
    'requires_invoice_scope'=>true,'fiscal_plan'=>'MANUAL_UNPAID_NEW','source_invoice'=>null];
$zeroProof=['schema'=>'UC071_UNPAID_FISCAL_RESOLUTION_V1','source_invoice'=>null,
    'destination_invoice'=>$to,'destination_fee_line_id'=>22];
$unpaidChecks=0;
$unpaidOk=static function(Closure $f)use(&$unpaidChecks):void{$f();++$unpaidChecks;};
$unpaidReject=static function(Closure $f)use(&$unpaidChecks):void {
    try {$f();} catch (DomainException|JsonException) {++$unpaidChecks;return;}
    throw new RuntimeException('Unsafe unpaid fiscal approval accepted');
};
$unpaidOk(fn()=>Fiscal::unpaidEnvelope($zeroScope,$zeroProof));
foreach (['paid_cents'=>1,'requires_invoice_scope'=>false,'origin'=>0,'fee_prior_cents'=>6000,
    'fee_increment_cents'=>0,'destination_price_cents'=>500,'source_invoice'=>$from] as $k=>$v)
    $unpaidReject(fn()=>Fiscal::unpaidEnvelope(array_replace($zeroScope,[$k=>$v]),$zeroProof));
foreach (['source_invoice'=>$from,'destination_invoice'=>'not-a-uuid','destination_fee_line_id'=>0,
    'rectification_invoice_uuid'=>$r] as $k=>$v)
    $unpaidReject(fn()=>Fiscal::unpaidEnvelope($zeroScope,array_replace($zeroProof,[$k=>$v])));
$replaceScope=array_replace($zeroScope,['fiscal_plan'=>'MANUAL_UNPAID_REPLACEMENT','source_invoice'=>$from]);
$replaceProof=array_replace($zeroProof,['source_invoice'=>$from,'source_fee_line_id'=>null,
    'classification_event_uuid'=>$c,'rectification_invoice_uuid'=>$r,
    'rectification_audit_event_uuid'=>$ae,'rectification_operational_event_uuid'=>$op]);
$unpaidOk(fn()=>Fiscal::unpaidEnvelope($replaceScope,$replaceProof));
$unpaidReject(fn()=>Fiscal::unpaidEnvelope($replaceScope,$zeroProof));
$unpaidReject(fn()=>Fiscal::unpaidEnvelope($replaceScope,array_replace($replaceProof,['source_fee_line_id'=>21])));
$unpaidReject(fn()=>Fiscal::unpaidEnvelope($replaceScope,array_replace($replaceProof,['rectification_invoice_uuid'=>$to])));
$accum=array_replace($replaceScope,['fee_prior_cents'=>300,'fee_increment_cents'=>200]);
$unpaidOk(fn()=>Fiscal::unpaidEnvelope($accum,array_replace($replaceProof,['source_fee_line_id'=>21])));
$unpaidReject(fn()=>Fiscal::unpaidEnvelope($accum,$replaceProof));
$documents=array_slice($full,3);
$zeroVerify=static fn(array $docs)=>Fiscal::verifyUnpaidReplacement($replaceScope,$replaceProof,12,...$docs);
$unpaidOk(fn()=>$zeroVerify($documents));
foreach ([[0,'EMESA_ABANS_COBRAMENT',0],[2,'EMESA_ABANS_COBRAMENT',0],
    [0,'TOTAL','0.00'],[1,'TOTAL','-59.99'],[2,'TOTAL','45.00'],
    [2,'BILLING_NIF_CIF','OTHER'],[8,'RESULT','REQUESTED'],[10,'STATUS','FAILED']] as [$idx,$field,$value]) {
    $modified=$documents;$modified[$idx][$field]=$value;
    $unpaidReject(fn()=>$zeroVerify($modified));
}
$modified=$documents;$modified[11]=[['UUID_PAYMENT'=>$op]];
$unpaidReject(fn()=>$zeroVerify($modified));
$wrong=$full;$wrong[0]['amounts']['paid']=0;$reject($wrong);
// 2 fraccions on the same prior invoice can be moved by the existing
// scoped writer. Independent original invoices are kept distinct even when
// both now belong to one fiscal scope after an earlier course change.
$lot1='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$lot2='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$physical1='cccccccc-cccc-4ccc-8ccc-cccccccccccc';$physical2='dddddddd-dddd-4ddd-8ddd-dddddddddddd';
$lots=[$lot1=>1500,$lot2=>1500];
$attributions=[$lot1=>['root_movement_uuid'=>$physical1,'uuid_payment'=>$c,'uuid_factura'=>$from,
    'line_id'=>11,'root_enrollment_id'=>11,'remaining_cents'=>1500,'current_invoice_uuid'=>$from],
    $lot2=>['root_movement_uuid'=>$physical2,'uuid_payment'=>$ae,'uuid_factura'=>$to,
    'line_id'=>12,'root_enrollment_id'=>9,'remaining_cents'=>1500,'current_invoice_uuid'=>$from]];
$groups=Fiscal::receiptScopes($lots,$attributions,3000);
$checks=0;
$yes=static function(bool $v)use(&$checks):void{if(!$v)throw new RuntimeException('Scope fixture assertion');++$checks;};
$no=static function(Closure $f)use(&$checks):void{
    try{$f();}catch(DomainException|JsonException){++$checks;return;}throw new RuntimeException('Unsafe scope accepted');
};
$yes(count($groups)===1&&$groups[0]['cents']===3000&&Fiscal::requireReceiptScope($groups,true)===$from);
$yes($groups[0]['lots'][$lot2]['original_invoice']===$to&&$groups[0]['lots'][$lot2]['original_enrollment']===9);
$yes(Fiscal::receiptScopes(array_reverse($lots,true),array_reverse($attributions,true),3000)===$groups);
$separate=$attributions;$separate[$lot2]['current_invoice_uuid']=$to;
$multi=Fiscal::receiptScopes($lots,$separate,3000);
$yes(count($multi)===2&&array_column($multi,'cents')===[1500,1500]);
$no(fn()=>Fiscal::requireReceiptScope($multi,true));
$no(fn()=>Fiscal::requireReceiptScope($groups,false));
$no(fn()=>Fiscal::receiptScopes($lots,$attributions,2999));
$no(fn()=>Fiscal::receiptScopes($lots,[$lot1=>$attributions[$lot1]],3000));
$bad=$attributions;$bad[$lot2]['remaining_cents']=1499;
$no(fn()=>Fiscal::receiptScopes($lots,$bad,3000));
$bad=$attributions;unset($bad[$lot2]['current_invoice_uuid']);
$no(fn()=>Fiscal::receiptScopes($lots,$bad,3000));
$unscoped=$attributions;foreach ($unscoped as &$v) $v['current_invoice_uuid']=null;unset($v);
$no(fn()=>Fiscal::requireReceiptScope(Fiscal::receiptScopes($lots,$unscoped,3000),true));
$yes(Fiscal::requireReceiptScope(Fiscal::receiptScopes($lots,$unscoped,3000),false)===null);
$commercial=['price'=>5000,'fee'=>0,'paid'=>3000,'due'=>2000,'destination_paid'=>3000,'reserved_at_origin'=>0];
$received=['mode'=>'RECEIVED_ONLY','destination_line_cents'=>3000];
$yes(Fiscal::paidCoverage($commercial,0,3000)===$received);
$yes(Fiscal::paidCoverage($commercial,'1',5000)===['mode'=>'FULL_OBLIGATION','destination_line_cents'=>5000]);
$no(fn()=>Fiscal::paidCoverage($commercial,1,3000));
$no(fn()=>Fiscal::paidCoverage($commercial,0,5000));
$no(fn()=>Fiscal::paidCoverage(array_replace($commercial,['fee'=>500,'due'=>2500]),0,3000));
$yes(Fiscal::paidCoverage(array_replace($commercial,['fee'=>500,'due'=>2500]),1,5500)===['mode'=>'FULL_OBLIGATION','destination_line_cents'=>5500]);
$excess=array_replace($commercial,['price'=>2000,'due'=>-1000,'destination_paid'=>2000,'reserved_at_origin'=>1000]);
$yes(Fiscal::paidCoverage($excess,0,2000)===['mode'=>'FULL_OBLIGATION','destination_line_cents'=>2000]);
$no(fn()=>Fiscal::paidCoverage(array_replace($excess,['reserved_at_origin'=>999]),0,2000));
$approved=$a;$approved['invoice_scope_proposal']['manifest']['lots']=[];
foreach ($attributions as $id=>$attr) {
    $approved['invoice_scope_proposal']['manifest']['lots'][$id]=[
        'current_invoice_uuid'=>$attr['current_invoice_uuid'],'transfer_cents'=>1500,'remaining_cents'=>1500,
        'root_movement_uuid'=>$attr['root_movement_uuid'],'uuid_payment'=>$attr['uuid_payment'],
        'original_invoice_uuid'=>$attr['uuid_factura'],'original_line_id'=>$attr['line_id'],
        'root_enrollment_id'=>$attr['root_enrollment_id']];
}
$partition=['parts'=>$lots,'reserve_parts'=>[],'roots'=>[$lot1=>$physical1,$lot2=>$physical2],
    'invoice_destination_coverage'=>$received];
$packet=['receipt_fiscal_groups'=>$groups,'paid_fiscal_candidate'=>['source_invoice'=>$from,'destination_invoice'=>$to,
    'coverage'=>$received,'proof'=>Fiscal::envelope($approved)]];
Fiscal::assertPaidCandidate($packet,$approved,$partition);$yes(true);
$no(fn()=>Fiscal::assertPaidCandidate(array_replace($packet,['receipt_fiscal_groups'=>$multi]),$approved,$partition));
$changed=$approved;$changed['invoice_scope_proposal']['manifest']['lots'][$lot2]['original_invoice_uuid']=$from;
$no(fn()=>Fiscal::assertPaidCandidate($packet,$changed,$partition));
$changed=$approved;$changed['manual_fiscal_resolution']['rectification_invoice_uuid']=$c;
$no(fn()=>Fiscal::assertPaidCandidate($packet,$changed,$partition));
$no(fn()=>Fiscal::assertPaidCandidate($packet,$approved,array_replace($partition,['parts'=>[$lot1=>1500,$lot2=>1499]])));
$no(fn()=>Fiscal::assertPaidCandidate($packet,$approved,array_replace($partition,['invoice_destination_coverage'=>['mode'=>'FULL_OBLIGATION','destination_line_cents'=>5000]])));
// Recovery of either fiscal document in any order. The waiting
// classification is never a proof, grant, or instruction to issue.
$yes(Fiscal::pendingDocumentStatus(true,false,false)==='AWAITING_RECTIFICATION_AND_DESTINATION');
$yes(Fiscal::pendingDocumentStatus(true,false,true)==='AWAITING_RECTIFICATION');
$yes(Fiscal::pendingDocumentStatus(true,true,false)==='AWAITING_DESTINATION_INVOICE');
$yes(Fiscal::pendingDocumentStatus(true,true,true)===null);
$yes(Fiscal::pendingDocumentStatus(false,false,false)==='AWAITING_DESTINATION_INVOICE');
$yes(Fiscal::pendingDocumentStatus(false,false,true)===null);
$no(fn()=>Fiscal::pendingDocumentStatus(false,true,false));
$no(fn()=>Fiscal::pendingDocumentStatus(false,true,true));
foreach (['AWAITING_RECTIFICATION_AND_DESTINATION','AWAITING_RECTIFICATION','AWAITING_DESTINATION_INVOICE'] as $wait) {
    $packet=['status'=>'AWAITING_FISCAL_DOCUMENTS','fiscal_document_wait'=>$wait];
    $yes(Fiscal::pendingCaptureStatus($packet)===$wait);
    $yes(Fiscal::pendingCaptureStatus(array_replace($packet,['status'=>'REVIEW']))===null);
}
$yes(Fiscal::pendingCaptureStatus(['status'=>'INDEPENDENT_APPROVAL_REQUIRED'])===null);
$no(fn()=>Fiscal::pendingCaptureStatus(['status'=>'AWAITING_FISCAL_DOCUMENTS']));
$no(fn()=>Fiscal::pendingCaptureStatus(['status'=>'AWAITING_FISCAL_DOCUMENTS','fiscal_document_wait'=>'PUBLISHED']));
echo "PASS $checks paid receipt scope and fiscal discovery assertions (no DB)\n";
echo "PASS $n manual fiscal resolution assertions (no DB)\n";
echo "PASS $unpaidChecks unpaid fiscal resolution assertions (no DB)\n";
