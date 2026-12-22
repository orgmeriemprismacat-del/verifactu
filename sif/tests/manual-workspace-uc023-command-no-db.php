<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';
require __DIR__.'/../src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php';
require __DIR__.'/../src/Service/ManualWorkspaceUc023Command.php';
require __DIR__.'/../src/Service/SensitiveDiscountPaymentFence.php';

use Prisma\Sif\Service\ManualWorkspaceUc023Command as C;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as P;
use Prisma\Sif\Exception\SifException;
function check(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function denied(callable $fn):void {try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException('Unexpected command accepted');}
$c=['mode'=>'TRANSFER','reference'=>'test-uc023','bank'=>'BBVA','date'=>'2026-01-02','amount'=>'35.00'];
$s=['kind'=>'CURS','idpag'=>12,'member_ids'=>[31],'net'=>'95.00','paid'=>'0.00'];
$coverage=['state'=>'RECONCILED_OBSERVATION','invoices'=>[]];
$obs=['scope'=>$s,'coverage_state'=>$coverage['state'],'plan'=>P::decide($c,$s,$coverage,null)];
check(C::firstScope($obs,$c)===$s,'first fractional candidate');
check(C::fiscalRequest($s,$c,['mode'=>'ORIGINAL','province'=>'Barcelona'])===
    ['id_insc'=>31,'idpag'=>12,'amount'=>'35.00','workspace_verified_contact'=>true,'billing_mode'=>'ORIGINAL','billing_province'=>'Barcelona'],'original recipient');
check(C::fiscalRequest($s,$c,['mode'=>'SAVED_ENTITY','entity_id'=>7,'province'=>'Barcelona'])['billing_entity_id']===7,'saved entity');
$custom=['name'=>'Test','nif'=>'TEST','country'=>'ES']; // schema verified by canonical proposal, no authority here
check(C::fiscalRequest($s,$c,['mode'=>'CUSTOM','custom'=>$custom])['billing_custom']===$custom,'custom proposed');
denied(fn()=>C::fiscalRequest($s,$c,['mode'=>'ORIGINAL','province'=>'Barcelona','operation_date'=>'2026-01-01']));
denied(fn()=>C::fiscalRequest($s,$c,['mode'=>'SAVED_ENTITY','entity_id'=>7,'province'=>'Barcelona','amount'=>'5.00']));
foreach(['kind'=>'PACK','paid'=>'1.00','member_ids'=>[31,32]] as $k=>$v){$bad=$obs;$bad['scope'][$k]=$v;denied(fn()=>C::firstScope($bad,$c));}
foreach(['receipt'=>['assigned'=>'0.00'],'new_invoice_amount'=>'10.00','action'=>'ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER','invoice_allocations'=>[['amount'=>'35.00']]] as $k=>$v){
    $bad=$obs;$bad['plan'][$k]=$v;denied(fn()=>C::firstScope($bad,$c));
}
$bad=$obs;$bad['coverage_state']='REVIEW';denied(fn()=>C::firstScope($bad,$c));
$tpv=['mode'=>'TPV','reference'=>'123456'];denied(fn()=>C::firstScope($obs,$tpv));
putenv('SIF_ENV=development');putenv('SIF_MANUAL_LINKED_UC023_DEV_ENABLED=0');
check(!C::enabled(['env'=>'development'])&&!C::TERMINAL_RELEASED,'cutover disabled');
echo "PASS UC023 workspace command contract\n";
require __DIR__.'/../src/Service/ManualHumanBankReceiptReviewPolicy.php';
$reviewFacts=['version'=>'UC023-HUMAN-BANK-REVIEW-v1','source'=>'OPERATOR_BANK_VIEWED','bank'=>'BBVA',
    'bank_account_code'=>'DEV','reference'=>'test','amount'=>'35.00','movement_date'=>'2026-01-02',
    'uuid_operation'=>'a7663007-0c54-4f4e-9e97-e62132473a05','inscription_id'=>31,'idpag'=>12,
    'command_id'=>'37102ea8-5cc1-4c67-bd75-82fe4e4cb850','actor_id'=>'actor-1','actor_role'=>'GESTIO',
    'document_sha256'=>null];
$legacyDigest=hash('sha256',json_encode($reviewFacts,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
$reordered=$reviewFacts;ksort($reordered);
check(Prisma\Sif\Service\ManualHumanBankReceiptReviewPolicy::digestFacts($reordered)===$legacyDigest,
    'MySQL reordered JSON keeps original review digest');
$mutated=$reordered;$mutated['amount']='35.01';
check(Prisma\Sif\Service\ManualHumanBankReceiptReviewPolicy::digestFacts($mutated)!==$legacyDigest,
    'changed money changes digest');
denied(fn()=>Prisma\Sif\Service\ManualHumanBankReceiptReviewPolicy::digestFacts($reordered+['extra'=>true]));
echo "PASS UC023 bank review JSON digest compatibility\n";
