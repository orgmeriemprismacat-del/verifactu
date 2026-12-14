<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\RefundRegistrationProjectionBaseline as B;
use Prisma\Sif\Exception\SifException;

$parts = [
    ['source_enrollment_id'=>29,'amount'=>'25.00','uuid_credit'=>null],
    ['source_enrollment_id'=>28,'amount'=>'20.00','uuid_credit'=>null],
    ['source_enrollment_id'=>28,'amount'=>'15.00','uuid_credit'=>null],
];
$rows = [29=>['before_cents'=>5000,'idpag'=>1029],28=>['idpag'=>1028,'before_cents'=>9000]];
$expected = [28=>['idpag'=>1028,'before_cents'=>9000],29=>['idpag'=>1029,'before_cents'=>5000]];
if (B::normalize($rows,$parts)!==$expected) throw new RuntimeException('Scope or canonical ordering changed');
if (B::normalize(json_decode(json_encode($rows,JSON_THROW_ON_ERROR),true,16,JSON_THROW_ON_ERROR),$parts)!==$expected)
    throw new RuntimeException('JSON roundtrip changed the baseline');
$reject = static function(array $r,array $p):void {
    try { B::normalize($r,$p); }
    catch (SifException $e) { if ($e->getCode()===409) return; throw $e; }
    throw new RuntimeException('Unexpected baseline acceptance');
};
$reject([], $parts);
$reject([28=>$rows[28]], $parts);
$reject($rows+[30=>['idpag'=>1030,'before_cents'=>100]],$parts);
$reject(array_replace($rows,[29=>['idpag'=>1028,'before_cents'=>5000]]),$parts);
$reject(array_replace($rows,[28=>['idpag'=>1028,'before_cents'=>3499]]),$parts);
$reject(array_replace($rows,[28=>['idpag'=>1028,'before_cents'=>'9000']]),$parts);
$reject(array_replace($rows,[28=>['idpag'=>0,'before_cents'=>9000]]),$parts);
$reject(array_replace($rows,[28=>['idpag'=>1028,'before_cents'=>9000,'after_cents'=>5500]]),$parts);
$bad=$parts;$bad[0]['uuid_credit']='credit';$reject($rows,$bad);
$bad=$parts;$bad[0]['amount']='0.00';$reject($rows,$bad);
$bad=$parts;$bad[0]['source_enrollment_id']='29';$reject($rows,$bad);
$exact=array_replace($rows,[28=>['idpag'=>1028,'before_cents'=>3500]]);
if (B::normalize($exact,$parts)[28]['before_cents']!==3500) throw new RuntimeException('Exact zero residual rejected');
echo "PASS UC028 baseline normalization (14 checks)\n";

 // Explicit combined-branch test; absence of #2182 is not a successful skip.
if (in_array('--shared', $argv ?? [], true)) {
    $projector = \Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection::class;
    if (!class_exists($projector)) throw new RuntimeException('Run --shared on a combined #2180/#2182 checkout');
    $case = str_repeat('a',64);
    $effects = [
        ['movement_uuid'=>'11111111-1111-4111-8111-111111111111','origin'=>28,'destination'=>null,'cents'=>3500],
        ['movement_uuid'=>'22222222-2222-4222-8222-222222222222','origin'=>29,'destination'=>null,'cents'=>2500],
    ];
    $p = $projector::plan('REFUND',$effects,B::normalize($rows,$parts),$case);
    if ($p['refund_case_id']!==$case || $p['rows']!==[
        ['enrollment_id'=>28,'idpag'=>1028,'before_cents'=>9000,'after_cents'=>5500],
        ['enrollment_id'=>29,'idpag'=>1029,'before_cents'=>5000,'after_cents'=>2500],
    ]) throw new RuntimeException('Shared projector scope or absolute targets differ');
    if ($projector::normalizeStored($p)!==$p) throw new RuntimeException('Projection manifest changed');
    if ($projector::disposition(9000,9000,5500)!=='APPLY'
        || $projector::disposition(5500,9000,5500)!=='ALREADY_APPLIED'
        || $projector::disposition(6000,9000,5500)!=='REVIEW')
        throw new RuntimeException('Shared replay contract changed');
    echo "PASS UC028/#1986 pure projection contract\n";
}
