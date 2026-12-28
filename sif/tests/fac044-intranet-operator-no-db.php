<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\Fac044OriginalTpvReturn as Scope;
use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\EnrollmentCancellationApprovalProducer as Producer;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Commercial;
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority as Routes;
// Pure policy checks only. No database or financial/operational records.
$count=0;
function check(bool $ok):void{global $count;if(!$ok)throw new RuntimeException('Operator intake policy failed at '.($count+1));$count++;}
$payment='a0000000-0000-4000-8000-000000000001';$other='a0000000-0000-4000-8000-000000000002';
$lot='a0000000-0000-4000-8000-000000000003';$otherLot='a0000000-0000-4000-8000-000000000004';
$scope=['schema'=>Scope::SELECTED_TPV,'uuid_payment'=>$payment,'ds_order'=>'123456789012',
    'enrollment_id'=>42,'uuid_factura'=>'a0000000-0000-4000-8000-000000000005','line_id'=>1,
    'lots'=>[$lot],'confirmed_charge_cents'=>5000];
$snapshot=['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>4000,'owner_verified'=>false,'receipts_verified'=>true,
    'eligible_lots'=>[$lot=>5000,$otherLot=>5000],
    'receipt_attributions_by_lot'=>[$lot=>['uuid_payment'=>$payment],$otherLot=>['uuid_payment'=>$other]],
    'original_tpv_scope'=>$scope];
check(Scope::matches($snapshot,$scope)&&Scope::tpvScope($scope));
$v=PendingRefundCases::availabilityForLots($snapshot,[$otherLot=>2000],$scope);
check($v['status']==='CALCULATED'&&$v['available_cents']===4000&&$v['available_by_lot']===[$lot=>4000]);
check(PendingRefundCases::availabilityForLots($snapshot,[$lot=>4500],$scope)['available_cents']===500);
check(PendingRefundCases::availabilityForLots($snapshot,[])['status']==='REVIEW');
$bad=$scope;$bad['lots']=[$otherLot];$changed=$snapshot;$changed['original_tpv_scope']=$bad;
check(!Scope::matches($changed,$bad));
$bad=$scope;$bad['lots']=[$lot,$otherLot];$changed['original_tpv_scope']=$bad;
check(!Scope::matches($changed,$bad));
$changed=$snapshot;$changed['receipts_verified']=false;
check(!Scope::matches($changed,$scope));
$changed=$snapshot;$changed['web_cents']=9999;
check(PendingRefundCases::availabilityForLots($changed,[],$scope)['status']==='REVIEW');
$source=['enrollment_id'=>42,'idpag'=>123,'state'=>'1','price_cents'=>8000,'payment_cents'=>8000];
$quote=Producer::operatorQuote($source,'CANCEL-contract');
check(Commercial::protectedAmount($source,$quote)===8000);
$source['price_cents']=7000;check(Commercial::protectedAmount($source,$quote)===null);
check(Routes::allows('1|2','2','1',['1','2']));
check(!Routes::allows('1','2','1',['1','2']));
echo "PASS $count pure operator policy checks (no financial effects)\n";
