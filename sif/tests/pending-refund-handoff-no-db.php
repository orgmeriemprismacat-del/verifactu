<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/autoload.php';

foreach ([['NO_PAYMENT',0,0,null],['KEEP',10000,0,null],['REVIEW',10000,0,true],
          ['REFUND_TOTAL',10000,10000,false],['REFUND_PARTIAL',10000,3500,false]] as [$key,$amount,$requested,$expected]) {
    if (Cases::cancellationDecision($key,$amount,$requested)!==$expected) throw new RuntimeException($key);
}
foreach ([['KEEP',1],['REFUND_PARTIAL',0],['REFUND_PARTIAL',10000],['REFUND_TOTAL',5000],
          ['REVIEW',3500],['NO_PAYMENT',0],['UNKNOWN',0]] as [$key,$requested]) {
    try { Cases::cancellationDecision($key,10000,$requested); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Invalid decision accepted');
}
$cmd=['digest'=>str_repeat('a',64),'method'=>'REDSYS','cents'=>3500,'reference'=>'R1','date'=>'2026-12-10'];
$proof=['source_evidence_sha256'=>$cmd['digest'],'method'=>'REDSYS','amount'=>'35.00','reference'=>'R1',
    'settled_at'=>'2026-12-10 10:00:00'];
Cases::verifyReceiptFields($proof,$cmd);
foreach (['method'=>'TRANSFERENCIA','digest'=>str_repeat('b',64),'cents'=>3499,'reference'=>'R2','date'=>'2026-12-09'] as $field=>$value) {
    try { Cases::verifyReceiptFields($proof,[$field=>$value]+$cmd); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Mismatched receipt accepted');
}
echo "PASS FAC044 cancellation and proof bindings\n";
// UC028 immutable handoff: only non-economic intervening events are allowed.
$lot='cae00002-1234-4234-8234-012345678901';
$other='cae00003-1234-4234-8234-012345678901';
$handoff=['reservation_version'=>4,'reserved_selection'=>[123=>[$lot=>2000,$other=>1500]],
    'plan'=>['refund_cents'=>3500,'enrollments'=>[['enrollment_id'=>123,'refund_cents'=>3500]]]];
$events=[['version'=>'5','action_name'=>'note'],['version'=>6,'action_name'=>'start']];
foreach ([[4,[]],[6,$events]] as [$version,$history]) {
    if (Cases::settlementSelection($handoff,$version,$history)!==$handoff['reserved_selection'])
        throw new RuntimeException('Unexpected settlement selection');
}
$bad=[
    [$handoff,3,[]],
    [$handoff,6,[$events[1]]],
    [$handoff,6,[['version'=>6,'action_name'=>'note'],$events[1]]],
    [$handoff,5,[['version'=>5,'action_name'=>'split']]],
    [$handoff,5,[['version'=>5,'action_name'=>'authorize_partial']]],
    [$handoff,5,[['version'=>5,'action_name'=>'PARTIAL']]],
    [['reserved_selection'=>[124=>[$lot=>3500]]]+$handoff,4,[]],
    [['reserved_selection'=>[123=>[$lot=>3499]]]+$handoff,4,[]],
    [['reserved_selection'=>[123=>[$lot=>3501,$other=>-1]]]+$handoff,4,[]],
    [['reserved_selection'=>[123=>[$lot=>'3500']]]+$handoff,4,[]],
    [['plan'=>['refund_cents'=>3501,'enrollments'=>$handoff['plan']['enrollments']]]+$handoff,4,[]],
];
foreach ($bad as [$proof,$version,$history]) {
    try { Cases::settlementSelection($proof,$version,$history); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Invalid settlement handoff accepted');
}
echo "PASS FAC044 immutable settlement handoff\n";


// Replay only the original approval, including after a full settlement or later partial.
$open=['version'=>'4','state'=>'AUTHORIZED','authorized_cents'=>'3500','confirmed_cents'=>'0','reserved_cents'=>'10000'];
Cases::assertOpenReceiptContext($open,['version'=>4,'cents'=>3500]);
foreach ([['version'=>3,'cents'=>3500],['version'=>4,'cents'=>3501],['version'=>4,'cents'=>0]] as $command) {
    try { Cases::assertOpenReceiptContext($open,$command); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Stale or excessive new receipt accepted');
}
foreach ([['action'=>'link_receipt','version'=>5],['action'=>'confirm_registration','version'=>4]] as $command) {
    Cases::assertReceiptReplayVersion($command,8,6,4);
}
foreach ([
    [['action'=>'review_receipt','version'=>5],8,6,4],
    [['action'=>'link_receipt','version'=>4],8,6,4],
    [['action'=>'link_receipt','version'=>6],8,6,4],
    [['action'=>'confirm_registration','version'=>5],8,6,4],
    [['action'=>'confirm_registration','version'=>4],5,6,4],
    [['action'=>'confirm_registration','version'=>4],8,4,4],
    [['action'=>'confirm_registration','version'=>4],8,6,null],
] as [$command,$current,$settled,$frozen]) {
    try { Cases::assertReceiptReplayVersion($command,$current,$settled,$frozen); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Invalid receipt replay accepted');
}
$command=['case_id'=>'cae00001-1234-4234-8234-012345678901','registration'=>str_repeat('c',64),
    'preview_hash'=>str_repeat('d',64),'version'=>4];
$completed=['state'=>'COMPLETED','case_id'=>$command['registration'],'actor_id'=>'operator',
    'input'=>['decision_ref'=>'FAC044:'.$command['case_id'],'reason_code'=>'FAC044_VERIFIED_RETURN'],
    'preview_hash'=>$command['preview_hash'],'reservation_proof'=>['version'=>4]];
$bridge=\Prisma\Sif\Service\PendingRefundRegistration::class;
$bridge::assertCompletedConfirmation($completed,$command,'operator');
foreach ([
    ['state'=>'PREVIEWED'],['case_id'=>str_repeat('e',64)],['actor_id'=>'other'],
    ['input'=>['decision_ref'=>'FAC044:other','reason_code'=>'FAC044_VERIFIED_RETURN']],
    ['input'=>['decision_ref'=>'FAC044:'.$command['case_id'],'reason_code'=>'other']],
    ['preview_hash'=>str_repeat('e',64)],['reservation_proof'=>['version'=>5]],
    ['reservation_proof'=>[]],
] as $change) {
    try { $bridge::assertCompletedConfirmation($change+$completed,$command,'operator'); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Wrong original approval accepted');
}
echo "PASS FAC044 receipt replay bindings\n";
