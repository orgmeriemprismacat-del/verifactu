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
