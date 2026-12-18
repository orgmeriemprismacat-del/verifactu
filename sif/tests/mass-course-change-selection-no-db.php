<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalMassCancellationFundPlan as Plan;
use Prisma\Sif\Service\TransitionalMassCourseChangeSelection as Selection;
use Prisma\Sif\Service\TransitionalCourseChangeFunds as Funds;

require_once __DIR__.'/../src/Service/TransitionalMassCancellationFundPlan.php';
require_once __DIR__.'/../src/Service/TransitionalMassCourseChangeSelection.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeFunds.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';

$event='11111111-1111-4111-8111-111111111111';
$case='22222222-2222-4222-8222-222222222222';
$lotA='33333333-3333-4333-8333-333333333333';
$lotB='44444444-4444-4444-8444-444444444444';
$foreign='55555555-5555-4555-8555-555555555555';
$edition='2026:12:A';
$from=['enrollment_id'=>11,'idpag'=>101,'state'=>'X','payment_cents'=>5000,'price_cents'=>5000];
$to=['enrollment_id'=>12,'idpag'=>102,'state'=>'0','payment_cents'=>0,'price_cents'=>4000];
$handoff=['case'=>['case_id'=>$case,'origin_key'=>hash('sha256',Plan::originKey($edition,11,$event),true),
    'enrollment_id'=>11,'version'=>3,'state'=>'DECISION_REQUIRED','requested_cents'=>5000,
    'reserved_cents'=>5000,'authorized_cents'=>0,'confirmed_cents'=>0],
    'own'=>[$lotB=>2000,$lotA=>3000]];
$scope=Selection::scope($handoff,$edition,$event,3,'secretaria',$from,$to);
$a=['scope'=>$scope,'approved'=>true,'approval_ref'=>'independent-1',
    'selected'=>[$lotB=>1000,$lotA=>3000],'retention_agreed'=>false];
