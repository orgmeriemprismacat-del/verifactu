<?php
declare(strict_types=1);
require __DIR__.'/Support/RectificationCompositionFixture.php';
if (!method_exists(Prisma\Sif\Service\FiscalCorrectionClassifier::class,'approvedRectificationContext')) {fwrite(STDERR,"NO EXECUTAT: current UC074 approval-context owner is required.\n");exit(2);}
require __DIR__.'/Support/RectificationIssuerMemoryFixture.php';
use Prisma\Sif\Service\{FiscalCorrectionClassifier,FiscalCorrectionDecisionGuard,RectificationDecisionFingerprint,ManualRectificationPayloadBuilder,ManualRectificationService,RectificationCommandService,PayloadIdempotencyValidator};
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\{ManualPaymentInvoiceRepository,FiscalCorrectionDecisionRepository,SifAuditEventRepository,RectificationRepository,OperationalEventRepository};
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Tests\Integration\IssueInvoiceTest;
$pass=0;$fail=0;
function issueCheck(bool $ok,string $name):void{global $pass,$fail;echo($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
// Freeze a valid official original through the real mapper/record factory. No DB
// write is performed here; this is the initial source state of the fixture.
$sourcePayload=Prisma\Sif\Tests\Support\Fixtures::invoicePayload();
$sourcePayload['created_by']='fixture';
$sourceAt=new DateTimeImmutable('2026-10-01 10:00:00',new DateTimeZone('Europe/Madrid'));
$frozen=(new Prisma\Sif\Aeat\FiscalSnapshotFactory())->freeze($sourcePayload,$invoice['NUM_VISIBLE'],$sourceAt);
$official=(new Prisma\Sif\Aeat\RegistrationSnapshot())->invoice($db,['LAST_FISCAL_ORDER'=>0],$frozen,$sourceAt);
$record=$db->record;$record['PAYLOAD_JSON']=json_encode(['aeat'=>$official]);
foreach(['R1','R3','R4'] as $type){foreach([['DIFERENCIES','-20.00'],['DIFERENCIES','20.00'],['SUBSTITUCIO','100.00'],['SUBSTITUCIO','140.00']] as [$mode,$amount]){
    $db=new IssuerMemoryPdo($invoice,$record);
    $invoices=new ManualPaymentInvoiceRepository();$builder=new ManualRectificationPayloadBuilder();
    $classifier=new FiscalCorrectionClassifier($db,new TransactionRunner($db),$invoices,new FiscalCorrectionDecisionRepository(),new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),$builder,new RectificationDecisionFingerprint(),'TEST','TEST-POLICY');
    $commands=new RectificationCommandService($db,$invoices,$builder,new ManualRectificationService($invoices,new RectificationRepository(),$builder,IssueInvoiceTest::serviceFor($db)),new FiscalCorrectionDecisionGuard(),new PayloadIdempotencyValidator(),new SifAuditEventRepository(new UuidGenerator()),new OperationalEventRepository(new UuidGenerator()),'TEST',requireSourceFingerprint:true);
    $input=['amount'=>$amount,'reason'=>'PREAPPROVED_CASE','mode'=>$mode,'reference'=>'CONFIRM-PATH-'.$type.'-'.$mode];
    try{
        $approval=$classifier->approveRectification($actor,$uuid,$input,['reason_code'=>'PREAPPROVED_CASE','invoice_type'=>$type,'rectification_mode'=>$mode]);
        $context=$classifier->approvedRectificationContext($actor,$uuid,$approval['decision_event_uuid']);
        $decision=$context['classification'];$preview=$commands->preview($actor,$uuid,$context['correction'],$decision);
        $issued=$commands->confirm($actor,$uuid,$context['correction'],$decision,$preview['fingerprint']);
        issueCheck($issued['ok']&&$issued['fingerprint_verified'],"$type $mode $amount actual issuer callback completes");
        $native=json_decode($db->tables['factura_registres'][1]['PAYLOAD_JSON'],true)['aeat']['record'];
        issueCheck($native['TipoFactura']===$type&&$native['TipoRectificativa']===($mode==='SUBSTITUCIO'?'S':'I'),"$type $mode $amount approved type and mode reach native record");
        issueCheck(($native['FechaOperacion']??null)==='01-10-2026',"$type $mode $amount immutable original operation date reaches native record");

        issueCheck(count($db->tables['factura'])===2&&count($db->tables['factura_registres'])===2&&count($db->tables['fiscal_queue'])===1,"$type $mode $amount one invoice, record and AEAT outbox");
        issueCheck(count($db->tables['factura_rectificacio'])===1&&$db->invoice['ESTAT_FACTURA']==='RECTIFIED',"$type $mode $amount linked original is rectified without fiscal edit");
        issueCheck(count($db->tables['document_job'])===1&&$db->tables['document_job'][0]['DOCUMENT_TYPE']==='PDF',"$type $mode $amount only canonical PDF job");
        $terminal=array_values(array_filter($db->events,fn($e)=>$e['ACTION']==='RECTIFICATION_CONFIRM'&&$e['RESULT']==='SUCCEEDED'));
        issueCheck(count($terminal)===1&&(json_decode($terminal[0]['CHANGESET_JSON'],true)['classification']['source_fingerprints'][$uuid]??'')!=='',"$type $mode $amount actual terminal audit captures locked source");
        $retried=$commands->confirm($actor,$uuid,$context['correction'],$decision,$preview['fingerprint']);
        issueCheck($retried['idempotency_reused']&&$retried['uuid_factura']===$issued['uuid_factura']&&count($db->tables['factura'])===2&&count($db->tables['document_job'])===1,"$type $mode $amount actual replay reuses invoice and PDF");
        issueCheck(($classifier->approvedRectificationContext($actor,$uuid,$approval['decision_event_uuid'])['execution']['uuid_factura_rectificativa']??null)===$issued['uuid_factura'],"$type $mode $amount recovery reads actual confirm audit");
        $changedPolicy=new FiscalCorrectionClassifier($db,new TransactionRunner($db),$invoices,new FiscalCorrectionDecisionRepository(),new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),$builder,new RectificationDecisionFingerprint(),'TEST','NEW-POLICY');
        issueCheck(($changedPolicy->approvedRectificationContext($actor,$uuid,$approval['decision_event_uuid'])['execution']['uuid_factura_rectificativa']??null)===$issued['uuid_factura'],"$type $mode $amount policy drift does not hide committed recovery");

        $fiscalBefore=$invoice;$fiscalAfter=$db->invoice;unset($fiscalBefore['ESTAT_FACTURA'],$fiscalAfter['ESTAT_FACTURA']);
        issueCheck($fiscalBefore===$fiscalAfter,"$type $mode $amount original fiscal fields immutable");
        $invalid=$decision;unset($invalid['source_fingerprint']);
        try{$commands->preview($actor,$uuid,$context['correction'],$invalid);issueCheck(false,"$type $mode $amount missing source rejected before preview");}catch(Prisma\Sif\Exception\SifException $e){issueCheck($e->getCode()===409,"$type $mode $amount missing source rejected before preview");}
        // Distinct approved operation: test the real transaction error path.
        $faultInput=$input;$faultInput['reference'].='-FAULT';
        $faultApproval=$classifier->approveRectification($actor,$uuid,$faultInput,['reason_code'=>'PREAPPROVED_CASE','invoice_type'=>$type,'rectification_mode'=>$mode]);
        $faultContext=$classifier->approvedRectificationContext($actor,$uuid,$faultApproval['decision_event_uuid']);
        $faultPreview=$commands->preview($actor,$uuid,$faultContext['correction'],$faultContext['classification']);
        $beforeTables=$db->tables;$db->failAction='RECTIFICATION_CONFIRM';
        try{$commands->confirm($actor,$uuid,$faultContext['correction'],$faultContext['classification'],$faultPreview['fingerprint']);issueCheck(false,"$type $mode $amount terminal audit failure is surfaced");}catch(RuntimeException $e){issueCheck(str_contains($e->getMessage(),'Injected terminal audit failure'),"$type $mode $amount terminal audit failure is surfaced");}
        issueCheck($db->tables===$beforeTables&&!$db->inTransaction(),"$type $mode $amount issuer requests rollback of complete synthetic graph");
        $db->failAction=null;
        $resumed=$commands->confirm($actor,$uuid,$faultContext['correction'],$faultContext['classification'],$faultPreview['fingerprint']);
        issueCheck(!$resumed['idempotency_reused']&&count($db->tables['factura'])===3&&count($db->tables['document_job'])===2,"$type $mode $amount retry after rollback creates one graph");

    }catch(Throwable $e){issueCheck(false,"$type $mode $amount ".get_class($e).': '.$e->getMessage());}
}}
// Mixed immutable original and approved explicit tax lines through the same issuer.
try {
    $mixedSource=$sourcePayload;
    $mixedSource['totals']=array_replace($sourcePayload['totals'],['import_base'=>'140.00','taxable_base'=>'140.00','iva_regim'=>'MIXED','iva_pct'=>'0.00','iva_import'=>'4.20','total'=>'144.20']);
    unset($mixedSource['totals']['exemption_reason']);
    $subject=$sourcePayload['lines'][0];
    $subject=array_replace($subject,['concept'=>'Servei subjecte de prova','unit_price'=>'20.00','base'=>'20.00','import_base'=>'20.00','taxable_base'=>'20.00','iva_regim'=>'GENERAL','iva_pct'=>'21.00','iva_import'=>'4.20','total'=>'24.20','tax_qualification'=>'S1']);
    unset($subject['exemption_reason']);$mixedSource['lines'][]=$subject;
    $mixedSnapshot=(new Prisma\Sif\Aeat\FiscalSnapshotFactory())->freeze($mixedSource,$invoice['NUM_VISIBLE'],$sourceAt);
    $mixedOfficial=(new Prisma\Sif\Aeat\RegistrationSnapshot())->invoice($db,['LAST_FISCAL_ORDER'=>0],$mixedSnapshot,$sourceAt);
    $mixedInvoice=array_replace($invoice,['IMPORT_BASE'=>'140.00','BASE_IMPOSABLE'=>'140.00','IVA_REGIM'=>'MIXED','IVA_IMPORT'=>'4.20','TOTAL'=>'144.20','CAUSA_EXEMPCIO_NO_SUBJECTA'=>null]);
    $mixedRecord=$record;$mixedRecord['PAYLOAD_JSON']=json_encode(['aeat'=>$mixedOfficial]);$db=new IssuerMemoryPdo($mixedInvoice,$mixedRecord);
    $invoices=new ManualPaymentInvoiceRepository();$builder=new ManualRectificationPayloadBuilder();
    $classifier=new FiscalCorrectionClassifier($db,new TransactionRunner($db),$invoices,new FiscalCorrectionDecisionRepository(),new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),$builder,new RectificationDecisionFingerprint(),'TEST','TEST-POLICY');
    $commands=new RectificationCommandService($db,$invoices,$builder,new ManualRectificationService($invoices,new RectificationRepository(),$builder,IssueInvoiceTest::serviceFor($db)),new FiscalCorrectionDecisionGuard(),new PayloadIdempotencyValidator(),new SifAuditEventRepository(new UuidGenerator()),new OperationalEventRepository(new UuidGenerator()),'TEST',requireSourceFingerprint:true);
    $input=(new ReflectionMethod($fixture,'mixedInput'))->invoke($fixture);unset($input['type']);
    $approval=$classifier->approveRectification($actor,$uuid,$input,['reason_code'=>'PREAPPROVED_MIXED','invoice_type'=>'R4','rectification_mode'=>'DIFERENCIES']);
    $context=$classifier->approvedRectificationContext($actor,$uuid,$approval['decision_event_uuid']);
    issueCheck(count($context['correction']['fiscal_lines'])===2,'mixed context preserves both approved tax lines');
    $preview=$commands->preview($actor,$uuid,$context['correction'],$context['classification']);
    $issued=$commands->confirm($actor,$uuid,$context['correction'],$context['classification'],$preview['fingerprint']);
    $native=json_decode($db->tables['factura_registres'][1]['PAYLOAD_JSON'],true)['aeat']['record'];
    issueCheck($issued['ok']&&count($native['Desglose']['DetalleDesglose'])===2&&$native['ImporteTotal']==='-62.10','mixed approved correction reaches actual immutable AEAT record');
    issueCheck(count($db->tables['factura_linia'])===2&&count($db->tables['document_job'])===1,'mixed issue keeps two lines and a single PDF job');
} catch(Throwable $e) { issueCheck(false,'mixed confirm '.get_class($e).': '.$e->getMessage()); }
echo "UC005 actual confirm path: $pass passed, $fail failed (in-memory SQL outcomes, no MySQL/HTTP; no durability or concurrency proof)\n";exit($fail?1:0);
