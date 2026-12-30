<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCancellationCommand.php';
function verify2008(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected command result');
}
function reject2008(array $payload,int $paid=9000): void {
    try { IntranetCancellationCommand::normalize($payload,$paid); }
    catch (RuntimeException $error) { verify2008($error->getCode()===409); return; }
    throw new RuntimeException('Invalid request allowed');
}
// A real legacy Usuari may have no department, not a missing identity.
require_once __DIR__.'/../app/Text.php';
require_once __DIR__.'/../app/Usuari.php';
require_once __DIR__.'/../app/SifAuthenticatedActor.php';
$signature=new ReflectionMethod(IntranetCancellationCommand::class,'operatorSignature');
$operator=new Usuari();$operator->setUsuari('operator');$operator->setRols('1');
$operator->setNom('Nom');$operator->setCognoms('Cognoms');
verify2008($operator->getDepart()===null);
verify2008(SifAuthenticatedActor::fromUser($operator)===['operator',['1']]);
verify2008($signature->invoke(null,$operator)===['author'=>'Nom Cognoms','department'=>'']);
$operator->setDepartament('Departament');
verify2008($signature->invoke(null,$operator)===['author'=>'Nom Cognoms','department'=>'Departament']);
$withoutSurname=new Usuari();$withoutSurname->setNom('Nom');
verify2008($signature->invoke(null,$withoutSurname)===['author'=>'Nom','department'=>'']);
try {
    $signature->invoke(null,new Usuari());
    throw new LogicException('Missing operator display name accepted');
} catch (IntranetCancellationValidation $error) {verify2008($error->getCode()===409);}
echo "OK authenticated operator optional signature metadata\n";

$base=['reason'=>'Motiu','notes'=>'Test','skip'=>true,'partial'=>'','choice'=>'NO_PAYMENT'];
$zero=IntranetCancellationCommand::normalize($base,0);
// The DEV preflight must explain the real field limit, not return a generic
// "review enrollment" message for an overlong but otherwise valid draft.
foreach ([
    ['reason'=>str_repeat('à',81), 'expected'=>'El motiu de la baixa no pot superar 80 caràcters.'],
    ['notes'=>str_repeat('à',1501), 'expected'=>'Les observacions internes no poden superar 1500 caràcters.'],
    ['reason'=>'[SIF_TEST]', 'expected'=>'El motiu de la baixa conté caràcters no admesos.'],
] as $entry) {
    $expected=$entry['expected']; unset($entry['expected']);
    try {
        IntranetCancellationCommand::normalize($entry+$base,0);
        throw new RuntimeException('Invalid input accepted');
    } catch (IntranetCancellationValidation $error) {
        verify2008($error->getCode()===409 && $error->getMessage()===$expected);
    }
}
verify2008(IntranetCancellationCommand::normalize(['reason'=>str_repeat('à',80)]+$base,0)['reason']===str_repeat('à',80));
reject2008($base);
reject2008($base+['actor'=>'X'],0);
foreach ([['reason'=>' '],['reason'=>str_repeat('à',81)],['skip'=>'false'],['notes'=>'[SIF_UC006:abc]'],['choice'=>'REFUND_TOTAL']] as $delta) {
    reject2008($delta+$base,0);
}
foreach (['KEEP','REFUND_PARTIAL','REFUND_TOTAL','REVIEW'] as $choice) {
    $in=['choice'=>$choice,'partial'=>$choice==='REFUND_PARTIAL'?'30,00':'']+$base;
    $decision=IntranetCancellationCommand::normalize($in,9000);
    verify2008($decision['refund']+$decision['keep']+$decision['hold']===9000);
    if ($choice==='REFUND_PARTIAL') verify2008($decision['keep']===6000 && $decision['refund']===3000);
    if ($choice==='REVIEW') verify2008($decision['hold']===9000);
}
foreach (['KEEP','REFUND_PARTIAL'] as $choice) {
    $in=['choice'=>$choice,'partial'=>$choice==='REFUND_PARTIAL'?'30':'','notes'=>'  ']+$base;
    reject2008($in);
}
foreach (['REFUND_TOTAL','REVIEW'] as $choice) {
    verify2008(IntranetCancellationCommand::normalize(['choice'=>$choice,'notes'=>'']+$base,9000)['choice']===$choice);
}
foreach (['0','90.00','-1','1e1','10.123','100',''] as $v) reject2008(['choice'=>'REFUND_PARTIAL','partial'=>$v]+$base);
$row=['ID'=>5,'PAGAMENT'=>'0.00','FACTURA_RELACIONADA'=>null,'FRACCIONAT'=>0,'FRACCIO'=>0,'paid_at'=>null];
$snapshot=['enrollment_id'=>5,'invoice_count'=>0,'related_invoice_count'=>0,'fiscal_status'=>'NO_ISSUED_INVOICE',
 'fund_source'=>'SIF_PAYMENT_ALLOCATION_FALLBACK','fund_attribution_review_required'=>false,
 'invoice_before_payment_detected'=>false,'available_funds'=>'0.00','net_paid_allocated'=>'0.00'];