$n=0;
$check=static function(bool $ok) use (&$n):void {
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(callable $fn) use ($check):void {
    try { $fn(); } catch (DomainException) { $check(true);return; }
    throw new RuntimeException('Unsafe selection accepted');
};
$check(Selection::validate($scope,$handoff['own'],$a)===['selected'=>[$lotA=>3000,$lotB=>1000],'retention_agreed'=>false]);
$b=$handoff;$b['own']=array_reverse($b['own'],true);
$check(Selection::scope($b,$edition,$event,3,'secretaria',$from,$to)===$scope);
$b=$handoff;$b['own']=[$lotA=>2500,$lotB=>2500];
$changed=Selection::scope($b,$edition,$event,3,'secretaria',$from,$to);
$reject(fn()=>Selection::validate($changed,$b['own'],$a));
foreach (['case_id'=>$foreign,'version'=>4,'edition'=>'2027|01|B','event'=>$foreign,'actor'=>'other',
    'origin'=>13,'destination'=>14,'origin_idpag'=>103,'destination_idpag'=>104,
    'origin_paid_cents'=>4999,'destination_price_cents'=>3999,'reservation_sha256'=>str_repeat('0',64)] as $k=>$v) {
    $b=$a;$b['scope'][$k]=$v;$reject(fn()=>Selection::validate($scope,$handoff['own'],$b));
}
foreach (['approved'=>false,'approval_ref'=>'','retention_agreed'=>1,'selected'=>[],'case'=>$handoff['case'],
    'own'=>$handoff['own']] as $k=>$v) {
    $b=$a;$b[$k]=$v;$reject(fn()=>Selection::validate($scope,$handoff['own'],$b));
}
foreach ([[$foreign=>1000],[$lotA=>3001],[$lotB=>0],[$lotB=>-1],[$lotB=>'1000']] as $parts) {
    $b=$a;$b['selected']=$parts;$reject(fn()=>Selection::validate($scope,$handoff['own'],$b));
}
foreach (['version'=>2,'state'=>'AUTHORIZED','authorized_cents'=>100,'confirmed_cents'=>100,
    'reserved_cents'=>4999,'requested_cents'=>4999,'origin_key'=>str_repeat('x',32),'enrollment_id'=>13] as $k=>$v) {
    $b=$handoff;$b['case'][$k]=$v;$reject(fn()=>Selection::scope($b,$edition,$event,3,'secretaria',$from,$to));
}
foreach (['state'=>'1','payment_cents'=>1,'price_cents'=>0,'idpag'=>101,'enrollment_id'=>11] as $k=>$v) {
    $b=$to;$b[$k]=$v;$reject(fn()=>Selection::scope($handoff,$edition,$event,3,'secretaria',$from,$b));
}
$b=$from;$b['state']='C';$reject(fn()=>Selection::scope($handoff,$edition,$event,3,'secretaria',$b,$to));
$b=$a;$b['retention_agreed']=true;
$check(Selection::validate($scope,$handoff['own'],$b)['retention_agreed']===true);
$baseline=[11=>['idpag'=>101,'before_cents'=>5000],12=>['idpag'=>102,'before_cents'=>0]];
Selection::assertBaseline($scope,$baseline,[]);$check(true);
Selection::assertBaseline($scope,array_reverse($baseline,true),[]);$check(true);
foreach ([[11,'before_cents',4999],[12,'before_cents',1],[11,'idpag',103],[12,'idpag',101]] as [$id,$field,$value]) {
    $b=$baseline;$b[$id][$field]=$value;
    $reject(fn()=>Selection::assertBaseline($scope,$b,[]));
}
$b=$baseline;unset($b[12]);$reject(fn()=>Selection::assertBaseline($scope,$b,[]));
$b=$baseline;$b[13]=['idpag'=>103,'before_cents'=>0];
$reject(fn()=>Selection::assertBaseline($scope,$b,[]));
$reject(fn()=>Selection::assertBaseline($scope,$baseline,[$foreign=>1]));
$reject(fn()=>Selection::assertBaseline($scope,$baseline,[$lotA=>1000]));
$moneyRows=[11=>$from,12=>$to];
$academicRows=[
    11=>['ID'=>'11','IDPAG'=>'101','ANY'=>'2026','MES'=>'12','CURS'=>'A','DNI'=>'TEST-DOC'],
    12=>['ID'=>12,'IDPAG'=>102,'ANY'=>2027,'MES'=>'01','CURS'=>'B','DNI'=>'TEST-DOC'],
];
$identity=Funds::massAcademicIdentity($moneyRows,$academicRows,11,12);
$check($identity['origin_edition']===[2026,'12','A']);
$check($identity['destination_edition']===[2027,'01','B']);
$check(strlen($identity['identity_sha256'])===64&&!str_contains(json_encode($identity),'TEST-DOC'));
$check(Funds::massAcademicIdentity($moneyRows,array_reverse($academicRows,true),11,12)===$identity);
$boundScope=$scope+['academic_identity'=>$identity];
$boundApproval=$a;$boundApproval['scope']=$boundScope;
$check(Selection::validate($boundScope,$handoff['own'],$boundApproval)['selected']===[$lotA=>3000,$lotB=>1000]);
$reject(fn()=>Selection::validate($boundScope,$handoff['own'],$a));
foreach ([[11,'CURS','Z'],[12,'MES','02'],[12,'ANY',2028]] as [$id,$field,$value]) {
    $changedRows=$academicRows;$changedRows[$id][$field]=$value;
    $changedScope=$scope+['academic_identity'=>Funds::massAcademicIdentity($moneyRows,$changedRows,11,12)];
    $reject(fn()=>Selection::validate($changedScope,$handoff['own'],$boundApproval));
}
$changedRows=$academicRows;$changedRows[11]['DNI']='OTHER';$changedRows[12]['DNI']='OTHER';
$changedScope=$scope+['academic_identity'=>Funds::massAcademicIdentity($moneyRows,$changedRows,11,12)];
$reject(fn()=>Selection::validate($changedScope,$handoff['own'],$boundApproval));
foreach ([[11,'DNI','OTHER'],[12,'DNI',''],[12,'IDPAG',103],[11,'ID',99],[12,'CURS',''],[11,'ANY','bad']] as [$id,$field,$value]) {
    $changedRows=$academicRows;$changedRows[$id][$field]=$value;
    $reject(fn()=>Funds::massAcademicIdentity($moneyRows,$changedRows,11,12));
}
$changedRows=$academicRows;unset($changedRows[12]);
$reject(fn()=>Funds::massAcademicIdentity($moneyRows,$changedRows,11,12));
$source=[
    'ledger_cents'=>5000,'web_cents'=>5000,'protected_cents'=>0,
    'receipts_verified'=>true,'owner_verified'=>true,
    'eligible_lots'=>[$lotA=>3000,$lotB=>2000],
    'receipt_roots_by_lot'=>[$lotA=>$lotA,$lotB=>$lotB],
    'receipt_attributions_by_lot'=>[
        $lotA=>['root_movement_uuid'=>$lotA,'uuid_payment'=>$event,'uuid_factura'=>$case,'line_id'=>1,'current_invoice_uuid'=>null],
        $lotB=>['root_movement_uuid'=>$lotB,'uuid_payment'=>$foreign,'uuid_factura'=>$case,'line_id'=>2,'current_invoice_uuid'=>null],
    ],
];
$view=['status'=>'CALCULATED','available_cents'=>0,'reserved_cents'=>5000,'available_by_lot'=>[$lotA=>0,$lotB=>0]];
$held=$handoff['own'];
$digest=Funds::massEconomicDigest($source,$view,$held);
$check(strlen($digest)===64);
$reordered=$source;
foreach (['eligible_lots','receipt_roots_by_lot','receipt_attributions_by_lot'] as $field)
    $reordered[$field]=array_reverse($reordered[$field],true);
$check(Funds::massEconomicDigest(array_reverse($reordered,true),array_reverse($view,true),array_reverse($held,true))===$digest);
$economicScope=$boundScope+['economic_sha256'=>$digest];
$economicApproval=$boundApproval;$economicApproval['scope']=$economicScope;
$check(Selection::validate($economicScope,$held,$economicApproval)['selected']===[$lotA=>3000,$lotB=>1000]);
$reject(fn()=>Selection::validate($economicScope,$held,$boundApproval));
foreach (['root_movement_uuid'=>$foreign,'uuid_payment'=>$foreign,'uuid_factura'=>$foreign,
    'line_id'=>3,'current_invoice_uuid'=>$foreign] as $field=>$value) {
    $changed=$source;$changed['receipt_attributions_by_lot'][$lotA][$field]=$value;
    $newScope=$boundScope+['economic_sha256'=>Funds::massEconomicDigest($changed,$view,$held)];
    $reject(fn()=>Selection::validate($newScope,$held,$economicApproval));
}
$changed=$source;$changed['protected_cents']=100;
$check(Funds::massEconomicDigest($changed,$view,$held)!==$digest);
$changed=$held;$changed[$lotA]-=100;$changed[$lotB]+=100;
$check(Funds::massEconomicDigest($source,$view,$changed)!==$digest);
$changed=$view;$changed['available_by_lot'][$lotA]=1;
$check(Funds::massEconomicDigest($source,$changed,$held)!==$digest);
foreach (['receipts_verified','owner_verified'] as $field) {
    $changed=$source;$changed[$field]=false;
    $reject(fn()=>Funds::massEconomicDigest($changed,$view,$held));
}
$changed=$view;$changed['status']='REVIEW';
$reject(fn()=>Funds::massEconomicDigest($source,$changed,$held));
Funds::assertMassEdition('2026:12:A',$identity);$check(true);
foreach (['2026|12|A','2026:12:B','2026:11:A','2025:12:A','2026:12:a',' 2026:12:A'] as $wrongEdition)
    $reject(fn()=>Funds::assertMassEdition($wrongEdition,$identity));
foreach ([[2026,'12','A'],[2027,'1','B'],[2027,'13','B'],[2027,'01','B:C'],[2100,'01','B'],
    ['2027','01','B'],[2027,'01'],[2027,'01','B','extra']] as $wrongDestination) {
    $changed=$identity;$changed['destination_edition']=$wrongDestination;
    $reject(fn()=>Funds::assertMassEdition('2026:12:A',$changed));
}
$changed=$identity;unset($changed['origin_edition']);
$reject(fn()=>Funds::assertMassEdition('2026:12:A',$changed));
// MySQL JSON readback may reorder keys. The cancellation event is
// part of this independent approval, unlike the generated UC071 event.
$reordered=$economicApproval;
$reordered['scope']=array_reverse($economicScope,true);
$reordered['scope']['academic_identity']=array_reverse($identity,true);
$check(Selection::validate($economicScope,$held,$reordered)===Selection::validate($economicScope,$held,$economicApproval));
$reordered['scope']=json_decode(json_encode($reordered['scope'],JSON_THROW_ON_ERROR),true,16,JSON_THROW_ON_ERROR);
$check(Selection::validate($economicScope,$held,$reordered)['selected']===[$lotA=>3000,$lotB=>1000]);
foreach (['event'=>$foreign,'version'=>'3','origin_paid_cents'=>5000.0,'economic_sha256'=>str_repeat('0',64)] as $field=>$value) {
    $changed=$economicApproval;$changed['scope'][$field]=$value;
    $reject(fn()=>Selection::validate($economicScope,$held,$changed));
}
$changed=$economicApproval;$changed['scope']['academic_identity']['origin_edition']=[2026,'A','12'];
$reject(fn()=>Selection::validate($economicScope,$held,$changed));
$changed=$economicApproval;unset($changed['scope']['event']);
$reject(fn()=>Selection::validate($economicScope,$held,$changed));
$changed=$economicApproval;$changed['scope']['extra']=null;
$reject(fn()=>Selection::validate($economicScope,$held,$changed));
foreach ([" leading","trailing ","bad\nref","bad\x00ref",str_repeat('a',161)] as $badRef) {
    $changed=$economicApproval;$changed['approval_ref']=$badRef;
    $reject(fn()=>Selection::validate($economicScope,$held,$changed));
}
// The canonical origin key does not encode the cancellation event.
// Read the original #2188 authorization separately from the transfer choice.
$producer=['approved'=>true,'cancellation_event'=>$event,'edition'=>$edition,
    'enrollment_id'=>11,'case_id'=>$case,'released_cents'=>5000,
    'lots'=>[$lotA=>['enrollment_id'=>11,'cents'=>3000],$lotB=>['enrollment_id'=>11,'cents'=>2000]]];
$producerDigest=Selection::producerApprovalDigest($scope,$held,$producer);
$check(strlen($producerDigest)===64);
$reordered=$producer;$reordered['lots']=array_reverse($producer['lots'],true);
$check(Selection::producerApprovalDigest($scope,$held,$reordered)===$producerDigest);
$check(Selection::producerApprovalDigest($scope,[$lotA=>2000],$producer)===$producerDigest);
foreach (['approved'=>false,'cancellation_event'=>$foreign,'edition'=>'2027:01:B','enrollment_id'=>12,
    'case_id'=>$foreign,'released_cents'=>4999,'reuse'=>[],'lots'=>[]] as $field=>$value) {
    $changed=$producer;$changed[$field]=$value;
    $reject(fn()=>Selection::producerApprovalDigest($scope,$held,$changed));
}
foreach ([[$foreign=>1000],[$lotA=>3001],[$lotA=>0],[$lotA=>'3000'],[]] as $wrongOwn)
    $reject(fn()=>Selection::producerApprovalDigest($scope,$wrongOwn,$producer));
$changed=$producer;$changed['lots'][$lotA]['enrollment_id']=12;
$reject(fn()=>Selection::producerApprovalDigest($scope,$held,$changed));
$changed=$producer;$changed['lots'][$lotA]['cents']='3000';
$reject(fn()=>Selection::producerApprovalDigest($scope,$held,$changed));
$changed=$producer;$changed['lots'][$lotA]['cents']=3100;$changed['released_cents']=5100;
$check(Selection::producerApprovalDigest($scope,$held,$changed)!==$producerDigest);
$producerScope=$economicScope+['producer_approval_sha256'=>$producerDigest];
$reject(fn()=>Selection::validate($producerScope,$held,$economicApproval));
$approvedProducer=$economicApproval;$approvedProducer['scope']=$producerScope;
$check(Selection::validate($producerScope,$held,$approvedProducer)['selected']===[$lotA=>3000,$lotB=>1000]);
// No additional payer consent is needed for this selection contract.
// It cannot substitute for either the producer approval or economic proof.
$withoutConsent=$approvedProducer;
unset($withoutConsent['destination_consent'],$withoutConsent['destination_consent_service']);
$check(Selection::validate($producerScope,$held,$withoutConsent)
    ===Selection::validate($producerScope,$held,$approvedProducer));
$changedProducer=$producer;
$changedProducer['lots'][$lotA]['cents']=3100;
$changedProducer['released_cents']=5100;
$changedScope=$producerScope;
$changedScope['producer_approval_sha256']=Selection::producerApprovalDigest($scope,$held,$changedProducer);
$reject(fn()=>Selection::validate($changedScope,$held,$withoutConsent));
$changedHeld=$held;$changedHeld[$lotA]-=100;$changedHeld[$lotB]+=100;
$changedScope=$producerScope;
$changedScope['economic_sha256']=Funds::massEconomicDigest($source,$view,$changedHeld);
$reject(fn()=>Selection::validate($changedScope,$changedHeld,$withoutConsent));
echo "PASS $n mass cancellation selection assertions\n";
