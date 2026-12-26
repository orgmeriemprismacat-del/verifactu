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
$second=Scope::memberScope(12,['ID'=>15,'IDPAG'=>702,'TOTAL'=>'70.00'],2000,array_replace($web,['ID'=>12,'IDPAG'=>702,'A_PAGAR'=>'90.00','PAGAMENT'=>'20.00']))+['bank_review_required'=>false];
$group=Scope::summarize($uuid,[$row,$second]);
check($group['replacement_preflight_ready']&&$group['pending_cents']===9000&&$group['uncovered_cents']===8000);
$groupFrozen=Link::canonical($group);
check(Remainder::amounts($groupFrozen,12,702)===['covered'=>7000,'contract'=>9000,'remainder'=>2000]);
$parts=\Prisma\Sif\Service\RedsysInvoiceCollectionHandler::plan($groupFrozen);
$members=[11=>['ID'=>15],12=>['ID'=>15]];
$lots=[['ID_INSC_DESTI'=>11,'ID_FACTURA_LINIA'=>15,'IMPORT'=>'40.00'],['ID_INSC_DESTI'=>12,'ID_FACTURA_LINIA'=>15,'IMPORT'=>'50.00']];
Remainder::assertReceiptLots($parts,$members,$lots);
reject(fn()=>Remainder::assertReceiptLots($parts,$members,[$lots[0],array_replace($lots[1],['IMPORT'=>'49.99'])]));
reject(fn()=>Remainder::assertReceiptLots($parts,$members,[$lots[0],$lots[0]]));
reject(fn()=>Remainder::assertReceiptLots($parts,$members,[$lots[0],array_replace($lots[1],['ID_FACTURA_LINIA'=>99])]));
$corrected=['ID'=>15,'IDPAG'=>701,'TOTAL'=>'40.00','ORIGINAL_TOTAL'=>'100.00'];
reject(fn()=>Scope::memberScope(11,$corrected,0,$web));
$correctedScope=Scope::memberScope(11,$corrected,0,array_replace($web,['A_PAGAR'=>'40.00']))+['bank_review_required'=>false];
check(Link::canonical(Scope::summarize($uuid,[$correctedScope]))['members'][0]['original_net_cents']===10000);
check(Remainder::amounts(Link::canonical(Scope::summarize($uuid,[$correctedScope])),11,701)===null);
$affiliate=Scope::memberScope(11,['ID'=>15,'IDPAG'=>701,'TOTAL'=>'40.00'],0,array_replace($web,['TIPUS_DESC'=>4,'USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT']));
check($affiliate['residual_supported']);
reject(fn()=>Scope::memberScope(11,['ID'=>15,'IDPAG'=>701,'TOTAL'=>'40.00'],0,array_replace($web,['TIPUS_DESC'=>4,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'])));

check(!Scope::summarize($uuid,[array_replace($row,['bank_review_required'=>true])])['replacement_preflight_ready']);
check(!Scope::summarize($uuid,[array_replace($row,['residual_supported'=>false])])['replacement_preflight_ready']);
$prior=['TIPUS_MOVIMENT'=>'CHARGE','TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT','PAYMENT_ALLOCATION_COUNT'=>1,'PAYMENT_TOTAL'=>'20.00','IMPORT_ASSIGNAT'=>'20.00'];
Scope::assertPriorCharge($prior,true);
reject(fn()=>Scope::assertPriorCharge($prior,false));
reject(fn()=>Scope::assertPriorCharge(array_replace($prior,['PAYMENT_ALLOCATION_COUNT'=>2]),true));
reject(fn()=>Scope::assertPriorCharge(array_replace($prior,['IMPORT_ASSIGNAT'=>'19.99']),true));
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
// A signed substitution is the effective fiscal document, not another
// cash lot. A reduction in this member is never resurrected as a remainder.
$diffUuid='11111111-2222-4333-8444-555555555555';
$subUuid='66666666-7777-4888-8999-aaaaaaaaaaaa';
$diff=['schema'=>'UC004_MEMBER_CORRECTION_V1','original'=>$uuid,'mode'=>'DIFERENCIES',
    'before'=>[11=>'40.00',12=>'70.00'],'after'=>[11=>'40.00',12=>'60.00']];
$sub=['schema'=>'UC004_MEMBER_CORRECTION_V1','original'=>$uuid,'mode'=>'SUBSTITUCIO',
    'before'=>$diff['after'],'after'=>[11=>'40.00',12=>'0.00']];
check(Remainder::unchangedCorrectionChain([$diffUuid=>$diff],11,'40.00',$uuid,$uuid)===[$diffUuid]);
check(Remainder::unchangedCorrectionChain([$diffUuid=>$diff,$subUuid=>$sub],11,'40.00',$uuid,$subUuid)===[$diffUuid,$subUuid]);
check(Remainder::unchangedCorrectionChain([$subUuid=>array_replace($sub,['before'=>$diff['before']])],11,'40.00',$uuid,$subUuid)===[$subUuid]);
reject(fn()=>Remainder::unchangedCorrectionChain([$diffUuid=>$diff,$subUuid=>$sub],12,'70.00',$uuid,$subUuid));
reject(fn()=>Remainder::unchangedCorrectionChain([$diffUuid=>$diff,$subUuid=>$sub],11,'40.00',$uuid,$uuid));
reject(fn()=>Remainder::unchangedCorrectionChain([$subUuid=>$sub,$diffUuid=>$diff],11,'40.00',$uuid,$subUuid));
reject(fn()=>Remainder::unchangedCorrectionChain([$subUuid=>array_replace($sub,['original'=>$diffUuid])],11,'40.00',$uuid,$subUuid));
reject(fn()=>Remainder::unchangedCorrectionChain([$subUuid=>array_replace($sub,['schema'=>'LEGACY_FULL'])],11,'40.00',$uuid,$subUuid));
reject(fn()=>Remainder::unchangedCorrectionChain([],11,'40.00',$uuid,$uuid));
echo "UC004 sequential remainder and external bank evidence: PASS\n";