verify2008(IntranetCancellationCommand::automatic($row,$snapshot,$zero));
$partial=IntranetCancellationCommand::normalize(['choice'=>'REFUND_PARTIAL','partial'=>'30']+$base,9000);
$initialJob=['phase'=>'PREPARING','request_id'=>'CANCEL-lost','enrollment_id'=>5];
$previewCase=['snapshot'=>$snapshot,'request_id'=>'CANCEL-lost','enrollment_id'=>5,'state'=>'DECISION_REQUIRED'];
$recoverIndividual=static fn(array $case, bool $pay, array $draft): string =>
    IntranetCancellationCommand::recoveredPreparationPhase(
        ['_http_status'=>200,'ok'=>true,'case'=>$case],$initialJob,['state'=>'1']+$row,$draft,$pay,true);
verify2008($recoverIndividual($previewCase,true,$zero)==='READY');
verify2008($recoverIndividual($previewCase,false,$zero)==='REVIEW');
verify2008($recoverIndividual($previewCase,true,$partial)==='REVIEW');
foreach ([['request_id'=>'CANCEL-other'],['enrollment_id'=>7],['state'=>'COMPLETED'],
          ['snapshot'=>['enrollment_id'=>7]+$snapshot],['decision'=>['mode'=>'INTRA_2008']]] as $badPreview) {
    try { $recoverIndividual($badPreview+$previewCase,true,$zero); verify2008(false); }
    catch (DomainException $expected) {}
}
foreach (array_keys($snapshot) as $key) {
    $changed=$snapshot; unset($changed[$key]);
    verify2008(!IntranetCancellationCommand::automatic($row,$changed,$zero));
}
foreach (['PAGAMENT'=>'5.00','FRACCIONAT'=>1,'FACTURA_RELACIONADA'=>'F1','paid_at'=>'2026-01-02'] as $key=>$v) {
    verify2008(!IntranetCancellationCommand::automatic([$key=>$v]+$row,$snapshot,$zero));
}
foreach (['invoice_before_payment_detected'=>true,'fund_attribution_review_required'=>true,'available_funds'=>'1.00','invoice_count'=>1] as $key=>$v) {
    verify2008(!IntranetCancellationCommand::automatic($row,[$key=>$v]+$snapshot,$zero));
}
echo "OK cancellation decisions\n";

