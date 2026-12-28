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
echo "PASS $n assertions\n";
