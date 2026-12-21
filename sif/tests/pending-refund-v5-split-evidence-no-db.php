<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/Domain/PendingRefundCasePolicy.php';
require dirname(__DIR__).'/src/Service/PendingRefundCases.php';

function check(bool $ok):void { if (!$ok) throw new LogicException('Unexpected V5 split evidence'); }
function reject(callable $fn):void {
    try { $fn(); } catch (DomainException) { return; }
    throw new RuntimeException('Unsafe split accepted');
}
$one='11111111-1111-4111-8111-111111111111';
$two='22222222-2222-4222-8222-222222222222';
$three='33333333-3333-4333-8333-333333333333';
$locked=[['enrollment_id'=>'42','lot_uuid'=>$one,'reserved_cents'=>'6000'],
    ['enrollment_id'=>42,'lot_uuid'=>$two,'reserved_cents'=>4000],
    ['enrollment_id'=>42,'lot_uuid'=>$three,'reserved_cents'=>5000]];
$selected=[6000,4000,0];
$proof=Cases::splitDecisionEvidence($locked,$selected,15000);
$count=0;
check($proof['authorized_cents']===10000 && $proof['retained_cents']===5000
    && $proof['lots'][2]['retained_cents']===5000);++$count;
check(Cases::splitReplaySelection($proof)===$selected);++$count;
check(Cases::splitReplaySelection($selected)===$selected);++$count;
$reordered=array_reverse($proof,true);
$reordered['lots']=array_map(static fn(array $r):array=>array_reverse($r,true),$proof['lots']);
check(Cases::splitReplaySelection($reordered)===$selected);++$count;
foreach ([
    [$locked,[6000,4001,0],15000],[$locked,[0,0,0],15000],
    [$locked,[6000,4000,5000],15000],[$locked,$selected,14999],
    [array_reverse($locked),$selected,15000],
    [[$locked[0],$locked[0],$locked[2]],$selected,17000],
    [$locked,[6000,4000],15000],[$locked,['6000',4000,0],15000]
] as $args) { reject(fn()=>Cases::splitDecisionEvidence(...$args));++$count; }
foreach (['schema'=>'OTHER','authorized_cents'=>9999,'retained_cents'=>4999,
    'requested_cents'=>'15000','selected'=>[6000,3999,0]] as $k=>$v) {
    reject(fn()=>Cases::splitReplaySelection(array_replace($proof,[$k=>$v])));++$count;
}
$bad=$proof;$bad['lots'][2]['retained_cents']=4999;
reject(fn()=>Cases::splitReplaySelection($bad));++$count;
$old=['origin'=>'Baixa','enrollment_ids'=>[42],'course_code'=>'CURS42','charges'=>[],'invoices'=>[]];
$display=array_replace($old,['origin'=>'Anul·lació de curs','fiscal_status'=>'NOT_REQUIRED']);
$row=['display_json'=>json_encode($old,JSON_THROW_ON_ERROR),'state'=>'PARTIAL','version'=>'4',
    'requested_cents'=>'15000','authorized_cents'=>'10000','confirmed_cents'=>'6000','reserved_cents'=>'4000'];
$parts=[$two=>['enrollment_id'=>42,'cents'=>4000]];
$consumed=[$one=>6000];
$remaining=[$locked[0],$locked[1],$locked[2]];
$remaining[0]['reserved_cents']=0;$remaining[2]['reserved_cents']=0;
$retained=Cases::validateReuseSplit($row,42,$proof,$parts,$consumed);
check($retained===[$three=>5000]);++$count;
check(Cases::validateCancellationReuse($row,$remaining,42,4,4000,$parts,$display,$consumed,5000,$retained)===[$two=>4000]);++$count;
reject(fn()=>Cases::validateReuseSplit($row,42,$selected,$parts,$consumed));++$count;
reject(fn()=>Cases::validateReuseSplit($row,43,$proof,$parts,$consumed));++$count;
reject(fn()=>Cases::validateReuseSplit($row,42,$proof,$parts,[$three=>6000]));++$count;
reject(fn()=>Cases::validateReuseSplit($row,42,$proof,[$three=>['cents'=>4000]],$consumed));++$count;
reject(fn()=>Cases::validateReuseSplit(array_replace($row,['authorized_cents'=>'10001']),42,$proof,$parts,$consumed));++$count;
reject(fn()=>Cases::validateCancellationReuse($row,$remaining,42,4,4000,$parts,$display,$consumed));++$count;
reject(fn()=>Cases::validateCancellationReuse($row,array_slice($remaining,0,2),42,4,4000,$parts,$display,$consumed,5000,$retained));++$count;
reject(fn()=>Cases::validateCancellationReuse($row,$remaining,42,4,4000,$parts,$display,$consumed,4999,$retained));++$count;
echo "PASS FAC044 V5 split evidence and reuse: $count scenarios\n";
