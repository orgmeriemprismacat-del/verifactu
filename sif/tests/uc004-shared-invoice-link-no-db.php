<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePaymentLinkScope as Scope;
use Prisma\Sif\Service\InvoicePaymentLinkService as Link;
use Prisma\Sif\Service\RedsysInvoiceCollectionHandler as Handler;
use Prisma\Sif\Service\SharedInvoicePaymentLinkScope as Shared;
use Prisma\Sif\Service\SharedDeclaredPayerIdentityPolicy as Payer;
use Prisma\Sif\Service\SharedReceiptDistributionCoordinator;

function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(SifException $e){return;}throw new RuntimeException('Expected rejection');}
$invoice='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$operation='bbbbbbbb-cccc-dddd-eeee-ffffffffffff';
$members=[
 ['id_insc'=>11,'idpag'=>701,'line_id'=>15,'pending_cents'=>3000,'bank_review_required'=>false],
 ['id_insc'=>12,'idpag'=>701,'line_id'=>16,'pending_cents'=>10000,'bank_review_required'=>false],
];
foreach(['PACK','GRUP'] as $kind){
 $scope=Scope::summarize($invoice,$members)+['kind'=>$kind,'uuid_operation'=>$operation,'shared_idpag'=>701,'recipient_key'=>'NIF:12345678Z','issue_order'=>5];
 check($scope['replacement_preflight_ready']);
 $frozen=Link::canonical($scope);
 check($frozen['kind']===$kind&&$frozen['shared_idpag']===701&&$frozen['uuid_operation']===$operation);
 check(count(Handler::plan($frozen))===2);
 $payer=Payer::classify('12345678Z');
 $settlement=Shared::settlement($frozen,$payer,'123456789012');
 check($settlement['route']['new_invoice_amount']===null);
 $dist=(new SharedReceiptDistributionCoordinator())->verifyDistribution($settlement['route'],$settlement['coverage'],$settlement['attributions'],$settlement['payer']);
 check($dist['payment_amount']==='130.00'&&count($dist['attributions'])===2);
 foreach($dist['attributions'] as $lot)check($lot['fund_owner_ref']===$payer['ref']&&$lot['ownership_basis']==='DIRECT');
 reject(fn()=>Shared::settlement($frozen,null,'123456789012'));
 $bad=$frozen;$bad['members'][1]['idpag']=702;reject(fn()=>Handler::plan($bad));
 $bad=$frozen;$bad['members'][1]['line_id']=15;reject(fn()=>Handler::plan($bad));
 $bad=$frozen;$bad['members'][1]['pending_cents']=0;$bad['pending_cents']=3000;reject(fn()=>Handler::plan($bad));
}
$receipt='00000000-1111-2222-3333-444444444444';
foreach(['PACK','GRUP'] as $kind){
 $partial=$members;
 $partial[0]['pending_cents']=0;$partial[0]['shared_paid_before_cents']=3000;
 $partial[1]['pending_cents']=6000;$partial[1]['shared_paid_before_cents']=4000;
 $scope=Scope::summarize($invoice,$partial)+['kind'=>$kind,'uuid_operation'=>$operation,'shared_idpag'=>701,'recipient_key'=>'NIF:12345678Z','issue_order'=>5,'shared_prior_receipts'=>[$receipt]];
 $frozen=Link::canonical($scope);
 check($frozen['shared_prior_receipts']===[$receipt]&&$frozen['members'][0]['shared_paid_before_cents']===3000);
 check(count(Handler::plan($frozen))===1);
 $native=Shared::settlement($frozen,Payer::classify('12345678Z'),'123456789012');
 $dist=(new SharedReceiptDistributionCoordinator())->verifyDistribution($native['route'],$native['coverage'],$native['attributions'],$native['payer']);
 check($dist['payment_amount']==='60.00'&&count($dist['attributions'])===1&&$dist['attributions'][0]['id_insc']===12);
 $bad=$frozen;unset($bad['shared_prior_receipts']);reject(fn()=>Handler::plan($bad));
 $bad=$frozen;$bad['shared_prior_receipts']=[$receipt,$receipt];reject(fn()=>Handler::plan($bad));
 $bad=$frozen;$bad['members'][0]['shared_paid_before_cents']=-1;reject(fn()=>Handler::plan($bad));
}
$other='cccccccc-dddd-eeee-ffff-000000000000';
foreach(['PACK','GRUP'] as $kind){
 $multi=[
  ['id_insc'=>11,'idpag'=>701,'line_id'=>15,'pending_cents'=>2000,'shared_paid_before_cents'=>3000,'bank_review_required'=>false],
  ['id_insc'=>12,'idpag'=>701,'line_id'=>16,'pending_cents'=>8000,'shared_paid_before_cents'=>2000,'bank_review_required'=>false],
 ];
 $issued=[
  ['uuid_factura'=>$invoice,'issue_order'=>5,'covered_amount'=>'60.00','allocated_before'=>'50.00','recipient_key'=>'NIF:12345678Z'],
  ['uuid_factura'=>$other,'issue_order'=>9,'covered_amount'=>'90.00','allocated_before'=>'0.00','recipient_key'=>'NIF:12345678Z'],
 ];
 $lines=[];
 foreach([[$invoice,15,11,'40.00','30.00'],[$invoice,16,12,'20.00','20.00'],[$other,17,11,'10.00','0.00'],[$other,18,12,'80.00','0.00']] as [$doc,$line,$id,$net,$paid]){
  $lines[]=['uuid_factura'=>$doc,'invoice_line_id'=>$line,'id_insc'=>$id,'total'=>$net,'line_total'=>$net,'paid_before'=>$paid];
 }
 $scope=Scope::summarize($invoice,$multi)+['kind'=>$kind,'uuid_operation'=>$operation,'shared_idpag'=>701,'recipient_key'=>'NIF:12345678Z','issue_order'=>5,'shared_prior_receipts'=>[$receipt],'shared_invoices'=>$issued,'shared_lines'=>$lines];
 $frozen=Link::canonical($scope);
 $plan=Handler::plan($frozen);check(count($plan)===3);
 $native=Shared::settlement($frozen,Payer::classify('12345678Z'),'123456789012');
 check($native['route']['new_invoice_amount']===null);
 check($native['route']['invoice_allocations']===[['uuid_factura'=>$invoice,'amount'=>'10.00'],['uuid_factura'=>$other,'amount'=>'90.00']]);
 $dist=(new SharedReceiptDistributionCoordinator())->verifyDistribution($native['route'],$native['coverage'],$native['attributions'],$native['payer']);
 check($dist['payment_amount']==='100.00'&&count($dist['attributions'])===3);
 $alloc=[['UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>'10.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'],['UUID_FACTURA'=>$other,'IMPORT_ASSIGNAT'=>'90.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']];
 check(\Prisma\Sif\Service\InvoicePaymentReservationGuard::matchesMultiAllocation($plan,$alloc));
 check(!\Prisma\Sif\Service\InvoicePaymentReservationGuard::matchesMultiAllocation($plan,[$alloc[1]]));
 $badAlloc=$alloc;$badAlloc[0]['IMPORT_ASSIGNAT']='9.00';check(!\Prisma\Sif\Service\InvoicePaymentReservationGuard::matchesMultiAllocation($plan,$badAlloc));
 Shared::assertReceiptAllocations($alloc,[$invoice,$other],'100.00');
 $family=['kind'=>$kind,'idpag'=>701,'member_ids'=>[11,12]];
 $prior=['UUID_PAYMENT'=>'55555555-6666-7777-8888-999999999999','IMPORT'=>'100.00'];
 $lots=[];
 foreach($native['attributions'] as $x)$lots[]=['UUID_PAYMENT'=>$prior['UUID_PAYMENT'],'UUID_FACTURA'=>$x['uuid_factura'],'ID_FACTURA_LINIA'=>$x['invoice_line_id'],'ID_INSC_DESTI'=>$x['id_insc'],'UUID_OPERATION'=>$operation,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>$x['amount']];
 $proof=\Prisma\Sif\Service\HistoricalSharedInvoiceLinkEvidence::scope($family,['invoice_collection'=>$frozen],[$invoice=>[],$other=>[]]);
 \Prisma\Sif\Service\HistoricalSharedInvoiceLinkEvidence::assertLots($proof,$prior,$lots,$alloc);
 reject(fn()=>\Prisma\Sif\Service\HistoricalSharedInvoiceLinkEvidence::scope($family,['invoice_collection'=>$frozen],[$invoice=>[]]));
 reject(fn()=>\Prisma\Sif\Service\HistoricalSharedInvoiceLinkEvidence::assertLots($proof,$prior,array_slice($lots,1),$alloc));
 $badLots=$lots;$badLots[0]['UUID_OPERATION']=$other;reject(fn()=>\Prisma\Sif\Service\HistoricalSharedInvoiceLinkEvidence::assertLots($proof,$prior,$badLots,$alloc));
 reject(fn()=>\Prisma\Sif\Service\HistoricalSharedInvoiceLinkEvidence::assertLots($proof,$prior,$lots,$badAlloc));
 reject(fn()=>Shared::assertReceiptAllocations($alloc,[$invoice],'100.00'));
 reject(fn()=>Shared::assertReceiptAllocations($badAlloc,[$invoice,$other],'100.00'));
 $bad=$frozen;$bad['shared_lines'][2]['invoice_line_id']=15;reject(fn()=>Handler::plan($bad));
 $bad=$frozen;$bad['shared_lines'][2]['id_insc']=12;reject(fn()=>Handler::plan($bad));
 $bad=$frozen;$bad['shared_invoices'][1]['recipient_key']='NIF:99999999R';reject(fn()=>Handler::plan($bad));
 $bad=$frozen;array_pop($bad['shared_lines']);reject(fn()=>Handler::plan($bad));
 $bad=$frozen;$bad['shared_lines'][2]['paid_before']='11.00';reject(fn()=>Handler::plan($bad));
}
echo "Shared invoice collection native owner and payer conservation: PASS\n";