$midnight=new DateTimeImmutable('2026-12-17 00:00:00',new DateTimeZone('Europe/Madrid'));
verify2008(IntranetCancellationModal::tutorDue('1','2026-12-01',$midnight->modify('-1 second')));
verify2008(!IntranetCancellationModal::tutorDue('1','2026-12-01',$midnight));
$db=new PDO('sqlite::memory:');
$notices=new ReflectionMethod(IntranetCancellationCommand::class,'notices');
$read=static fn(string $state)=>$notices->invoke(null,$db,['state'=>$state,'ANY'=>'2026','CURS'=>'EE','MES'=>'12','Grup'=>'A']);
verify2008($read('0')===['tutor_hash'=>null]);
$db->exec("CREATE TABLE curs(ID_CURS,ID_AULA,DATAF);
    CREATE TABLE aula(ID_AULA,AULA,ID_CUHO INTEGER);
    INSERT INTO curs VALUES ('2026EE12',1,'2020-01-01');
    INSERT INTO aula VALUES (1,'A',2)");
verify2008($read('1')===['tutor_hash'=>null]);
$db->exec("UPDATE curs SET DATAF='2099-12-01';
    CREATE TABLE rel_cuho(id_cuho INTEGER,id_hono);
    CREATE TABLE honoraris(ID,DNI_TUTOR,PERFIL);
    CREATE TABLE personal(DNI,NOM,MAIL_PRISMA);
    INSERT INTO honoraris VALUES(3,'T','tutor');
    INSERT INTO rel_cuho VALUES(2,3)");
foreach (['missing','unique','duplicate'] as $case) {
    if ($case!=='missing') $db->exec("INSERT INTO personal VALUES('T','Tutoria',' Test@example.org ')");
    try {
        $result=$read('1');
        verify2008($case==='unique' && $result===['tutor_hash'=>hash('sha256','test@example.org')]);
    } catch (RuntimeException $error) {
        verify2008($case!=='unique' && $error->getCode()===409);
    }
}
echo "OK tutor eligibility and identity\n";

$invoice=['fiscal_role'=>'ROOT','num_visible'=>'F-1','total'=>'90.00','billing_nif'=>'PRIVATE',
    'billing_name'=>'Private name','uuid_factura'=>'PrivateUUID','enrollment_attribution'=>'EXCLUSIVE_OR_SINGLE_ENROLLMENT'];
$credit=['fiscal_role'=>'RECTIFICATIVE','num_visible'=>'R-1','total'=>'-30.00']+$invoice;
$live=['invoices'=>[$invoice,$credit],'invoice_count'=>1,'related_invoice_count'=>2,
    'fund_source'=>'ENROLLMENT_FUND_LEDGER','available_funds'=>'90.00','fiscal_status'=>'RECTIFICATION_PRESENT']+$snapshot;
$view=IntranetCancellationCommand::review($row,$live,$partial);
verify2008($view['issues']===['RECTIFIED','APPROVAL'] && $view['refund']===3000 && $view['keep']===6000);
verify2008($view['documents'][1]===['role'=>'RECTIFICATIVE','number'=>'R-1','total'=>'-30.00']);
verify2008(stripos(json_encode($view),'private')===false);
$before=IntranetCancellationCommand::review($row,['invoices'=>[$invoice],'invoice_count'=>1,
    'related_invoice_count'=>1,'invoice_before_payment_detected'=>true]+$snapshot,$zero);
verify2008($before['issues']===['CLASSIFY']);
$bad=IntranetCancellationCommand::review($row,['invoices'=>[['enrollment_attribution'=>'REVIEW_REQUIRED']+$invoice],
    'available_funds'=>'40.00','fund_attribution_review_required'=>true]+$live,$partial);
verify2008(!array_diff(['INCOMPLETE','BALANCE','SHARED','OWNER'],$bad['issues']));
$over=IntranetCancellationCommand::review(['A_PAGAR'=>'80.00']+$row,$live,$partial);
verify2008(in_array('EXCESS',$over['issues'],true) && !in_array('APPROVAL',$over['issues'],true));
$unbilled=IntranetCancellationCommand::review(['A_PAGAR'=>'90.00']+$row,$snapshot,$partial);
verify2008(in_array('PAID_WITHOUT_INVOICE',$unbilled['issues'],true) && !in_array('APPROVAL',$unbilled['issues'],true));
verify2008($bad['documents'][0]['scope']==='unattributed');
$member=['enrollment_attribution'=>'GROUPED_UC004_MEMBER','document_total'=>'250.00','total'=>'30.00']+$invoice;
$scoped=IntranetCancellationCommand::review(['FRACCIONAT'=>1]+$row,
    ['invoices'=>[$member,$credit]]+$live,$partial);
verify2008($scoped['documents'][0]===['role'=>'ROOT','number'=>'F-1','total'=>'30.00','scope'=>'member']);
verify2008(in_array('INSTALMENTS',$scoped['issues'],true) && !str_contains(json_encode($scoped),'250.00'));
$link=['UUID_FACTURA_RECTIFICADA'=>'PrivateUUID','UUID_FACTURA_RECTIFICATIVA'=>'PrivateR','MODE_RECTIFICACIO'=>'DIFERENCIES'];
$actualRoot=$invoice+['estat_factura'=>'ISSUED','net_paid'=>'90.00','rectifies'=>[],'rectifications'=>[]];
$actual=['invoices'=>[$actualRoot],'fiscal_roots'=>[$actualRoot],'invoice_count'=>1,'related_invoice_count'=>1,
    'fund_source'=>'ENROLLMENT_FUND_LEDGER','available_funds'=>'90.00','net_paid_allocated'=>'90.00','fund_attribution_review_required'=>false]+$snapshot;
verify2008(IntranetCancellationCommand::nativeFiscalCheck($actual,$partial,9000)==='AUTO');
verify2008(IntranetCancellationCommand::nativeFiscalCheck($actual,$partial,10000)==='AUTO');
verify2008(IntranetCancellationCommand::nativeFiscalCheck($actual,$partial,8999)==='REQUIRED');
verify2008(IntranetCancellationCommand::nativeFiscalCheck(array_replace($actual,['net_paid_allocated'=>'89.99']),$partial,10000)==='REQUIRED');
$instRow=array_replace($row,['A_PAGAR'=>'180.00']);
$instView=IntranetCancellationCommand::review($instRow,$actual,$partial);
verify2008($instView['native_fiscal_check']==='AUTO'&&$instView['outstanding_cents']===9000
    &&$instView['invoiced_outstanding_cents']===0&&in_array('INSTALMENTS',$instView['issues'],true));
$advanceRoot=array_replace($actualRoot,['total'=>'180.00']);
$advance=array_replace($actual,['invoices'=>[$advanceRoot],'fiscal_roots'=>[$advanceRoot]]);
$advanceView=IntranetCancellationCommand::review($instRow,$advance,$partial);
verify2008($advanceView['native_fiscal_check']==='REQUIRED'&&$advanceView['outstanding_cents']===9000
    &&$advanceView['invoiced_outstanding_cents']===9000);
$instFull=array_replace($partial,['choice'=>'REFUND_TOTAL','refund'=>9000,'keep'=>0]);
verify2008(IntranetCancellationCommand::nativeFiscalCheck($actual,$instFull,18000)==='AUTO');
verify2008(IntranetCancellationCommand::nativeFiscalCheck($advance,$instFull,18000)==='REQUIRED');
$unpaidRoot=array_replace($advanceRoot,['net_paid'=>'0.00']);
$unpaidInvoice=array_replace($advance,['invoices'=>[$unpaidRoot],'fiscal_roots'=>[$unpaidRoot],
    'available_funds'=>'0.00','net_paid_allocated'=>'0.00','fund_source'=>'SIF_PAYMENT_ALLOCATION_FALLBACK',
    'invoice_before_payment_detected'=>true]);
$unpaidView=IntranetCancellationCommand::review($instRow,$unpaidInvoice,$zero);
verify2008($unpaidView['invoiced_outstanding_cents']===18000&&in_array('INSTALMENTS',$unpaidView['issues'],true));
verify2008(IntranetCancellationCommand::review($instRow,array_replace($actual,['related_invoice_count'=>2]),$partial)['invoiced_outstanding_cents']===null);
$issuedRoot=array_replace($actualRoot,['estat_factura'=>'RECTIFIED','rectifications'=>[$link]]);
$issuedRect=array_replace($credit,['uuid_factura'=>'PrivateR','estat_factura'=>'ISSUED','net_paid'=>'0.00','rectifies'=>[$link],'rectifications'=>[]]);
$issued=array_replace($actual,['invoices'=>[$issuedRoot,$issuedRect],'fiscal_roots'=>[$issuedRoot],'related_invoice_count'=>2]);
verify2008(IntranetCancellationCommand::nativeFiscalCheck($issued,$partial,9000)==='DOCUMENTED');
// If the fiscal owner explicitly resolved the pre-issued balance, recover
// only the actual document, never infer rectification from the refund.
$advanceIssuedRoot=array_replace($issuedRoot,['total'=>'180.00']);
$advanceIssued=static fn(string $total):array=>array_replace($issued,['fiscal_roots'=>[$advanceIssuedRoot],
    'invoices'=>[$advanceIssuedRoot,array_replace($issuedRect,['total'=>$total])]]);
verify2008(IntranetCancellationCommand::nativeFiscalCheck($advanceIssued('-90.00'),$instFull,18000)==='AMOUNT');
verify2008(IntranetCancellationCommand::nativeFiscalCheck($advanceIssued('-180.00'),$instFull,18000)==='DOCUMENTED');
verify2008(IntranetCancellationCommand::nativeFiscalCheck($advanceIssued('-120.00'),$partial,18000)==='DOCUMENTED');
verify2008(IntranetCancellationCommand::nativeFiscalCheck($advanceIssued('-30.00'),$partial,18000)==='AMOUNT');
verify2008(IntranetCancellationCommand::nativeFiscalCheck(array_replace($issued,['invoices'=>[$issuedRoot,array_replace($issuedRect,['estat_factura'=>'DRAFT'])]]),$partial,9000)==='SCOPE');
verify2008(IntranetCancellationCommand::nativeFiscalCheck(array_replace($issued,['invoices'=>[$issuedRoot,array_replace($issuedRect,['total'=>'-29.99'])]]),$partial,9000)==='AMOUNT');
verify2008(IntranetCancellationCommand::nativeFiscalCheck(array_replace($issued,['invoices'=>[$issuedRoot,array_replace($issuedRect,['total'=>'-90.00'])]]),$partial,9000)==='RETENTION');
verify2008(IntranetCancellationCommand::nativeFiscalCheck(array_replace($issued,['invoices'=>[$issuedRoot,array_replace($issuedRect,['rectifies'=>[array_replace($link,['MODE_RECTIFICACIO'=>'SUBSTITUCIO'])]])]]),$partial,9000)==='SCOPE');
echo "OK limited invoice and economic projection\n";

putenv('INTRA_CANCELLATION_2008_PAID=1');
$job=['request_id'=>'test','enrollment_id'=>5,'source_hash'=>str_repeat('a',64),'input_hash'=>str_repeat('b',64)];
$intent=$partial+['notices'=>['tutor_hash'=>null],'mail'=>['author'=>'QA']];
$decision=['mode'=>'INTRA_2008','economic_action'=>'REFUND_PARTIAL','fiscal_action'=>'RECTIFICATION_COMPLETED',
    'administrative_reason'=>$intent['reason'],'source_hash'=>$job['source_hash'],'input_hash'=>$job['input_hash'],
    'paid'=>9000,'refund'=>3000,'keep'=>6000,'hold'=>0,'skip'=>true,'tutor_hash'=>null];
$case=['request_id'=>'test','enrollment_id'=>5,'transitional_current'=>true,'decision'=>$decision];
verify2008(IntranetCancellationCommand::approved($case,$job,$intent));
foreach (['input_hash'=>'changed','source_hash'=>'changed','skip'=>false,'keep'=>0,'paid'=>8900,
    'tutor_hash'=>'changed','fiscal_action'=>'PENDING','economic_action'=>'KEEP'] as $key=>$value) {
    verify2008(!IntranetCancellationCommand::approved(['decision'=>[$key=>$value]+$decision]+$case,$job,$intent));
}
verify2008(!IntranetCancellationCommand::approved(['transitional_current'=>false]+$case,$job,$intent));
$retainedIntent=array_replace($intent,['choice'=>'KEEP','refund'=>0,'keep'=>9000]);
$retainedDecision=array_replace($decision,['economic_action'=>'KEEP','refund'=>0,'keep'=>9000,
    'fiscal_action'=>'NO_FISCAL_EFFECT','obligation_disposition'=>'RETAINED','price_cents'=>12000,'protected_cents'=>12000]);
$retainedCase=array_replace($case,['decision'=>$retainedDecision,'result'=>['reservation_id'=>null]]);
verify2008(IntranetCancellationCommand::approved($retainedCase,$job,$retainedIntent));
foreach (['protected_cents'=>0,'obligation_disposition'=>'UNCHANGED','price_cents'=>9000] as $field=>$value) {
    verify2008(!IntranetCancellationCommand::approved(array_replace($retainedCase,
        ['decision'=>[$field=>$value]+$retainedDecision]),$job,$retainedIntent));
}
verify2008(!IntranetCancellationCommand::approved(array_replace($retainedCase,
    ['result'=>['reservation_id'=>'unexpected']]),$job,$retainedIntent));
echo "OK approved decision binding\n";


// MySQL JSON canonical ordering differs from the original application digest.
$canonical=$partial+['notices'=>['tutor_hash'=>null],'mail'=>[
    'student_hash'=>str_repeat('c',64),'author'=>'QA','department'=>'Secretaria',
    'course'=>['TITOL'=>'Prova','DATAI'=>'2026-01-08'],'more'=>false]];
$hash=hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR));
$sort=static function(array $a) use (&$sort): array {
    ksort($a); foreach ($a as &$v) if (is_array($v)) $v=$sort($v); return $a;
};
verify2008(IntranetCancellationCommand::restoreIntent($sort($canonical),$hash)===$canonical);
verify2008(IntranetCancellationCommand::restoreIntent($sort($zero),hash('sha256',json_encode($zero,JSON_THROW_ON_ERROR)))===$zero);
foreach ([['reason'=>'Different'],['refund'=>4000],['notes'=>''],['unknown'=>true],['mail'=>[]]] as $change) {
    try { IntranetCancellationCommand::restoreIntent($change+$canonical,$hash); }
    catch (RuntimeException $error) { verify2008($error->getCode()===409); continue; }
    throw new RuntimeException('Invalid journal permitted');
}
$public=new ReflectionMethod(IntranetCancellationCommand::class,'publicDraft');
verify2008($public->invoke(null,$canonical)===$partial);
echo "OK normalized journal and safe draft projection\n";

