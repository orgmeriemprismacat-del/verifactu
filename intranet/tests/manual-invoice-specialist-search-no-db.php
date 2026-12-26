<?php
declare(strict_types=1);
require_once __DIR__.'/../app/ManualInvoiceRectificationSearch.php';
require_once __DIR__.'/../app/ManualInvoiceSpecialistSearch.php';
require_once __DIR__.'/../app/ManualInvoiceEnrollmentSelection.php';
function check(bool $ok):void{if(!$ok)throw new RuntimeException('check failed');}
function reject(callable $f):void{try{$f();}catch(RuntimeException){return;}throw new RuntimeException('expected rejection');}
$uuid='a1234567-1234-4234-8234-123456789012';
$row=['uuid_factura'=>$uuid,'num_visible'=>'F-1','tipus_factura'=>'F1','estat_factura'=>'ISSUED','is_before_payment'=>true];
$search=static fn(array $c)=>['_http_status'=>200,'ok'=>true,'results'=>[$row],'count'=>1,'has_more'=>false];
$view=static fn(string $u)=>['_http_status'=>200,'ok'=>true,'invoice'=>$row,'relations'=>[
    ['UUID_FACTURA'=>$u,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'21'],
    ['UUID_FACTURA'=>$u,'SOURCE_TYPE'=>'REGAL','SOURCE_ID'=>'35']]];
$invoice=ManualInvoiceSpecialistSearch::exactInvoice('F-1',$search,$view);
check($invoice['ids']===[21]&&$invoice['gifts']===[35]&&$invoice['uuid']===$uuid);
$queries=[];
$web=static function($sql,$types,$params)use(&$queries){$queries[]=[$sql,$types,$params];return [['ID'=>'35']];};
check(ManualInvoiceSpecialistSearch::candidates('REGALA','TEST-GIFT',$web,$invoice)===[['kind'=>'REGAL','id'=>35]]);
check($queries[0][2]===['TEST-GIFT']&&str_contains($queries[0][0],'BINARY CODI=BINARY ?'));
check(ManualInvoiceSpecialistSearch::candidates('INVOICE','F-1',$web,$invoice)===[['kind'=>'REGAL','id'=>35],['kind'=>'USOC','id'=>21]]);
$plan=['action'=>'REGISTER_COLLECTION_ON_ISSUED_INVOICES','mode'=>'TRANSFER','invoice_allocations'=>[['uuid_factura'=>$uuid,'amount'=>'5.00']]];
ManualInvoiceSpecialistSearch::assertExistingInvoicePlan($uuid,$plan);
reject(fn()=>ManualInvoiceSpecialistSearch::assertExistingInvoicePlan($uuid,array_replace($plan,['action'=>'ISSUE_NEW_INVOICE'])));
reject(fn()=>ManualInvoiceSpecialistSearch::assertExistingInvoicePlan($uuid,array_replace($plan,['invoice_allocations'=>[['uuid_factura'=>'other']]])));
$session=[];$id=ManualInvoiceEnrollmentSelection::remember($session,'a',[['key'=>'I:21','root_id'=>21,'fingerprint'=>str_repeat('a',64),'invoice_lookup_uuid'=>$uuid]]);
check(ManualInvoiceEnrollmentSelection::resolve($session,'a',$id,'I:21')['invoice_lookup_uuid']===$uuid);
echo "Manual specialist lookup and existing-invoice fence: PASS\n";
