<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\Fac044OriginalTpvReturn as Scope;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier as Verifier;
use Prisma\Sif\Service\RefundRegistrationSourceResolver as Resolver;
use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Exception\SifException;

// Pure validation contract. No DB, payment, credential, signature or case is created.
$checks=0;
function check(bool $valid):void{global $checks;if(!$valid)throw new RuntimeException('Direct receipt contract failed');++$checks;}
function rejects(callable $run):void{global $checks;try{$run();}catch(DomainException|SifException){++$checks;return;}throw new RuntimeException('Unsafe direct receipt accepted');}
$payment='a0000000-0000-4000-8000-000000000001';
$invoice='a0000000-0000-4000-8000-000000000002';
$lot='a0000000-0000-4000-8000-000000000003';
$source='contract-test-only';$digest=hash('sha256',$source);
$sc=['schema'=>Scope::BANK_SCHEMA,'uuid_payment'=>$payment,'ds_order'=>null,'enrollment_id'=>42,'uuid_factura'=>$invoice,
    'line_id'=>1,'lots'=>[$lot],'confirmed_charge_cents'=>8000];
check(Scope::sameScope($sc,array_reverse($sc,true)));
$case=['display_json'=>json_encode(['original_tpv_scope'=>$sc],JSON_THROW_ON_ERROR)];
$snapshot=['ledger_cents'=>8000,'web_cents'=>8000,'protected_cents'=>2000,'receipts_verified'=>true,
    'owner_verified'=>false,'eligible_lots'=>[$lot=>8000],'original_tpv_scope'=>$sc];
check(PendingRefundCases::availabilityForLots($snapshot,[])['status']==='REVIEW');
check(PendingRefundCases::availabilityForLots($snapshot,[$lot=>1000],$sc)['available_cents']===5000);
$e=['version'=>'UC028-EXTERNAL-REFUND-v1','key_id'=>'contract','environment'=>'development',
    'external_refund_id'=>'contract','provider'=>'contract','method'=>'TRANSFERENCIA','reference'=>'contract','bank'=>'contract',
    'status'=>'SETTLED','amount'=>'10.00','currency'=>'EUR','settled_at'=>'2020-01-01 10:00:00',
    'source_evidence_sha256'=>$digest,'verified_by'=>'contract','verified_at'=>'2020-01-01 11:00:00','notification'=>null,
    'beneficiary'=>['type'=>Scope::TRANSFER,'ref'=>$payment,'name'=>'Transferència registrada','destination_sha256'=>$digest],
    'allocations'=>[['uuid_factura'=>$invoice,'source_enrollment_id'=>42,'amount'=>'10.00','origin_payment_uuids'=>[$payment],
       'owner_type'=>Scope::TRANSFER,'owner_ref'=>$payment,'ownership_basis'=>'DIRECT','ownership_evidence_ref'=>$digest,
       'consent_evidence_ref'=>null,'uuid_credit'=>null]]];
Verifier::validatePayload($e,$source);Scope::assertCase($case,$e);check((new Resolver())->receiptPlan($e)['amount']==='10.00');
$tpvScope=array_replace($sc,['schema'=>Scope::SCHEMA,'ds_order'=>'123456789012']);
Scope::assertCase(['display_json'=>json_encode(['original_tpv_scope'=>$tpvScope])],$e);++$checks;
rejects(fn()=>Scope::assertCase(['display_json'=>'{}'],$e));
$bad=$e;$bad['allocations'][0]['uuid_factura']=$lot;rejects(fn()=>Scope::assertCase($case,$bad));
$bad=$e;$bad['allocations'][0]['uuid_credit']=$lot;rejects(fn()=>Verifier::validatePayload($bad,$source));
$bad=$e;$bad['allocations'][0]['ownership_basis']='ASSIGNMENT';rejects(fn()=>Verifier::validatePayload($bad,$source));
$bad=$e;$bad['allocations'][]=$bad['allocations'][0];rejects(fn()=>Verifier::validatePayload($bad,$source));
$bad=$e;$bad['environment']='production';rejects(fn()=>Verifier::validatePayload($bad,$source));
rejects(fn()=>Verifier::validatePayload($e,'different-document'));
$bad=$e;$bad['status']='PENDING';rejects(fn()=>Verifier::validatePayload($bad,$source));
$bad=$e;$bad['notification']=['email'=>'contract@example.invalid','evidence_ref'=>'contract'];rejects(fn()=>Verifier::validatePayload($bad,$source));
$independent=$e;$independent['allocations'][0]['source_enrollment_id']=null;
$independent['allocations'][0]['uc004_entity_line']=1;$independent['allocations'][0]['direct_independent_receipt']=true;
Verifier::validatePayload($independent,$source);check(Resolver::kind($independent['allocations'][0])==='FREE');
check((new Resolver())->receiptPlan($independent)['allocations']===[['uuid_factura'=>$invoice,'amount'=>'10.00','allocation_type'=>'INVOICE_REFUND']]);
$bad=$independent;$bad['allocations'][0]['uc004_entity_line']=2;rejects(fn()=>Verifier::validatePayload($bad,$source));
$bad=$independent;$bad['allocations'][0]['direct_independent_receipt']=false;rejects(fn()=>Verifier::validatePayload($bad,$source));
$bad=$independent;$bad['allocations'][0]['source_enrollment_id']=42;rejects(fn()=>Verifier::validatePayload($bad,$source));
$bad=$independent;$bad['allocations'][0]['pending_refund_reservations']=[];rejects(fn()=>Verifier::validatePayload($bad,$source));
echo "PASS $checks pure FAC044 direct receipt checks (no financial effects)\n";
