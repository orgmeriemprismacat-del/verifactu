<?php
declare(strict_types=1);
// Pure projection/authorization contract tests; no DB, HTTP, payments or operational cases.
require_once __DIR__.'/../app/PendingRefundCaseInvoice.php';
require_once __DIR__.'/../app/IntranetEnrollmentEconomicHistory.php';
require_once __DIR__.'/../app/Uc007InvoiceEntryPageTag.php';
$n=0;
function check(bool $ok):void {global $n; if (!$ok) throw new RuntimeException('Assertion '.($n+1)); ++$n;}
function denied(callable $fn,int $code):void {try {$fn();} catch (RuntimeException $e) {check($e->getCode()===$code);return;} throw new RuntimeException('Expected denial');}
$case='11111111-1111-1111-1111-111111111111';$uuid='22222222-2222-2222-2222-222222222222';
$cmd=['action'=>'case_invoice_read','case_id'=>$case,'version'=>1,'invoice_index'=>0];
$c=['case_id'=>$case,'version'=>1,'enrollment_ids'=>[42],'dni'=>'TEST','invoices'=>[['number'=>'A/1','type'=>'F1']],'manage'=>false];
check(PendingRefundCaseInvoice::scope([$c],$cmd)===['id'=>42,'dni'=>'TEST','number'=>'A/1','type'=>'F1']);
denied(fn()=>PendingRefundCaseInvoice::scope([],$cmd),403);
denied(fn()=>PendingRefundCaseInvoice::scope([$c,$c],$cmd),403);
denied(fn()=>PendingRefundCaseInvoice::scope([$c],array_replace($cmd,['version'=>2])),409);
denied(fn()=>PendingRefundCaseInvoice::scope([$c],$cmd+['id'=>42]),409);
denied(fn()=>PendingRefundCaseInvoice::scope([array_replace($c,['enrollment_ids'=>[42,43]])],$cmd),409);
foreach(['uc004_entity_account','usoc_entity_account'] as $key){
    $native=array_replace($c,['enrollment_ids'=>[],$key=>true]);
    check(PendingRefundCaseInvoice::scope([$native],$cmd)===['specialist'=>true,'number'=>'A/1','type'=>'F1']);
    denied(fn()=>PendingRefundCaseInvoice::scope([$native],array_replace($cmd,['version'=>2])),409);
    denied(fn()=>PendingRefundCaseInvoice::scope([$native],array_replace($cmd,['invoice_index'=>1])),409);
}
denied(fn()=>PendingRefundCaseInvoice::scope([array_replace($c,['enrollment_ids'=>[]])],$cmd),409);
$line=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>42,'CONCEPTE'=>'Curs','TOTAL'=>'10.00'];
$other=array_replace($line,['SOURCE_ID'=>43,'CONCEPTE'=>'not selected']);
$view=['ok'=>true,'invoice'=>['uuid_factura'=>$uuid,'num_visible'=>'A/1','tipus_factura'=>'F1','totals'=>['total'=>'10.00']],
    'lines'=>[$line,$other],'relations'=>[$line],'resolved_relations'=>[],
    'documents'=>[['UUID_FACTURA'=>$uuid,'ID'=>7,'TIPUS'=>'PDF','ESTAT'=>'ARCHIVED','PRIVATE_PATH'=>'exclude'],
        ['UUID_FACTURA'=>$case,'ID'=>8,'TIPUS'=>'PDF','ESTAT'=>'READY'],['ID'=>9,'TIPUS'=>'PDF','ESTAT'=>'READY']]];
$r=['ok'=>true,'read_only'=>true,'projection'=>'FULL','coverage'=>'SELECTED_DOCUMENTS','person'=>['anchor_enrollment_id'=>42,'enrollment_ids'=>[42]],
    'enrollments'=>[['ID'=>42,'DNI'=>'TEST']],'invoices'=>[$view]];
$result=IntranetEnrollmentEconomicHistory::selectCaseInvoice($r,42,'TEST','A/1','F1');
check($result['contextual']===true&&$result['invoice']['uuid_factura']===$uuid);
check(count($result['lines'])===1&&$result['lines'][0]['CONCEPTE']==='Curs');
check($result['documents']===[['UUID_FACTURA'=>$uuid,'TIPUS'=>'PDF','ESTAT'=>'ARCHIVED','ID'=>7]]);
denied(fn()=>IntranetEnrollmentEconomicHistory::selectCaseInvoice($r,42,'OTHER','A/1','F1'),409);
denied(fn()=>IntranetEnrollmentEconomicHistory::selectCaseInvoice($r,42,'TEST','A/2','F1'),409);
denied(fn()=>IntranetEnrollmentEconomicHistory::selectCaseInvoice($r,42,'TEST','A/1','R1'),409);
denied(fn()=>IntranetEnrollmentEconomicHistory::selectCaseInvoice(array_replace($r,['coverage'=>'ALL']),42,'TEST','A/1','F1'),403);
$unlinked=array_replace($view,['lines'=>[$other],'relations'=>[$other]]);
denied(fn()=>IntranetEnrollmentEconomicHistory::selectCaseInvoice(array_replace($r,['invoices'=>[$unlinked]]),42,'TEST','A/1','F1'),409);
$another=$view;$another['invoice']['uuid_factura']=$case;
denied(fn()=>IntranetEnrollmentEconomicHistory::selectCaseInvoice(array_replace($r,['invoices'=>[$view,$another]]),42,'TEST','A/1','F1'),409);
check(Uc007InvoiceEntryPageTag::queryReady() === (Uc007InvoiceEntryPageTag::queryReadiness()==='READY'));

