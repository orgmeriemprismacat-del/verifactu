<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\TransitionalMassCancellationFundPlan as Plan;

require dirname(__DIR__).'/src/autoload.php';

$edition='2026|12|CURS';
$event='11111111-1111-4111-8111-111111111111';
$id='22222222-2222-4222-8222-222222222222';
$one='33333333-3333-4333-8333-333333333333';
$two='44444444-4444-4444-8444-444444444444';
$display=['origin'=>'Anul·lació de curs','cancelled_edition'=>$edition,'enrollment_ids'=>[12],
    'student'=>'private','dni'=>'private'];
$row=['case_id'=>$id,'origin_key'=>hash('sha256',Plan::originKey($edition,12,$event),true),
    'version'=>'3','state'=>'DECISION_REQUIRED','requested_cents'=>'5000','reserved_cents'=>'5000',
    'authorized_cents'=>'0','confirmed_cents'=>'0','display_json'=>json_encode($display,JSON_THROW_ON_ERROR)];
$lots=[['enrollment_id'=>'12','lot_uuid'=>$two,'reserved_cents'=>'2000'],
    ['enrollment_id'=>12,'lot_uuid'=>$one,'reserved_cents'=>3000]];
$expected=['case'=>['case_id'=>$id,'origin_key'=>$row['origin_key'],'enrollment_id'=>12,'version'=>3,
    'state'=>'DECISION_REQUIRED','requested_cents'=>5000,'authorized_cents'=>0,'confirmed_cents'=>0,'reserved_cents'=>5000],
    'own'=>[$one=>3000,$two=>2000]];
$read=static fn(array $r,array $l,int $v=3)=>Cases::courseCancellationHandoff($r,$l,$edition,12,$event,$v);
$count=0;
foreach ([$row,['display_json'=>json_encode($display+['resolution'=>'CHANGE_PENDING'],JSON_THROW_ON_ERROR)]+$row] as $r) {
    if ($read($r,$lots)!==$expected) throw new RuntimeException('Handoff changed or leaked display data');
    ++$count;
}
foreach ([0,25] as $discount) {
    $explicit=['display_json'=>json_encode($display+['resolution'=>'CHANGE_PENDING',
        'change_discount_percent'=>$discount],JSON_THROW_ON_ERROR)]+$row;
    if ($read($explicit,$lots)!==($expected+['change_discount_percent'=>$discount])
        || Cases::pendingChangeDiscount(['discount_percent'=>$discount,'schema'=>'FAC044_CHANGE_OPTION_V1'])!==$discount)
        throw new RuntimeException('Pending change option not preserved exactly');
    ++$count;
}
foreach ([null,'25',25.0,1,-1,50,false,true,[]] as $invalid) {
    try { Cases::pendingChangeAllocation($invalid); }
    catch (DomainException) { ++$count; continue; }
    throw new RuntimeException('Invalid pending change option accepted');
}
foreach ([['schema'=>'other','discount_percent'=>25],
    ['schema'=>'FAC044_CHANGE_OPTION_V1','discount_percent'=>25,'destination'=>13],
    ['schema'=>'FAC044_CHANGE_OPTION_V1','discount_percent'=>'25']] as $invalid) {
    try { Cases::pendingChangeDiscount($invalid); }
    catch (DomainException) { ++$count; continue; }
    throw new RuntimeException('Invalid pending change event accepted');
}
foreach ([
    [['display_json'=>json_encode($display+['change_discount_percent'=>25])]+$row,$lots,3],
    [['display_json'=>json_encode($display+['resolution'=>'CHANGE_PENDING','change_discount_percent'=>'25'])]+$row,$lots,3],
    [['origin_key'=>str_repeat('x',32)]+$row,$lots,3],
    [$row,$lots,2],
    [['version'=>'03']+$row,$lots,3],
    [['state'=>'AUTHORIZED']+$row,$lots,3],
    [['state'=>'FISCAL_REVIEW']+$row,[],3],
    [['authorized_cents'=>1]+$row,$lots,3],
    [['confirmed_cents'=>1]+$row,$lots,3],
    [['reserved_cents'=>4000]+$row,$lots,3],
    [['requested_cents'=>6000]+$row,$lots,3],
    [['display_json'=>json_encode(['origin'=>'Baixa']+$display)]+$row,$lots,3],
    [['display_json'=>json_encode(['cancelled_edition'=>'other']+$display)]+$row,$lots,3],
    [['display_json'=>json_encode(['enrollment_ids'=>[12,13]]+$display)]+$row,$lots,3],
    [['display_json'=>json_encode(['resolution'=>'RETAINED']+$display)]+$row,$lots,3],
    [$row,[['enrollment_id'=>13]+$lots[0],$lots[1]],3],
    [$row,[$lots[0],['lot_uuid'=>$two]+$lots[1]],3],
    [$row,[['reserved_cents'=>0]+$lots[0],$lots[1]],3],
    [$row,[['reserved_cents'=>'02000']+$lots[0],$lots[1]],3],
    [$row,[['reserved_cents'=>2001]+$lots[0],$lots[1]],3],
    [$row,[$lots[0]],3],
    [$row,[],3],
] as [$r,$l,$v]) {
    try { $read($r,$l,$v); }
    catch (DomainException) { ++$count; continue; }
    throw new RuntimeException('Invalid cancellation handoff accepted');
}
// New FAC044-only transfer receiver may handle the exact remainder of a
// fully settled refund. The original owner handoff remains incompatible;
// actual locked receiver additionally requires the original UC028 ACK.
$residual=array_replace($row,['requested_cents'=>'10000','authorized_cents'=>'3500','confirmed_cents'=>'3500',
    'reserved_cents'=>'6500','display_json'=>json_encode($display+['resolution'=>'CHANGE_PENDING','change_discount_percent'=>25])]);
$residualLots=[['enrollment_id'=>12,'lot_uuid'=>$one,'reserved_cents'=>0],
    ['enrollment_id'=>12,'lot_uuid'=>$two,'reserved_cents'=>6500]];
$r=Cases::courseCancellationHandoff($residual,$residualLots,$edition,12,$event,3,true);
if ($r['own']!==[$two=>6500] || $r['case']['confirmed_cents']!==3500 || $r['change_discount_percent']!==25)
    throw new RuntimeException('Settled remainder handoff changed');
++$count;
foreach ([fn()=>$read($residual,$residualLots),
    fn()=>Cases::courseCancellationHandoff(array_replace($residual,['authorized_cents'=>'3501']),$residualLots,$edition,12,$event,3,true),
    fn()=>Cases::courseCancellationHandoff($residual,[['enrollment_id'=>12,'lot_uuid'=>$one,'reserved_cents'=>1],$residualLots[1]],$edition,12,$event,3,true)] as $invalid) {
    try {$invalid();} catch (DomainException) {++$count;continue;}
    throw new RuntimeException('Inexact residual transfer accepted');
}
echo "PASS FAC044 cancellation handoff: $count checks\n";
