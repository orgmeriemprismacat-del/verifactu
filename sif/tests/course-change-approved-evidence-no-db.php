<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/TransitionalCourseChangeApprovedEvidence.php';
require_once __DIR__.'/../src/Service/TransitionalEnrollmentCommercialEvidence.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';

use Prisma\Sif\Service\TransitionalCourseChangeApprovedEvidence as Evidence;
$x='11111111-1111-4111-8111-111111111111';$y='22222222-2222-4222-8222-222222222222';
$owner=str_repeat('a',64);
$base=['verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'receipt-A',
    'owner_key'=>$owner,'root_enrollment_id'=>11,'current_enrollment_id'=>11,'current_idpag'=>101,
    'uuid_payment'=>'33333333-3333-4333-8333-333333333333','uuid_factura'=>'44444444-4444-4444-8444-444444444444',
    'line_id'=>5,'confirmed_charge_cents'=>4000,'original_lot_cents'=>4000,'original_idpag'=>101,
    'receipt_reference'=>'REF1','uuid_operation'=>'55555555-5555-4555-8555-555555555555',
    'certificate_fingerprint'=>str_repeat('b',64),'coverage_fingerprint'=>str_repeat('c',64)];
$s=$base+['lot_uuid'=>$x,'root_movement_uuid'=>$x,'remaining_cents'=>4000];
$t=['lot_uuid'=>$y,'root_movement_uuid'=>$y,'remaining_cents'=>2000,'confirmed_charge_cents'=>2000,
    'original_lot_cents'=>2000,'receipt_reference'=>'REF2']+$base;
$a=['origin'=>11,'baseline'=>[11=>['idpag'=>101,'before_cents'=>6000]],'academic'=>['source_state'=>'1'],
    'amounts'=>['paid'=>6000],'parts'=>[$x=>4000,$y=>500],'reserve_parts'=>[$y=>1500],
    'roots'=>[$x=>$x,$y=>$y],'commercial_protection'=>['enrollment_id'=>11,'idpag'=>101,'state'=>'1',
        'approved'=>true,'evidence_ref'=>'commercial-abc','protected_cents'=>6000,'basis'=>'VERIFIED_ACTIVE_OBLIGATION'],
    'receipt_scope_sha256'=>[$x=>Evidence::fingerprint($s),$y=>Evidence::fingerprint($t)]];
$n=0;
$check=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(Closure $f)use($check):void{
    try{$f();}catch(DomainException){$check(true);return;}throw new RuntimeException('Unsafe scope accepted');
};
Evidence::assertEnvelope($a,6000);++$n;
$check(Evidence::approvesReceipt($a,$s)&&Evidence::approvesReceipt($a,$t));
$check(Evidence::approvesReceipt($a,array_reverse($t,true)));
foreach (['owner_key'=>str_repeat('d',64),'current_idpag'=>102,'remaining_cents'=>1999,
    'certificate_fingerprint'=>str_repeat('e',64),'receipt_reference'=>'REF3','verified'=>false] as $k=>$v)
    $check(!Evidence::approvesReceipt($a,[$k=>$v]+$t));
$check(!Evidence::approvesReceipt(['roots'=>[$x=>$x,$y=>$x]]+$a,$t));
$reject(fn()=>Evidence::assertEnvelope($a,5999));
foreach (['receipt_scope_sha256'=>[$x=>Evidence::fingerprint($s)],'reserve_parts'=>[$y=>1499],
    'commercial_protection'=>[],'parts'=>[]] as $k=>$v) $reject(fn()=>Evidence::assertEnvelope([$k=>$v]+$a,6000));
echo "PASS $n canonical signed evidence binding assertions\n";
