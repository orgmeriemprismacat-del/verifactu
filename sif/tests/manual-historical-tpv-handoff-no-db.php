<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualHistoricalTpvHandoff as Handoff;
use Prisma\Sif\Exception\SifException;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('assertion failed');}
function reject(callable $f):void{try{$f();}catch(SifException $e){return;}throw new RuntimeException('expected rejection');}
$payment='11111111-1111-4111-8111-111111111111';
$f1='22222222-2222-4222-8222-222222222222';
$f2='33333333-3333-4333-8333-333333333333';
$operation='44444444-4444-4444-8444-444444444444';
$jobUuid='55555555-5555-4555-8555-555555555555';
$scope=['kind'=>'CURS','idpag'=>15,'member_ids'=>[5],'net'=>'95.00','paid'=>'95.00'];
$order='1234AB';$hash=str_repeat('a',64);
$snapshot=['inscription'=>['ID'=>5],'payment'=>['idpag'=>15,'amount'=>'95.00','contract_total'=>'95.00','paid_before'=>'0.00'],
    'operation'=>['uuid'=>$operation],'confirmed_billing'=>['name'=>'Prova','nif'=>'12345678Z']];
$i=['DS_ORDER'=>$order,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'5','IDPAG'=>15,'CURRENCY'=>'EUR','TERMINAL'=>'1','STATUS'=>'PENDING',
    'UUID_INTENT'=>'12345678-1234-4234-8234-123456789abc','EXPECTED_AMOUNT'=>'95.00','SNAPSHOT_JSON'=>json_encode($snapshot)];
$n=['ID'=>2,'DS_ORDER'=>$order,'IDPAG'=>15,'STATUS'=>'VALIDATED','SIGNATURE_VALID'=>1,'PAYLOAD_HASH'=>$hash,'IMPORT'=>'95.00','RESPONSE_CODE'=>'0000','TERMINAL'=>'1','CURRENCY_CODE'=>'978'];
$s=['DS_ORDER'=>$order,'STATUS'=>'CAPTURED','PAYLOAD_HASH'=>$hash,'IMPORT'=>'95.00','RESPONSE_CODE'=>'0000'];
$p=['UUID_PAYMENT'=>$payment,'DS_ORDER'=>$order,'METODE'=>'REDSYS','TIPUS_MOVIMENT'=>'CHARGE',
    'ESTAT'=>'CONFIRMED','IDPAG'=>15,'IMPORT'=>'95.00','PAYLOAD_HASH'=>$hash,'DATA_MOVIMENT'=>'2026-12-01 10:00:00'];
$j=['ID'=>1,'UUID_JOB'=>$jobUuid,'UUID_INTENT'=>$i['UUID_INTENT'],'NOTIFICATION_ID'=>2,'STATUS'=>'INCIDENT','ATTEMPTS'=>3,
    'LOCKED_AT'=>null,'LOCKED_BY'=>null,'RESULT_JSON'=>null,'PROCESSED_AT'=>null,'UUID_PAYMENT'=>$payment,
    'UUID_FACTURA'=>$f1,'UPDATED_AT'=>'2026-12-01 10:01:00'];