// A settled V5 refund must not prevent the notification-only recovery
// of an already acknowledged academic cancellation.
$job['phase']='BLOCKING_PAY';
$job['actor']='operator';
$rowAck=['ID'=>5,'ANY'=>'2026','MES'=>'12','CURS'=>'EE','Grup'=>'A','usuari'=>'fixture','CORREU'=>'test@example.org',
    'state'=>'X','PERENNE'=>'X','DATA_BAIXA'=>'2026-12-20 12:00:00','MOTIU_BAIXA'=>$intent['reason'],'QUI_BAIXA'=>'operator','IDPAG'=>91,'PAGAMENT'=>'60.00'];
$identity=array_intersect_key($rowAck,array_flip(['ID','ANY','MES','CURS','Grup','usuari','CORREU']));
$identity['notes']=$intent['notes'];
$identity['original_idpag']=91;
$rowAck['OBSERVACIONS']='[SIF_UC006:'.hash('sha256',json_encode([$job['request_id'],'operator',$intent['reason'],$identity],JSON_THROW_ON_ERROR)).':10]';
$caseAck=['state'=>'ACADEMIC_APPLIED','transitional_current'=>false,'transitional_acknowledged'=>true,
    'result'=>['academic'=>['moodle_status'=>'REVOKED','legacy_status'=>'CANCELLED','uuid_academic_event'=>'ack']]]+$case;
