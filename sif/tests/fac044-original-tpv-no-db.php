<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\Fac044OriginalTpvReturn as Scope;
use Prisma\Sif\Service\PendingRefundCases;

function check(bool $ok):void {if(!$ok)throw new RuntimeException('Original TPV contract failed');}
function rejects(callable $fn):void {try{$fn();}catch(DomainException|\Prisma\Sif\Exception\SifException){return;}throw new RuntimeException('Unsafe scope accepted');}
$payment='a0000000-0000-4000-8000-000000000001';
$invoice='a0000000-0000-4000-8000-000000000002';
$lot='a0000000-0000-4000-8000-000000000003';
$order='123456789012';
$scope=['schema'=>Scope::SCHEMA,'uuid_payment'=>$payment,'ds_order'=>$order,'enrollment_id'=>42,
    'uuid_factura'=>$invoice,'line_id'=>1,'lots'=>[$lot],'confirmed_charge_cents'=>8000];
$snapshot=['ledger_cents'=>8000,'web_cents'=>8000,'protected_cents'=>2000,'receipts_verified'=>true,
    'owner_verified'=>false,'eligible_lots'=>[$lot=>8000],'original_tpv_scope'=>$scope];
check(Scope::matches($snapshot,$scope));
check(PendingRefundCases::availabilityForLots($snapshot,[])['status']==='REVIEW');
$v=PendingRefundCases::availabilityForLots($snapshot,[$lot=>1000],$scope);
check($v['status']==='CALCULATED'&&$v['available_cents']===5000&&$snapshot['owner_verified']===false);
check(PendingRefundCases::availabilityForLots($snapshot,[],array_replace($scope,['ds_order'=>'123456789013']))['status']==='REVIEW');
$hash=Scope::destinationHash($payment,$order);
$evidence=['environment'=>'development','method'=>'REDSYS','beneficiary'=>['type'=>Scope::BENEFICIARY,
    'ref'=>$payment,'name'=>'TPV original','destination_sha256'=>$hash],
    'redsys_origin'=>['uuid_payment'=>$payment,'ds_order'=>$order],
    'allocations'=>[['source_enrollment_id'=>42,'uuid_factura'=>$invoice,'owner_type'=>Scope::BENEFICIARY,
        'owner_ref'=>$payment,'ownership_basis'=>'DIRECT','ownership_evidence_ref'=>$hash,
        'consent_evidence_ref'=>null,'uuid_credit'=>null,'origin_payment_uuids'=>[$payment]]]];
$case=['display_json'=>json_encode(['original_tpv_scope'=>$scope],JSON_THROW_ON_ERROR)];
Scope::assertEvidence($evidence);Scope::assertCase($case,$evidence);
$bank=array_replace($evidence,['method'=>'TRANSFERENCIA']);
rejects(fn()=>Scope::assertEvidence($bank));rejects(fn()=>Scope::assertCase($case,$bank));
$other=$evidence;$other['redsys_origin']['ds_order']='123456789013';
rejects(fn()=>Scope::assertEvidence($other));rejects(fn()=>Scope::assertCase($case,$other));
$credit=$evidence;$credit['allocations'][0]['uuid_credit']=$lot;
rejects(fn()=>Scope::assertEvidence($credit));rejects(fn()=>Scope::assertCase($case,$credit));
$assignment=$evidence;$assignment['allocations'][0]['ownership_basis']='ASSIGNMENT';
rejects(fn()=>Scope::assertEvidence($assignment));rejects(fn()=>Scope::assertCase($case,$assignment));
$mixed=$evidence;$mixed['allocations'][]=$evidence['allocations'][0];
rejects(fn()=>Scope::assertEvidence($mixed));rejects(fn()=>Scope::assertCase($case,$mixed));
echo "PASS FAC044 original TPV scope, caps and negative rail tests\n";
