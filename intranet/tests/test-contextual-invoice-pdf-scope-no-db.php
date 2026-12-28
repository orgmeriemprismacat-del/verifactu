<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetEnrollmentInvoicePdfContext.php';
function rejects(callable $fn,int $code): void {
    try { $fn(); } catch (RuntimeException $e) { if ($e->getCode()===$code) return; throw $e; }
    throw new RuntimeException('Request incorrectly accepted');
}
$context=['id'=>'42','dni'=>'TEST','channel'=>'UC007','offset'=>20];
$payload=['document_id'=>17,'enrollment_context'=>$context];
$c=IntranetEnrollmentInvoicePdfContext::parse($payload);
$page=['ok'=>true,'id'=>42,'coverage'=>'SELECTED_DOCUMENTS','offset'=>20,'documents'=>[['pdf_ids'=>[17]],['pdf_ids'=>[19]]]];
IntranetEnrollmentInvoicePdfContext::assertSelected($page,$c,17);
rejects(fn()=>IntranetEnrollmentInvoicePdfContext::assertSelected($page,$c,99),403);
rejects(fn()=>IntranetEnrollmentInvoicePdfContext::assertSelected(['id'=>43]+$page,$c,17),502);
rejects(fn()=>IntranetEnrollmentInvoicePdfContext::assertSelected(['offset'=>0]+$page,$c,17),502);
rejects(fn()=>IntranetEnrollmentInvoicePdfContext::assertSelected(['documents'=>[['pdf_ids'=>[17]],['pdf_ids'=>[17]]]]+$page,$c,17),403);
rejects(fn()=>IntranetEnrollmentInvoicePdfContext::parse(['document_id'=>17,'enrollment_context'=>null]),422);
rejects(fn()=>IntranetEnrollmentInvoicePdfContext::parse(['document_id'=>17,'enrollment_context'=>['channel'=>'UC042']+$context]),422);
rejects(fn()=>IntranetEnrollmentInvoicePdfContext::parse(['document_id'=>17,'enrollment_context'=>['id'=>'42x']+$context]),422);
rejects(fn()=>IntranetEnrollmentInvoicePdfContext::parse($payload+['actor'=>'forged']),422);
echo "Contextual PDF exact scope PASS\n";