$a=[['UUID_FACTURA'=>$f1,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','IMPORT_ASSIGNAT'=>'25.00']];
$proof=Handoff::proof($scope,$i,$n,$s,$p,$j,$a);
check($proof['prior_allocated_cents']===2500&&$proof['uuid_payment']===$payment&&$proof['uuid_job']===$jobUuid);
check(Handoff::proof($scope,$i,$n,$s,$p,null,[])['uuid_job']===null);
foreach(['QUEUED','PROCESSING','RETRY','PROCESSED'] as $state)reject(fn()=>Handoff::proof($scope,$i,$n,$s,$p,array_replace($j,['STATUS'=>$state]),$a));
foreach(['QUEUED','RETRY'] as $state){
    $idle=array_replace($j,['STATUS'=>$state,'ATTEMPTS'=>$state==='QUEUED'?0:3]);
    check(Handoff::proof($scope,$i,$n,$s,$p,$idle,$a,true)['job_status']===$state);
    reject(fn()=>Handoff::proof($scope,$i,$n,$s,$p,array_replace($idle,['LOCKED_BY'=>'worker']),$a,true));
}
reject(fn()=>Handoff::proof($scope,$i,$n,$s,$p,array_replace($j,['STATUS'=>'PROCESSING']),$a,true));
foreach(['LOCKED_AT','LOCKED_BY','RESULT_JSON','PROCESSED_AT','UUID_PAYMENT','UUID_FACTURA'] as $field)
    reject(fn()=>Handoff::proof($scope,$i,$n,$s,$p,array_replace($j,[$field=>'foreign']),$a));
reject(fn()=>Handoff::proof($scope,$i,$n,$s,array_replace($p,['IMPORT'=>'96.00']),$j,$a));
reject(fn()=>Handoff::proof($scope,$i,array_replace($n,['SIGNATURE_VALID'=>0]),$s,$p,$j,$a));
$op=['UUID_OPERATION'=>$operation,'STATUS'=>'INTENT_CREATED','CURRENCY'=>'EUR','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'5',
    'NET_AMOUNT'=>'95.00','UUID_INTENT'=>$i['UUID_INTENT'],'UUID_PAYMENT'=>$payment];
Handoff::assertOperation($proof,$op);
reject(fn()=>Handoff::assertOperation($proof,array_replace($op,['SOURCE_ID'=>'6'])));
$plan=[['uuid_factura'=>$f1,'amount_cents'=>2500,'allocation_type'=>'INVOICE_PAYMENT'],
    ['uuid_factura'=>$f2,'amount_cents'=>7000,'allocation_type'=>'INSTALLMENT_PAYMENT']];
$r=Handoff::result($proof,$plan,$f2,'INSTALLMENT_INVOICE');
check($r['uuid_factura']===$f2&&$r['uuid_payment']===$payment&&$r['payment_registered']===false);
check($r['completion_mode']==='MANUAL_HISTORICAL_FISCAL'&&$r['invoice_allocations'][0]['amount']==='25.00');
reject(fn()=>Handoff::result($proof,[$plan[0]],$f2,'INSTALLMENT_INVOICE'));
reject(fn()=>Handoff::result($proof,[$plan[0],array_replace($plan[1],['uuid_factura'=>$f1])],$f1,'INSTALLMENT_INVOICE'));
foreach(['PACK','GRUP'] as $kind){
    $snap=$snapshot;unset($snap['inscription']);$snap['items']=[['inscription'=>['ID'=>5,'IDPAG'=>15]],['inscription'=>['ID'=>6,'IDPAG'=>15]]];
    $sharedScope=array_replace($scope,['kind'=>$kind,'member_ids'=>[5,6]]);
    $intent=array_replace($i,['SOURCE_TYPE'=>$kind,'SOURCE_ID'=>$kind==='PACK'?'22':'IDPAG:15|PAID_BEFORE:0','SNAPSHOT_JSON'=>json_encode($snap)]);
    $q=Handoff::proof($sharedScope,$intent,$n,$s,$p,$j,$a);
    $sharedOp=array_replace($op,['SOURCE_TYPE'=>$kind==='PACK'?'PACK_PAYMENT':'GRUP_INVOICE','SOURCE_ID'=>$kind==='PACK'?'IDPAG:15|PACK:22':'IDPAG:15']);
    Handoff::assertOperation($q,$sharedOp);
    reject(fn()=>Handoff::assertOperation($q,array_replace($sharedOp,['NET_AMOUNT'=>'94.99'])));
}
check(Handoff::TERMINAL_RELEASED===false);
echo "PASS historical TPV original payment, signed identity, queue CAS, residual and shared family conservation\n";
