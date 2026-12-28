<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\Fac044OriginalTpvReturn as Scope;
use Prisma\Sif\Service\Fac044NativeDisposition as Native;
use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\Fac044MassCancellationRectification as Mass;
use Prisma\Sif\Exception\SifException;

// Pure domain contracts: no DB, banking, document issuance or simulated operation.
$n=0;
function check(bool $ok):void {global $n;if(!$ok)throw new RuntimeException('contract failed at '.$n);++$n;}
function rejects(callable $fn):void {try{$fn();}catch(DomainException|SifException){check(true);return;}check(false);}
$payment='a0000000-0000-4000-8000-000000000001';
$invoice='a0000000-0000-4000-8000-000000000002';
$lot='a0000000-0000-4000-8000-000000000003';
$case='a0000000-0000-4000-8000-000000000004';
$rect='a0000000-0000-4000-8000-000000000005';
$receipt=['schema'=>Scope::SCHEMA,'uuid_payment'=>$payment,'ds_order'=>'123456789012','enrollment_id'=>42,'uuid_factura'=>$invoice,
    'line_id'=>1,'lots'=>[$lot],'confirmed_charge_cents'=>8000];
$source=['ledger_cents'=>8000,'web_cents'=>8000,'protected_cents'=>0,'receipts_verified'=>true,
    'owner_verified'=>false,'eligible_lots'=>[$lot=>8000],'original_tpv_scope'=>$receipt];
$fiscal=['uuid'=>$invoice,'net_cents'=>0,'rectification'=>$rect];
Cases::assertFreeRetention($source,[$lot=>8000],[$lot=>0],$receipt,$fiscal);check(true);
Cases::assertFreeRetention($source,[$lot=>8000],[$lot=>3000],$receipt,$fiscal);check(true);
rejects(fn()=>Cases::assertFreeRetention($source,[$lot=>8000],[$lot=>0],$receipt,array_replace($fiscal,['net_cents'=>1])));
rejects(fn()=>Cases::assertFreeRetention($source,[$lot=>8000],[$lot=>0],$receipt,array_replace($fiscal,['rectification'=>null])));
rejects(fn()=>Cases::assertFreeRetention($source,[$lot=>8000],[$lot=>9000],$receipt,$fiscal));
rejects(fn()=>Cases::assertFreeRetention(array_replace($source,['ledger_cents'=>9000]),[$lot=>8000],[$lot=>0],$receipt,$fiscal));
rejects(fn()=>Cases::assertFreeRetention($source,[$lot=>8000],[$lot=>8000],$receipt,$fiscal));
rejects(fn()=>Cases::assertFreeRetention($source,[$lot=>8000],[$lot=>0],array_replace($receipt,['uuid_payment'=>$rect]),$fiscal));
$reason='Acord acreditat: decisió-intranet · Justificació: conservar';
$scope=Cases::retentionScope($case,1,'gestio','retain',$reason,42,[$lot=>8000],[$lot=>0]);
$seal=Native::freeSeal($scope,$receipt,$fiscal);check($seal['cents']===8000);
Native::assertFreeSeal($scope,$seal);check(true);
rejects(fn()=>Native::assertFreeSeal($scope,array_replace($seal,['cents'=>7000])));
rejects(fn()=>Native::assertFreeSeal($scope,array_replace($seal,['rectification'=>$invoice])));
$allocation=Cases::sealRetentionAllocation($scope,[]);$allocation['native_free_retention']=$seal;
$event=['version'=>2,'actor_id'=>'gestio','action_name'=>'retain','reason'=>$reason,'allocation_json'=>json_encode($allocation,JSON_THROW_ON_ERROR)];
$decoded=Cases::decodeRetentionEvent($case,$event);check($decoded['native_free_retention']===$seal&&$decoded['retained_cents']===8000);
$command=Mass::correctionRequest('CANCEL-'.str_repeat('a',32),$invoice,8000);
check($command['details']['invoice_type']==='R1'&&$command['details']['correction']['amount']==='-80.00');
check($command===Mass::correctionRequest('CANCEL-'.str_repeat('a',32),$invoice,8000));
check($command['operation_request_id']!==Mass::correctionRequest('CANCEL-'.str_repeat('b',32),$invoice,8000)['operation_request_id']);
rejects(fn()=>Mass::correctionRequest('bad-request',$invoice,8000));
rejects(fn()=>Mass::correctionRequest('CANCEL-'.str_repeat('a',32),$invoice,0));
echo "PASS $n pure FAC044 fiscal/free retention contracts\n";