verify2008(IntranetCancellationCommand::acknowledged($caseAck,$job,$rowAck,$intent,'operator'));
verify2008(!IntranetCancellationCommand::approved($caseAck,$job,$intent));
foreach (['IDPAG'=>92,'CORREU'=>'other@example.org','state'=>'1','PERENNE'=>'1','OBSERVACIONS'=>'','QUI_BAIXA'=>'other'] as $key=>$value) {
    verify2008(!IntranetCancellationCommand::acknowledged($caseAck,$job,[$key=>$value]+$rowAck,$intent,'operator'));
}
foreach (['ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED','DECISION_REQUIRED'] as $state) {
    verify2008(!IntranetCancellationCommand::acknowledged(['state'=>$state]+$caseAck,$job,$rowAck,$intent,'operator'));
}
verify2008(!IntranetCancellationCommand::acknowledged(['transitional_acknowledged'=>false]+$caseAck,$job,$rowAck,$intent,'operator'));
echo "OK notification-only recovery after V5 settlement\n";

// Notification-only recovery of NO_PAYMENT is independent of the PAID gate,
 // but must still match the original no-cash decision and academic marker.
putenv('INTRA_CANCELLATION_2008_PAID=0');
$zeroIntent=$zero+['notices'=>['tutor_hash'=>null],'mail'=>['author'=>'QA']];
$zeroRow=array_replace($rowAck,$row,['DATA_BAIXA'=>'2026-12-20 12:00:00','MOTIU_BAIXA'=>$zeroIntent['reason']]);
$zeroDecision=['economic_action'=>'NO_RETURN','fiscal_action'=>'NO_FISCAL_EFFECT',
    'administrative_reason'=>$zeroIntent['reason'],'requires_review'=>false,'refund_confirmed'=>false,
    'return_amount'=>'0.00','credit_amount'=>'0.00','compensation_amount'=>'0.00','non_return_amount'=>'0.00'];
