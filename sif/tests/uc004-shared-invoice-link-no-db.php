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
echo "Shared invoice collection native owner and payer conservation: PASS\n";
