<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/autoload.php';

$one='11111111-1111-4111-8111-111111111111';
$two='22222222-2222-4222-8222-222222222222';
$old=['origin'=>'Baixa','enrollment_ids'=>[42],'course_code'=>'CURS42',
    'charges'=>[['reference'=>'R1','cents'=>5000,'owner'=>'fixture']],
    'invoices'=>[['number'=>'F1','cents'=>5000,'type'=>'F1']],
    'net_coverage_cents'=>5000];
$display=array_replace($old,['origin'=>'Anul·lació de curs','fiscal_status'=>'NOT_REQUIRED',
    'charges'=>[['owner'=>'fixture','cents'=>5000,'reference'=>'R1']]]);
$row=['display_json'=>json_encode($old,JSON_THROW_ON_ERROR),'state'=>'AUTHORIZED','version'=>'3',
    'requested_cents'=>'5000','authorized_cents'=>'5000','confirmed_cents'=>'0','reserved_cents'=>'5000'];
$parts=[$two=>['enrollment_id'=>42,'cents'=>2000],$one=>['enrollment_id'=>42,'cents'=>3000]];
$lots=[['enrollment_id'=>'42','lot_uuid'=>$one,'reserved_cents'=>'3000'],
    ['enrollment_id'=>42,'lot_uuid'=>$two,'reserved_cents'=>2000]];
$run=static fn(array $r,array $l,array $p,array $d,int $v=3,int $amount=5000)=>
    Cases::validateCancellationReuse($r,$l,42,$v,$amount,$p,$d);
$count=0;
foreach ([$row,array_replace($row,['state'=>'IN_PROGRESS']),
    array_replace($row,['state'=>'DECISION_REQUIRED','authorized_cents'=>'0'])] as $r) {
    if ($run($r,$lots,$parts,$display)!==[$one=>3000,$two=>2000])
        throw new RuntimeException('Exact reuse not accepted');
    ++$count;
}
foreach ([
    [$row,$lots,$parts,$display,2],
    [$row,$lots,$parts,$display,3,4000],
    [array_replace($row,['state'=>'PARTIAL','confirmed_cents'=>'1000','reserved_cents'=>'4000']),$lots,$parts,$display],
    [array_replace($row,['state'=>'REVIEW']),$lots,$parts,$display],
    [array_replace($row,['state'=>'COMPLETED','confirmed_cents'=>'5000','reserved_cents'=>'0']),$lots,$parts,$display],
    [array_replace($row,['authorized_cents'=>'3000']),$lots,$parts,$display],
    [array_replace($row,['version'=>'03']),$lots,$parts,$display],
    [array_replace($row,['display_json'=>json_encode(array_replace($old,['origin'=>'Canvi de curs']))]),$lots,$parts,$display],
    [array_replace($row,['display_json'=>json_encode(array_replace($old,['kept_at_origin_cents'=>1]))]),$lots,$parts,$display],
    [array_replace($row,['display_json'=>json_encode(array_replace($old,['enrollment_ids'=>[42,43]]))]),$lots,$parts,$display],
    [$row,$lots,$parts,array_replace($display,['fiscal_status'=>'PENDING_REVIEW'])],
    [$row,$lots,$parts,array_replace($display,['course_code'=>'OTHER'])],
    [$row,$lots,$parts,array_replace($display,['charges'=>[['reference'=>'R1','cents'=>5000,'owner'=>'other']]])],
    [$row,$lots,$parts,array_replace($display,['invoices'=>[]])],
    [$row,$lots,$parts,array_replace($display,['net_coverage_cents'=>0])],
    [$row,[array_replace($lots[0],['enrollment_id'=>43]),$lots[1]],$parts,$display],
    [$row,[$lots[0],$lots[0]],$parts,$display],
    [$row,[$lots[0]],$parts,$display],
    [$row,[array_replace($lots[0],['reserved_cents'=>'03000']),$lots[1]],$parts,$display],
    [$row,[array_replace($lots[0],['reserved_cents'=>2999]),$lots[1]],$parts,$display],
    [$row,$lots,array_replace($parts,[$one=>['enrollment_id'=>43,'cents'=>3000]]),$display],
    [$row,$lots,array_replace($parts,[$one=>['enrollment_id'=>42,'cents'=>2999]]),$display],
] as $args) {
    try { $run(...$args); }
    catch (DomainException) { ++$count; continue; }
    throw new RuntimeException('Unsafe reuse accepted at check '.$count);
}
echo "PASS FAC044 cancellation reuse scope: $count scenarios\n";
