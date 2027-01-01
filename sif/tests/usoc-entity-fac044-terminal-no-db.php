<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\UsocEntityPendingRefund as Owner;

$checks=0;
function yes(bool $ok):void {global $checks;if(!$ok)throw new RuntimeException('Unexpected decision');$checks++;}
function no(callable $fn):void {global $checks;try{$fn();}catch(DomainException|\Prisma\Sif\Exception\SifException $e){$checks++;return;}throw new RuntimeException('Unsafe decision accepted');}
$proof=['deferred_economic'=>true,'deferred_fiscal'=>true,'available_cents'=>12000];
$cmd=['amount_cents'=>8000,'reason'=>'Acord de devolució parcial','fiscal_action'=>'RECTIFY',
    'fiscal_reason'=>'Servei cancel·lat documentat','mode'=>'DIFERENCIES','type'=>'R1','fiscal_amount'=>'-90.00','legal_basis'=>'Fonament legal documentat'];
yes(Owner::decisionInput($cmd,$proof)['amount_cents']===8000);
yes(Owner::decisionInput(array_replace($cmd,['mode'=>'SUBSTITUCIO','fiscal_amount'=>'30.00']),$proof)['mode']==='SUBSTITUCIO');
yes(Owner::decisionInput(array_replace($cmd,['amount_cents'=>0,'fiscal_action'=>'NO_FISCAL_EFFECT']),$proof)['amount_cents']===0);
no(fn()=>Owner::decisionInput(array_replace($cmd,['amount_cents'=>12001]),$proof));
no(fn()=>Owner::decisionInput(array_replace($cmd,['fiscal_action'=>'ALREADY_RESOLVED']),$proof));
no(fn()=>Owner::decisionInput(array_replace($cmd,['type'=>'F1']),$proof));
no(fn()=>Owner::decisionInput(array_replace($cmd,['mode'=>'SUBSTITUCIO','fiscal_amount'=>'-30.00']),$proof));
no(fn()=>Owner::decisionInput(array_replace($cmd,['fiscal_amount'=>'0.00']),$proof));
no(fn()=>Owner::decisionInput($cmd,array_replace($proof,['deferred_economic'=>false])));
no(fn()=>Owner::decisionInput($cmd,array_replace($proof,['deferred_fiscal'=>false])));
$invoice='11111111-1111-4111-8111-111111111111';$charge='22222222-2222-4222-8222-222222222222';
$account=['available_cents'=>4200,'enrollment_id'=>17,'invoice_uuid'=>$invoice,'entries'=>[['UUID_PAYMENT'=>$charge,'TIPUS_MOVIMENT'=>'CHARGE']],
    'document'=>['payload'=>['billing'=>['nif'=>'G12345678']]]];
$part=['source_enrollment_id'=>17,'uuid_factura'=>$invoice,'amount'=>'42.00','origin_payment_uuids'=>[$charge],
    'owner_type'=>'ENTITY','owner_ref'=>'NIF:G12345678','ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'BANK-REF-01'];
$e=['version'=>'UC028-EXTERNAL-REFUND-v1','status'=>'SETTLED','currency'=>'EUR','method'=>'TRANSFERENCIA','amount'=>'42.00',
    'beneficiary'=>['type'=>'ENTITY','ref'=>'NIF:G12345678'],'allocations'=>[$part]];
yes(Owner::receiptAmount($account,$e)===4200);
yes(Owner::receiptAmount($account,array_replace($e,['method'=>'REDSYS']))===4200);
no(fn()=>Owner::receiptAmount($account,array_replace($e,['beneficiary'=>['type'=>'PERSON','ref'=>'NIF:G12345678']])));
no(fn()=>Owner::receiptAmount($account,array_replace($e,['allocations'=>[array_replace($part,['source_enrollment_id'=>18])]])));
no(fn()=>Owner::receiptAmount($account,array_replace($e,['allocations'=>[array_replace($part,['uuid_factura'=>'33333333-3333-4333-8333-333333333333'])]])));
no(fn()=>Owner::receiptAmount($account,array_replace($e,['allocations'=>[array_replace($part,['origin_payment_uuids'=>['33333333-3333-4333-8333-333333333333']])]])));
no(fn()=>Owner::receiptAmount($account,array_replace($e,['allocations'=>[array_replace($part,['uuid_credit'=>'33333333-3333-4333-8333-333333333333'])]])));
no(fn()=>Owner::receiptAmount($account,array_replace($e,['method'=>'MANUAL'])));
no(fn()=>Owner::receiptAmount($account,array_replace($e,['amount'=>'43.00'])));
no(fn()=>Owner::receiptAmount($account,array_replace($e,['status'=>'PENDING'])));
// A reassignment payment is not the physical charge to be returned.
$compensation='33333333-3333-4333-8333-333333333333';
$account['entries']=[['UUID_PAYMENT'=>$compensation,'TIPUS_MOVIMENT'=>'COMPENSATION']];
$account['entity_transfer']=['spent'=>0,'funding'=>[$charge=>4200]];
yes(Owner::receiptAmount($account,$e)===4200);
foreach([[$compensation],[$charge,$compensation]] as $origins){
    $wrong=array_replace($part,['origin_payment_uuids'=>$origins]);
    no(fn()=>Owner::receiptAmount($account,array_replace($e,['allocations'=>[$wrong]])));
}
$account['entity_transfer']['funding']=[$charge=>4199,'44444444-4444-4444-8444-444444444444'=>1];
no(fn()=>Owner::receiptAmount($account,$e));
$account['entity_transfer']=['spent'=>1,'funding'=>[$charge=>4200]];
no(fn()=>Owner::receiptAmount($account,$e));
echo "PASS $checks independent entity decision/receipt scope checks\n";
