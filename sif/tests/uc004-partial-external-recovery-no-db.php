<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PartialInvoiceLinkRemainder as Remainder;
use Prisma\Sif\Service\InvoicePaymentLinkScope as Scope;
use Prisma\Sif\Service\InvoicePaymentLinkService as Link;
use Prisma\Sif\Service\InvoicePaymentLinkRecovery as Recovery;
use Prisma\Sif\Service\PrivatePaymentRecoveryService as PrivateRecovery;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy as Routing;
function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(SifException $e){return;}throw new RuntimeException('Expected rejection');}
$uuid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$web=['ID'=>11,'IDPAG'=>701,'TIPUS_INSC'=>null,'DATA_BAIXA'=>null,'TIPUS_DESC'=>0,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>null,'A_PAGAR'=>'100.00','PAGAMENT'=>'0.00'];
$row=Scope::memberScope(11,['ID'=>15,'IDPAG'=>701,'TOTAL'=>'40.00'],0,$web)+['bank_review_required'=>false];
$scope=Scope::summarize($uuid,[$row]);$frozen=Link::canonical($scope);
check($scope['partial_coverage']&&$scope['replacement_preflight_ready']);
check(Remainder::amounts($frozen,11,701)===['covered'=>4000,'contract'=>10000,'remainder'=>6000]);
check(Remainder::amounts($frozen,12,701)===null);
check(Remainder::amounts($frozen,11,702)===null);
check(!Scope::summarize($uuid,[$row,array_replace($row,['id_insc'=>12,'idpag'=>702])])['replacement_preflight_ready']);
check(!Scope::summarize($uuid,[array_replace($row,['bank_review_required'=>true])])['replacement_preflight_ready']);
check(!Scope::summarize($uuid,[array_replace($row,['residual_supported'=>false])])['replacement_preflight_ready']);
$plan=(new Routing())->plan('100.00','40.00','60.00',[['uuid_factura'=>$uuid,'issue_order'=>1,'covered_amount'=>'40.00','allocated_before'=>'40.00']],701,'ORDER');
check($plan['new_invoice_amount']==='60.00'&&$plan['invoice_allocations']===[]);
reject(fn()=>(new Routing())->plan('100.00','40.00','60.01',[['uuid_factura'=>$uuid,'issue_order'=>1,'covered_amount'=>'40.00','allocated_before'=>'40.00']],701,'ORDER'));
$intent=['SOURCE_TYPE'=>'INVOICE_COLLECTION','IDPAG'=>null,'CURRENCY'=>'EUR','DS_ORDER'=>'123456789012','EXPIRES_AT'=>'2026-12-26 10:00:00'];
$proof=['ds_order'=>$intent['DS_ORDER'],'bank_verified_unpaid'=>true,'bank_final_closed'=>true,'bank_reference'=>'BANK-REF-01','evidence_sha256'=>str_repeat('a',64),'verified_at'=>'2026-12-26 10:30:00'];
$now=strtotime('2026-12-26 11:00:00 UTC');
Recovery::assertExternalProof($proof,$intent,$now);
foreach([['bank_final_closed'=>false],['bank_verified_unpaid'=>false],['ds_order'=>'123456789013'],['bank_reference'=>''],['verified_at'=>'2026-12-26 09:59:59'],['verified_at'=>'2026-12-26 11:00:01'],['evidence_sha256'=>'abc']] as $bad)reject(fn()=>Recovery::assertExternalProof(array_replace($proof,$bad),$intent,$now));
$candidate=['SOURCE_TYPE'=>'INVOICE_COLLECTION','INTENT_STATUS'=>'PENDING','NOTIFICATION_ID'=>null,'BANK_STATUS'=>null,'EXPIRED_UTC'=>1,'IDPAG'=>null,'SIGNED_ROWS'=>0,'PAYMENT_ROWS'=>0,'QUEUE_ROWS'=>0,'CLAIM_ROWS'=>0,'COURSE_FISCAL_ROWS'=>0,'RETIREMENT_ROWS'=>0];
check(PrivateRecovery::externalCandidate($candidate));
foreach(['EXPIRED_UTC'=>0,'SIGNED_ROWS'=>1,'PAYMENT_ROWS'=>1,'QUEUE_ROWS'=>1,'CLAIM_ROWS'=>1,'NOTIFICATION_ID'=>1] as $k=>$v)check(!PrivateRecovery::externalCandidate(array_replace($candidate,[$k=>$v])));
echo "UC004 sequential remainder and external bank evidence: PASS\n";
