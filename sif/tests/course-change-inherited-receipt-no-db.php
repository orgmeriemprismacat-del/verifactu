<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeApprovedEvidence as Approval;
use Prisma\Sif\Service\TransitionalCourseChangeReceiptEvidence as Receipt;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Commercial;

require_once __DIR__.'/../src/Service/TransitionalCourseChangeReceiptEvidence.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeApprovedEvidence.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';
require_once __DIR__.'/../src/Service/TransitionalEnrollmentCommercialEvidence.php';

$n=0;
$check=static function(bool $success)use(&$n):void {
    if (!$success) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$uuid=static fn(int $i):string=>sprintf('%08d-1111-4111-8111-111111111111',$i);
$rootId=$uuid(1);$moved=$uuid(2);$again=$uuid(3);
$root=['root_movement_uuid'=>$rootId,'root_enrollment_id'=>10,'uuid_payment'=>$uuid(4),
    'uuid_factura'=>$uuid(5),'line_id'=>99,'remaining_cents'=>1800,'incoming_transfer_uuid'=>$moved,
    'current_invoice_uuid'=>$uuid(6)];
$source=['enrollment_id'=>20,'idpag'=>202];
$physical=['verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'accounting-original',
    'owner_key'=>str_repeat('a',64),'lot_uuid'=>$rootId,'root_movement_uuid'=>$rootId,
    'root_enrollment_id'=>10,'current_enrollment_id'=>10,'current_idpag'=>101,'original_idpag'=>101,
    'uuid_payment'=>$root['uuid_payment'],'uuid_factura'=>$root['uuid_factura'],'line_id'=>99,
    'remaining_cents'=>1800,'original_lot_cents'=>3500,'confirmed_charge_cents'=>3500,
    'receipt_reference'=>'ORDER01','uuid_operation'=>$uuid(7),
    'certificate_fingerprint'=>str_repeat('b',64),'coverage_fingerprint'=>str_repeat('c',64)];
$scope=Receipt::inheritedScope($physical,$moved,$root,$source,101);
$check(is_array($scope)&&Commercial::verifiedOwner($moved,$root,$source,null,$scope)===$physical['owner_key']);
$check($scope['original_idpag']===101&&$scope['current_idpag']===202&&$scope['current_invoice_uuid']===$uuid(6));
$check($scope['uuid_payment']===$physical['uuid_payment']&&$scope['uuid_factura']===$physical['uuid_factura']);
$check($scope['lot_uuid']===$moved&&$scope['root_movement_uuid']===$rootId&&$scope['remaining_cents']===1800);
$approval=['origin'=>20,'baseline'=>[20=>['idpag'=>202,'before_cents'=>1800]],
    'parts'=>[$moved=>1300],'reserve_parts'=>[$moved=>500],'roots'=>[$moved=>$rootId],
    'receipt_scope_sha256'=>[$moved=>Approval::fingerprint($scope)]];
$check(Approval::approvesReceipt($approval,$scope));
$check(!Approval::approvesReceipt($approval,$physical));
foreach (['owner_key'=>str_repeat('d',64),'original_idpag'=>102,'current_idpag'=>203,'remaining_cents'=>1799,
    'current_invoice_uuid'=>$uuid(8),'root_movement_uuid'=>$uuid(9),'uuid_payment'=>$uuid(9),
    'certificate_fingerprint'=>str_repeat('e',64)] as $key=>$bad) {
    $check(!Approval::approvesReceipt($approval,array_replace($scope,[$key=>$bad])));
}
foreach (['remaining_cents'=>1801,'root_enrollment_id'=>11,'uuid_payment'=>$uuid(9),
    'incoming_transfer_uuid'=>$again,'root_movement_uuid'=>$uuid(9),
    'current_invoice_uuid'=>'not-a-uuid','line_id'=>100] as $key=>$bad)
    $check(Receipt::inheritedScope($physical,$moved,array_replace($root,[$key=>$bad]),$source,101)===null);
$check(Receipt::inheritedScope($physical,$moved,$root,['enrollment_id'=>10,'idpag'=>202],101)===null);
$check(Receipt::inheritedScope($physical,$moved,$root,['enrollment_id'=>20,'idpag'=>101],101)===null);
$check(Receipt::inheritedScope($physical,$moved,$root,$source,102)===null);
$check(Receipt::inheritedScope(array_replace($physical,['original_lot_cents'=>1799]),$moved,$root,$source,101)===null);
// A second change still has the same physical payer, receipt and invoice.
// Sign a new exact current lot/residual, never reuse the previous approval.
$nextRoot=array_replace($root,['incoming_transfer_uuid'=>$again,'remaining_cents'=>1300,'current_invoice_uuid'=>$uuid(8)]);
$nextPhysical=array_replace($physical,['remaining_cents'=>1300]);
$nextSource=['enrollment_id'=>30,'idpag'=>303];
$next=Receipt::inheritedScope($nextPhysical,$again,$nextRoot,$nextSource,101);
$check(is_array($next)&&$next['owner_key']===$scope['owner_key']&&$next['uuid_payment']===$scope['uuid_payment']);
$check($next['original_idpag']===101&&$next['root_enrollment_id']===10&&$next['remaining_cents']===1300);
$check(!Approval::approvesReceipt($approval,$next));
$check(Commercial::verifiedOwner($again,$nextRoot,$nextSource,null,$next)===$physical['owner_key']);
// An unscoped transfer can retain known economic ownership; that is NOT
// evidence of fiscal coverage and must remain distinct in the fingerprint.
$unscoped=Receipt::inheritedScope($physical,$moved,array_replace($root,['current_invoice_uuid'=>null]),$source,101);
$check(is_array($unscoped)&&$unscoped['current_invoice_uuid']===null&&!Approval::approvesReceipt($approval,$unscoped));
echo "PASS $n inherited UC071 receipt binding assertions\n";