$zeroCase=['request_id'=>$job['request_id'],'enrollment_id'=>5,'state'=>'ACADEMIC_APPLIED',
    'decision'=>$zeroDecision,'snapshot'=>$snapshot,'result'=>['uuid_operational_event'=>'economic-ack',
    'academic'=>$caseAck['result']['academic']]];
verify2008(IntranetCancellationCommand::acknowledged($zeroCase,$job,$zeroRow,$zeroIntent,'operator'));
foreach (['ACADEMIC_REVIEW_REQUIRED','ECONOMIC_FISCAL_APPLIED','DECISION_REQUIRED'] as $state)
    verify2008(!IntranetCancellationCommand::acknowledged(['state'=>$state]+$zeroCase,$job,$zeroRow,$zeroIntent,'operator'));
foreach (['PAGAMENT'=>'1.00','IDPAG'=>92,'DATA_BAIXA'=>null,'FACTURA_RELACIONADA'=>'F1','OBSERVACIONS'=>''] as $key=>$value)
    verify2008(!IntranetCancellationCommand::acknowledged($zeroCase,$job,[$key=>$value]+$zeroRow,$zeroIntent,'operator'));
foreach (['return_amount'=>'1.00','administrative_reason'=>'Other','requires_review'=>true] as $key=>$value)
    verify2008(!IntranetCancellationCommand::acknowledged(['decision'=>[$key=>$value]+$zeroDecision]+$zeroCase,$job,$zeroRow,$zeroIntent,'operator'));
verify2008(!IntranetCancellationCommand::acknowledged(['result'=>['academic'=>$caseAck['result']['academic']]]+$zeroCase,$job,$zeroRow,$zeroIntent,'operator'));
verify2008(!IntranetCancellationCommand::acknowledged($caseAck,$job,$rowAck,$intent,'operator'));
echo "OK zero-payment notification-only recovery and no paid gate bypass\n";

putenv('INTRA_CANCELLATION_2008_PAID=1');
$unpaidDecision=array_replace($decision,['economic_action'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'keep'=>0,'hold'=>0,
    'obligation_disposition'=>'UNCHANGED','fiscal_action'=>'NO_FISCAL_EFFECT']);
$unpaidCase=array_replace($case,['decision'=>$unpaidDecision,'result'=>['reservation_id'=>null]]);
verify2008(IntranetCancellationCommand::approved($unpaidCase,$job,$zeroIntent));
verify2008(IntranetCancellationCommand::approved(['decision'=>['fiscal_action'=>'RECTIFICATION_COMPLETED']+$unpaidDecision]+$unpaidCase,$job,$zeroIntent));
verify2008(!IntranetCancellationCommand::approved(['decision'=>['obligation_disposition'=>'RELEASED']+$unpaidDecision]+$unpaidCase,$job,$zeroIntent));
verify2008(!IntranetCancellationCommand::approved(['result'=>['reservation_id'=>'invalid']]+$unpaidCase,$job,$zeroIntent));
$unpaidAck=array_replace($unpaidCase,['state'=>'ACADEMIC_APPLIED','transitional_current'=>false,'transitional_acknowledged'=>true,
    'result'=>['reservation_id'=>null,'uuid_operational_event'=>'economic-ack','academic'=>$caseAck['result']['academic']]]);
verify2008(IntranetCancellationCommand::acknowledged($unpaidAck,$job,$zeroRow,$zeroIntent,'operator'));
verify2008(!IntranetCancellationCommand::acknowledged($unpaidAck,$job,['PAGAMENT'=>'1.00']+$zeroRow,$zeroIntent,'operator'));
putenv('INTRA_CANCELLATION_2008_PAID=0');
verify2008(!IntranetCancellationCommand::approved($unpaidCase,$job,$zeroIntent));
echo "OK approved unpaid invoice handoff and recovery\n";

