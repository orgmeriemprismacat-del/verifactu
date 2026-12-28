<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\Fac044OriginalTpvReturn as Scope;
use Prisma\Sif\Service\Fac044NativeDisposition as Native;
use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\CourseCancellationPendingDecision as Mass;
use Prisma\Sif\Exception\SifException;

// Pure contract checks only; no database, fiscal documents, approvals or movements created.
$n=0;
function check(bool $ok):void {global $n;if(!$ok)throw new RuntimeException('contract failed at '.$n);++$n;}
function rejects(callable $fn):void {try{$fn();}catch(DomainException|SifException){check(true);return;}check(false);}
$payment='a0000000-0000-4000-8000-000000000001';
$invoice='a0000000-0000-4000-8000-000000000002';
$lot='a0000000-0000-4000-8000-000000000003';
$case='a0000000-0000-4000-8000-000000000004';
$dest='a0000000-0000-4000-8000-000000000005';
$scope=['schema'=>Scope::SCHEMA,'uuid_payment'=>$payment,'ds_order'=>'123456789012','enrollment_id'=>42,'uuid_factura'=>$invoice,
    'line_id'=>1,'lots'=>[$lot],'confirmed_charge_cents'=>8000];
check(Native::receiptScope($scope,42));
check(!Native::receiptScope($scope,43));
check(!Native::receiptScope(array_replace($scope,['lots'=>[$lot,$dest]]),42));
$source=['ledger_cents'=>8000,'web_cents'=>8000,'protected_cents'=>2000,'receipts_verified'=>true,
    'owner_verified'=>false,'eligible_lots'=>[$lot=>8000],'original_tpv_scope'=>$scope];
Cases::assertProtectedRetention($source,[$lot=>8000],[$lot=>6000],$scope);check(true);
rejects(fn()=>Cases::assertProtectedRetention(array_replace($source,['protected_cents'=>0]),[$lot=>8000],[$lot=>6000],$scope));
rejects(fn()=>Cases::assertProtectedRetention($source,[$lot=>8000],[$lot=>6000]));
rejects(fn()=>Cases::assertProtectedRetention($source,[$lot=>8000],[$lot=>6000],array_replace($scope,['uuid_payment'=>$dest])));
$d=['economic_action'=>'REVIEW','fiscal_action'=>'RECTIFICATION_COMPLETED','keep'=>0,'refund'=>0,
    'hold'=>8000,'paid'=>8000,'protected_cents'=>0,'uuid_original'=>$invoice];
$a=['enrollment_id'=>42,'released_cents'=>8000,'display'=>['original_tpv_scope'=>$scope],'reuse'=>['original_reservation'=>[]]];
check(Mass::nativeDirectHandoff(['decision'=>$d],$a));
check(!Mass::nativeDirectHandoff(['decision'=>array_replace($d,['fiscal_action'=>'NONE'])],$a));
check(!Mass::nativeDirectHandoff(['decision'=>array_replace($d,['keep'=>1])],$a));
check(!Mass::nativeDirectHandoff(['decision'=>$d],array_replace($a,['reuse'=>['original_reservation'=>[],'settlements'=>[]]])));
$s=['case_id'=>$case,'case_version'=>1,'edition'=>null,'cancellation_event'=>null,'parts'=>[$lot=>2000]];
$decision=Native::transferDecision($s,$dest);
check($decision['destinations']===[$lot=>$dest]);
check($decision['approval_ref']==='INTRA-FAC044:'.$case.':1');
check(Native::transferDecision(array_replace($s,['case_version'=>2]),$dest)['decision_sha256']!==$decision['decision_sha256']);
echo "PASS $n pure FAC044 disposition contracts (no financial effects)\n";