$payload=['document_id'=>7,'case_context'=>['case_id'=>$case,'version'=>1,'invoice_index'=>0,'invoice_uuid'=>$uuid]];
check(PendingRefundCaseInvoice::pdfCommand($payload)===$cmd);
denied(fn()=>PendingRefundCaseInvoice::pdfCommand($payload+['enrollment_context'=>[]]),422);
denied(fn()=>PendingRefundCaseInvoice::pdfCommand(['document_id'=>7]),422);
denied(fn()=>PendingRefundCaseInvoice::pdfCommand(['case_context'=>$payload['case_context']]),422);
foreach (['id'=>42,'dni'=>'TEST','actor'=>'test'] as $key=>$value) {
    $bad=$payload;$bad['case_context'][$key]=$value;
    denied(fn()=>PendingRefundCaseInvoice::pdfCommand($bad),422);
}
foreach (['case_id'=>'NOT-UUID','version'=>2.0,'invoice_index'=>-1] as $key=>$value) {
    $bad=$payload;$bad['case_context'][$key]=$value;
    denied(fn()=>PendingRefundCaseInvoice::pdfCommand($bad),409);
}
$bad=$payload;$bad['case_context']['invoice_uuid']='not-a-uuid';
denied(fn()=>PendingRefundCaseInvoice::pdfCommand($bad),422);
PendingRefundCaseInvoice::assertPdfSelected($result,$uuid,7);check(true);
$ready=$result;$ready['documents'][0]['ESTAT']='READY';
PendingRefundCaseInvoice::assertPdfSelected($ready,$uuid,7);check(true);
denied(fn()=>PendingRefundCaseInvoice::assertPdfSelected($result,$case,7),409);
denied(fn()=>PendingRefundCaseInvoice::assertPdfSelected($result,$uuid,8),403);
denied(fn()=>PendingRefundCaseInvoice::assertPdfSelected(array_replace($result,['contextual'=>false]),$uuid,7),409);
foreach (['TIPUS'=>'XML','ESTAT'=>'PENDING','UUID_FACTURA'=>$case,'ID'=>'7'] as $key=>$value) {
    $bad=$result;$bad['documents'][0][$key]=$value;
    denied(fn()=>PendingRefundCaseInvoice::assertPdfSelected($bad,$uuid,7),403);
}
$bad=$result;$bad['documents'][]=array_replace($bad['documents'][0],['ID'=>8]);
denied(fn()=>PendingRefundCaseInvoice::assertPdfSelected($bad,$uuid,7),403);
denied(fn()=>PendingRefundCaseInvoice::assertPdfSelected(array_replace($result,['documents'=>[]]),$uuid,7),403);
$proxy=file_get_contents(__DIR__.'/../app/ajax/alumnes/sifDocument.php');
check(substr_count($proxy,'PendingRefundCaseInvoice::authorizePdf($payload, $documentId)')===2);
check(substr_count($proxy,'IntranetEnrollmentInvoicePdfContext::authorize($payload, $documentId)')===2);
check(strpos($proxy,'Uc001ReadChannelGate::assertReady')<strpos($proxy,'PendingRefundCaseInvoice::authorizePdf'));
check(strpos($proxy,'$after = $caseContextual')<strpos($proxy,'echo $bytes;'));
$auth=file_get_contents(__DIR__.'/../app/PendingRefundCaseInvoice.php');
check(str_contains($auth,"IntranetStudentConsultationAccess::open(false)"));
check(str_contains($auth,"LegacyInvoiceReadAuthorization::assertCanView(\$user,PendingRefundRoute::FACTURACIO)"));
check(str_contains($auth,"IntranetMutationCsrf::assertValid('pending_refund_invoice_read',\$_SERVER)"));
check(str_contains($auth,"['FAC044_READ'],['action'=>'list','view'=>'detail']"));
check(str_contains($auth,"IntranetEnrollmentEconomicHistory::readCaseInvoice(\$user"));
echo "PASS $n assertions\n";