$completed=new ReflectionMethod(IntranetCancellationCommand::class,'completed');
$ref='CANCEL-'.str_repeat('a',32);
$receipt=$completed->invoke(null,$ref,$canonical);
verify2008($receipt['recorded_decision']===$partial && $receipt['expects_case']===true
    && $receipt['withdrawal_reference']===$ref && !isset($receipt['ticket']));
foreach (['final_ticket','course_cancellation'] as $origin) {
    verify2008($completed->invoke(null,$ref,[$origin=>'bound']+$canonical)===['ok'=>true,'phase'=>'COMPLETE']);
}
echo "OK completed individual cancellation projection\n";

// A balance is not the signed payment-method evidence needed by a command.
$balanceReply=['ok'=>true,'read_only'=>true,'coverage'=>'SELECTED_ENROLLMENT_BALANCES',
    'rows'=>[['id'=>123,'status'=>'WEB_ONLY','total_cents'=>9000,'paid_cents'=>3000,'pending_cents'=>6000]]];
foreach (['WEB_ONLY','RECEIPTS_MATCHED'] as $status) {
    $balanceReply['rows'][0]['status']=$status;
    $projection=['display_balance'=>IntranetCancellationModal::displayBalance(123,$balanceReply),'payment_warning'=>'Revisa <PAY>'];
    $html=IntranetCancellationModal::render(true,['INSCRIT'=>'1','projection'=>$projection]);
    foreach (['90,00 €','30,00 €','60,00 €','Només consulta','Revisa &lt;PAY&gt;','data-paid=""','Referència de factura WEB no verificada'] as $value)
        verify2008(str_contains($html,$value));
    foreach (['data-prepare','name="prisma-baixa"','data-mail="NO_PAYMENT"','Sense referència de factura a WEB'] as $value)
        verify2008(!str_contains($html,$value));
}
foreach ([['id'=>124],['pending_cents'=>5999],['paid_cents'=>null]] as $change) {
    $bad=$balanceReply;
    $bad['rows'][0]=$change+$bad['rows'][0];
    try {
        IntranetCancellationModal::displayBalance(123,$bad);
        throw new RuntimeException('Invalid balance accepted');
    } catch (UnexpectedValueException) {}
}
foreach (['NOT_APPLICABLE','REVIEW'] as $status) {
    $balanceReply['rows']=[['id'=>123,'status'=>$status,'total_cents'=>null,'paid_cents'=>null,'pending_cents'=>null]];
    verify2008(IntranetCancellationModal::displayBalance(123,$balanceReply)===null);
}
echo "PASS withdrawal balance display, scope and command isolation\n";

