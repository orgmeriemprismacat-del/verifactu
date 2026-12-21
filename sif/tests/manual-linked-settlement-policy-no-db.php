<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php';
require __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';

use Prisma\Sif\Service\ManualLinkedSettlementPolicy as P;
function check(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function rejected(array $r):void {try{P::request($r);}catch(DomainException){return;}throw new RuntimeException('Request accepted');}
$scope=['kind'=>'CURS','idpag'=>12,'net'=>'95.00','paid'=>'0.00'];
$empty=['state'=>'RECONCILED_OBSERVATION','invoices'=>[]];
$unknown=['state'=>'REVIEW'];
$invoice=['uuid_factura'=>'37102ea8-5cc1-4c67-bd75-82fe4e4cb850','issue_order'=>1,'covered_amount'=>'95.00','allocated_before'=>'0.00'];
$transfer=['mode'=>'TRANSFER','reference'=>'bank-example','bank'=>'BBVA','date'=>'2026-01-02','amount'=>'35.00'];
$none=['mode'=>'NONE'];
function decide(array $r,array $s,array $c,?array $p=null):array {
    $out=P::decide($r,$s,$c,$p);
    check($out['simulation']===true&&$out['can_issue_invoice']===false&&$out['can_register_payment']===false,'write authority leaked');
    return $out;
}
$a=decide($none,$scope,$empty);check($a['action']==='PREINVOICE_CANDIDATE'&&$a['new_invoice_amount']==='95.00'&&$a['collection_amount']===null,'before payment');
$a=decide($none,$scope,['state'=>'RECONCILED_OBSERVATION','invoices'=>[$invoice]]);check($a['action']==='EXISTING_FISCAL_COVERAGE'&&$a['new_invoice_amount']===null,'duplicate preinvoice');
$a=decide($transfer,$scope,$empty);check($a['action']==='ISSUE_INVOICE_FOR_UNBILLED_RECEIPT'&&$a['new_invoice_amount']==='35.00'&&$a['owner']==='UC023','first fraction');
$a=decide($transfer,$scope,['state'=>'RECONCILED_OBSERVATION','invoices'=>[$invoice]]);check($a['action']==='REGISTER_COLLECTION_ON_ISSUED_INVOICES'&&$a['new_invoice_amount']===null&&$a['invoice_allocations'][0]['amount']==='35.00','existing invoice');
$partial=array_replace($invoice,['covered_amount'=>'40.00','allocated_before'=>'30.00']);
$a=decide($transfer,array_replace($scope,['paid'=>'30.00']),['state'=>'RECONCILED_OBSERVATION','invoices'=>[$partial]]);
check($a['action']==='ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER'&&$a['new_invoice_amount']==='25.00'&&$a['invoice_allocations'][0]['amount']==='10.00','partial split');
$paid=array_replace($invoice,['covered_amount'=>'30.00','allocated_before'=>'30.00']);
$a=decide($transfer,array_replace($scope,['paid'=>'30.00']),['state'=>'RECONCILED_OBSERVATION','invoices'=>[$paid]]);
check($a['action']==='ISSUE_INVOICE_FOR_UNBILLED_RECEIPT'&&$a['new_invoice_amount']==='35.00','next fraction');
$a=decide(array_replace($transfer,['amount'=>'96.00']),$scope,$empty);check($a['action']==='EXCEEDS_PENDING','overpayment');
$a=decide($transfer,$scope,$unknown);check($a['action']==='REVIEW','unknown fiscal evidence');
$a=decide(['mode'=>'TPV','reference'=>'123456789012'],$scope,$empty);check($a['action']==='TPV_RECONCILIATION_REQUIRED'&&$a['new_invoice_amount']===null,'TPV bypass');
$a=decide(['mode'=>'EXISTING','reference'=>'x'],$scope,$empty);check($a['action']==='RECEIPT_NOT_VERIFIED','unknown receipt');
foreach(['0.00'=>'EXISTING_UNALLOCATED_REVIEW','20.00'=>'EXISTING_PARTIAL_REVIEW','35.00'=>'ALREADY_INVOICED'] as $assigned=>$action){
    $receipt=['total'=>'35.00','assigned'=>$assigned,'available'=>'0.00','method'=>'TRANSFERENCIA','date'=>'2026-01-02'];
    $a=decide($transfer,$scope,$empty,$receipt);
    check($a['action']===$action&&$a['new_invoice_amount']===null&&$a['collection_amount']===null&&$a['receipt']['available']==='0.00','existing receipt reuse');
}
foreach(['PACK','GRUP'] as $kind){
    $a=decide($transfer,array_replace($scope,['kind'=>$kind]),$empty);check($a['owner']==='SHARED_RECEIPT','shared owner');
}
$aInvoice=array_replace($invoice,['covered_amount'=>'45.00']);
$bInvoice=array_replace($invoice,['uuid_factura'=>'37102ea8-5cc1-4c67-bd75-82fe4e4cb851','covered_amount'=>'50.00','issue_order'=>2]);
$shared=['state'=>'RECONCILED_OBSERVATION','invoices'=>[$aInvoice,$bInvoice],
    'shared_lines'=>[['uuid_factura'=>$bInvoice['uuid_factura'],'outstanding'=>'25.00'],
        ['uuid_factura'=>$aInvoice['uuid_factura'],'outstanding'=>'45.00'],
        ['uuid_factura'=>$bInvoice['uuid_factura'],'outstanding'=>'25.00']]];
$a=decide($transfer,array_replace($scope,['kind'=>'PACK']),$shared);
check($a['invoice_allocations'][0]['uuid_factura']===$bInvoice['uuid_factura']
    &&$a['invoice_allocations'][0]['amount']==='25.00'&&$a['invoice_allocations'][1]['amount']==='10.00','canonical shared enrollment order');
rejected(['mode'=>'NONE','amount'=>'1.00']);
rejected(array_replace($transfer,['amount'=>'1.001']));
rejected(array_replace($transfer,['amount'=>1]));
rejected(array_replace($transfer,['date'=>'2026-02-31']));
rejected(array_replace($transfer,['bank'=>'OTHER']));
rejected(['mode'=>'TPV','reference'=>'xx']);
rejected(['mode'=>'EXISTING','reference'=>"x\n"]);
echo "PASS manual linked settlement policy\n";