require_once __DIR__.'/../app/IntranetCancellationOperator.php';
verify2008(IntranetCancellationOperator::individual($operator)===['author'=>'Nom Cognoms','department'=>'Departament']);
verify2008(IntranetCancellationOperator::individual($withoutSurname)===['author'=>'Nom','department'=>'']);
$minimal=new Usuari();
$minimal->setUsuari('operator');
$minimal->replaceRols('1');
[$username]=SifAuthenticatedActor::fromUser($minimal);
$before=serialize($minimal);
$profileClass=new ReflectionClass(IntranetCancellationOperator::class);
$profile=$profileClass->getMethod('verifiedProfile');
$directory=new PDO('sqlite::memory:');
$directory->exec("CREATE TABLE usuaris(USUARI TEXT COLLATE NOCASE,NOM,COGNOMS,DEPARTAMENT);
    INSERT INTO usuaris VALUES('operator','Núria',NULL,'Secretaria'),('other','Altres','Dades',NULL)");
$statement=$directory->prepare($profileClass->getConstant('SQL'));
$statement->execute([$username]);
$rows=$statement->fetchAll(PDO::FETCH_NUM);
verify2008($profile->invoke(null,$username,$rows)===['author'=>'Núria','department'=>'Secretaria']);
verify2008($before===serialize($minimal) && $minimal->getNom()===null);
foreach ([[],array_merge($rows,$rows),[['Operator','Nom',null,null]],[['operator',null,' ',null]],
    [['operator',[],null,null]],[['operator','Nom',null,"bad\nheader"]]] as $invalidRows) {
    try {
        $profile->invoke(null,$username,$invalidRows);
        throw new LogicException('Invalid operator profile accepted');
    } catch (UnexpectedValueException $expected) {}
}
echo "OK cancellation INTRA signature, exact principal and optional metadata\n";

$sessionActor=new Usuari();
$sessionActor->replaceProfile('Núria','Serra',null);
verify2008(IntranetCancellationCommand::individualSignature($sessionActor)===['author'=>'Núria Serra','department'=>'']);
$sessionActor->replaceProfile(null,null,null);
try {
    IntranetCancellationCommand::individualSignature($sessionActor);
    throw new LogicException('Unsigned individual request accepted');
} catch (IntranetCancellationValidation $failure) {
    verify2008($failure->getCode()===409 && str_contains($failure->getMessage(),'signatura'));
}
echo "OK individual preview and command use a verified profile\n";

$availability=new ReflectionMethod(IntranetCancellationCommand::class,'individualStatus');
$missing=['_http_status'=>404,'ok'=>false,'error'=>'Cancellation case not found'];
$found=['_http_status'=>200,'ok'=>true,'case'=>['request_id'=>'test','enrollment_id'=>17,'state'=>'DECISION_REQUIRED']];
verify2008($availability->invoke(null,$missing,'test',17)==='absent');
verify2008($availability->invoke(null,$found,'test',17)==='present');
foreach ([[],['error'=>'Not Found']+$missing,['_http_status'=>403]+$missing,
    ['case'=>$found['case']]+$missing,['ok'=>false]+$found,['_http_status'=>503]+$found] as $failedStatus)
    verify2008($availability->invoke(null,$failedStatus,'test',17)==='unverified');
verify2008($availability->invoke(null,$found,'other',17)==='unverified');
verify2008($availability->invoke(null,$found,'test',18)==='unverified');
foreach (['academic'=>'WEB','status'=>'expedient','preview'=>'econòmica'] as $stage=>$word) {
    $error=new IntranetCancellationPreviewFailure($stage,new RuntimeException('unsafe upstream text',502));
    verify2008($error->getCode()===503 && str_contains($error->getMessage(),$word)
        && !str_contains($error->getMessage(),'unsafe'));
}
echo "OK individual SIF status, case binding and safe preview failures\n";

// Only PAY's closed individual candidate status is accepted; no use of
// an unknown string or cross-app issue gate as commercial evidence.
$autoReview=['native_fiscal_check'=>'AUTO','documents'=>[]];
$payCode='AL012_FISCAL_UC074_ROLES_CONFIG';
$blocked=IntranetCancellationCommand::withFiscalAuthority($autoReview,['fiscal_auto_preflight'=>$payCode]);
verify2008($blocked['fiscal_auto_preflight']['ready']===false
    &&$blocked['fiscal_auto_preflight']['reason']===$payCode
    &&str_contains($blocked['fiscal_auto_preflight']['message'],'UC074'));
verify2008(IntranetCancellationCommand::fiscalAuthorityDiagnostic($payCode)[0]===503);
verify2008(IntranetCancellationCommand::fiscalAuthorityDiagnostic('AL012_FISCAL_UC005_PERMISSION')[0]===403);
verify2008(IntranetCancellationCommand::withFiscalAuthority($autoReview,['fiscal_auto_preflight'=>'READY'])['fiscal_auto_preflight']===['ready'=>true]);
verify2008(IntranetCancellationCommand::withFiscalAuthority($autoReview,[])===$autoReview);
$unknown=IntranetCancellationCommand::withFiscalAuthority($autoReview,['fiscal_auto_preflight'=>'private backend credentials']);
verify2008($unknown['fiscal_auto_preflight']['reason']==='UNVERIFIED'
    &&!str_contains(json_encode($unknown),'private backend'));
foreach(['REQUIRED','CLASSIFICATION','DOCUMENTED','SCOPE'] as $check){
    $manual=['native_fiscal_check'=>$check];
    verify2008(IntranetCancellationCommand::withFiscalAuthority($manual,['fiscal_auto_preflight'=>$payCode])===$manual);
}
echo "PASS AL012 authority preflight DTO and fail-closed display\n";

$manual=IntranetCancellationCommand::withFiscalAuthority($autoReview,['fiscal_auto_document'=>'MANUAL_REVIEW','fiscal_auto_preflight'=>'READY']);
verify2008($manual['native_fiscal_check']==='REQUIRED'&&$manual['fiscal_auto_document']==='MANUAL_REVIEW'
    &&!isset($manual['fiscal_auto_preflight']));
foreach(['UNVERIFIED','private unknown',null] as $invalid){
    $notReady=IntranetCancellationCommand::withFiscalAuthority($autoReview,['fiscal_auto_document'=>$invalid,'fiscal_auto_preflight'=>'READY']);
    verify2008($notReady['native_fiscal_check']==='SCOPE'&&$notReady['fiscal_auto_document']==='UNVERIFIED'
        &&!isset($notReady['fiscal_auto_preflight']));
}
verify2008(IntranetCancellationCommand::withFiscalAuthority($autoReview,['fiscal_auto_document'=>'READY','fiscal_auto_preflight'=>$payCode])===$blocked);
verify2008(IntranetCancellationCommand::withFiscalAuthority(['native_fiscal_check'=>'DOCUMENTED'],
    ['fiscal_auto_document'=>'MANUAL_REVIEW'])===['native_fiscal_check'=>'DOCUMENTED']);
echo "PASS AL012 document eligibility DTO with manual and unverified paths\n";
