<?php
declare(strict_types=1);

require_once __DIR__.'/../app/IntranetEnrollmentRefundSummary.php';

$case = ['dni'=>'TEST', 'enrollment_ids'=>[42], 'reference'=>'DEV-1', 'state'=>'AUTHORIZED',
    'requested_cents'=>1000, 'authorized_cents'=>1000, 'confirmed_cents'=>0, 'reserved_cents'=>1000, 'history'=>['PRIVATE'], 'student'=>'PRIVATE'];
$rows = IntranetEnrollmentRefundSummary::project([
    $case,
    ['dni'=>'OTHER'] + $case,
    ['enrollment_ids'=>[50]] + $case,
    ['enrollment_ids'=>[42,50], 'state'=>'REVIEW'] + $case,
    ['state'=>'COMPLETED', 'projection_status'=>'ACKNOWLEDGED', 'confirmed_cents'=>1000, 'reserved_cents'=>0] + $case,
], [42=>true], 'TEST');
if (count($rows)!==3 || $rows[0]!==['case_id'=>null,'id'=>42,'reference'=>'DEV-1','label'=>'Pendent de retornar',
        'open'=>true,'requested'=>1000,'pending_decision'=>null,'pending_return'=>1000,'reserved'=>1000,'authorized'=>1000,'confirmed'=>0] || $rows[1]['reserved']!==null || !$rows[1]['open']
    || $rows[1]['requested']!==null || $rows[1]['pending_decision']!==null || $rows[1]['pending_return']!==null || $rows[1]['authorized']!==null || $rows[1]['confirmed']!==null || $rows[2]['confirmed']!==1000 || $rows[2]['open'] || str_contains(json_encode($rows, JSON_THROW_ON_ERROR),'PRIVATE')) {
    throw new RuntimeException('Scope or shared reservation error');
}
foreach ([null,'PENDING','REVIEW','UNKNOWN'] as $status) {
    $completed=IntranetEnrollmentRefundSummary::project([['state'=>'COMPLETED','confirmed_cents'=>1000,
        'reserved_cents'=>0,'projection_status'=>$status]+$case],[42=>true],'TEST')[0];
    if (!$completed['open'] || $completed['pending_return']!==0 || $completed['reserved']!==0
        || !str_contains($completed['label'],'Retorn registrat')) throw new RuntimeException('Premature operational closure');
}
$split=IntranetEnrollmentRefundSummary::project([['requested_cents'=>2000,'decision_lots'=>['PRIVATE']]+$case],[42=>true],'TEST');
if ($split[0]['label']!=='Retorn parcial autoritzat' || isset($split[0]['decision_lots'])) {
    throw new RuntimeException('Partial authorization projection');
}
$decision=IntranetEnrollmentRefundSummary::project([['state'=>'DECISION_REQUIRED','authorized_cents'=>0]+$case],[42=>true],'TEST')[0];
if ($decision['pending_decision']!==1000 || $decision['pending_return']!==0 || $decision['confirmed']!==0) {
    throw new RuntimeException('Reservation is not a return authorization');
}
$partial=IntranetEnrollmentRefundSummary::project([['state'=>'PARTIAL','confirmed_cents'=>400,'reserved_cents'=>600]+$case],[42=>true],'TEST')[0];
if ($partial['pending_return']!==600 || $partial['pending_decision']!==null || $partial['confirmed']!==400) {
    throw new RuntimeException('Partial return projection');
}
$mixed=IntranetEnrollmentRefundSummary::project([['authorized_cents'=>350]+$case],[42=>true],'TEST')[0];
if ($mixed['pending_return']!==350 || $mixed['pending_decision']!==650 || $mixed['reserved']!==1000)
    throw new RuntimeException('Partial authorization released undecided money');
$reopened=IntranetEnrollmentRefundSummary::project([['state'=>'DECISION_REQUIRED','authorized_cents'=>350,
    'confirmed_cents'=>350,'reserved_cents'=>650]+$case],[42=>true],'TEST')[0];
if (!$reopened['open'] || $reopened['pending_decision']!==650 || $reopened['pending_return']!==0 || $reopened['confirmed']!==350)
    throw new RuntimeException('Remaining decision lost after settlement');
$fiscal=IntranetEnrollmentRefundSummary::project([['state'=>'FISCAL_REVIEW','requested_cents'=>0,
    'authorized_cents'=>0,'confirmed_cents'=>0,'reserved_cents'=>0]+$case],[42=>true],'TEST')[0];
if (!$fiscal['open'] || $fiscal['label']!=='Revisió fiscal pendent' || $fiscal['pending_return']!==0
    || $fiscal['pending_decision']!==null) throw new RuntimeException('Fiscal-only case lost');
$review=IntranetEnrollmentRefundSummary::project([['state'=>'REVIEW','authorized_cents'=>400,
    'confirmed_cents'=>100,'reserved_cents'=>900]+$case],[42=>true],'TEST')[0];
if ($review['pending_decision']!==600 || $review['pending_return']!==300) throw new RuntimeException('Mixed review duplicates funds');
$requested=IntranetEnrollmentRefundSummary::project([['state'=>'REQUESTED','authorized_cents'=>0,
    'reserved_cents'=>0]+$case],[42=>true],'TEST')[0];
if ($requested['pending_decision']!==1000 || $requested['pending_return']!==0) throw new RuntimeException('Unapproved request treated as refund');
foreach ([['confirmed_cents'=>1001],['authorized_cents'=>'10'],['enrollment_ids'=>['42']], ['reserved_cents'=>-1], ['state'=>'NEW']] as $invalid) {
    try {
        IntranetEnrollmentRefundSummary::project([$invalid + $case], [42=>true], 'TEST');
        throw new RuntimeException('Malformed case accepted');
    } catch (UnexpectedValueException) {}
}
// Original 100 EUR, 35 actually returned and acknowledged, 65 transferred.
// ACK is a prerequisite for terminal closure, not itself the close action.
$transfer=['state'=>'REVIEW','requested_cents'=>10000,'authorized_cents'=>3500,'confirmed_cents'=>3500,
    'reserved_cents'=>0,'projection_status'=>'ACKNOWLEDGED','transfer_projection_status'=>'PENDING',
    'transfer_resolution'=>'TRANSFER_PROJECTION_PENDING','transferred_cents'=>6500]+$case;
$show=static fn(array $r):array=>IntranetEnrollmentRefundSummary::project([$r],[42=>true],'TEST')[0];
$r=$show($transfer);
if (!$r['open'] || $r['confirmed']!==3500 || $r['transferred']!==6500 || $r['pending_return']!==0
    || $r['pending_decision']!==null || !str_contains($r['label'],'65,00 € registrat'))
    throw new RuntimeException('Pending transfer wrongly shown as bank refund');
$ack=array_replace($transfer,['transfer_projection_status'=>'ACKNOWLEDGED']);
if (!$show($ack)['open'] || !str_contains($show($ack)['label'],'Pendent de tancar'))
    throw new RuntimeException('Transfer ACK closed case prematurely');
$complete=array_replace($ack,['state'=>'COMPLETED','transfer_resolution'=>'TRANSFERRED']);
if ($show($complete)['open'] || $show($complete)['confirmed']!==3500
    || !str_contains($show($complete)['label'],'Retorn parcial conciliat'))
    throw new RuntimeException('Closed 35 + 65 mislabelled');
$zero=array_replace($complete,['state'=>'CANCELLED','requested_cents'=>6500,'confirmed_cents'=>0,
    'authorized_cents'=>0,'projection_status'=>null]);
if ($show($zero)['open'] || $show($zero)['confirmed']!==0 || !str_contains($show($zero)['label'],'Tancat sense retorn'))
    throw new RuntimeException('No-bank-return disposition mislabelled');
foreach ([
    ['transfer_projection_status'=>'REVIEW'], ['transfer_projection_status'=>'PENDING'],
    ['projection_status'=>'REVIEW'], ['transferred_cents'=>10000], ['reserved_cents'=>6500],
    ['transfer_resolution'=>null], ['enrollment_ids'=>[42,50]], ['state'=>'CANCELLED'],
] as $patch) {
    if (!$show(array_replace($complete,$patch))['open'])
        throw new RuntimeException('Invalid or non-ACK transfer shown as closed');
}
if ($show(array_replace($complete,['transferred_cents'=>10000]))['transferred']!==null)
    throw new RuntimeException('Invalid transferred amount shown');
$pending=['case_id'=>'11111111-1111-4111-8111-111111111111','state'=>'DECISION_REQUIRED',
    'origin'=>'Anul·lació de curs','resolution'=>'CHANGE_PENDING','decide'=>true,'change_discount_percent'=>25,
    'authorized_cents'=>0,'confirmed_cents'=>0,'history'=>[['action'=>'change_pending','event'=>'Canvi pendent · Oferta acordada']]]+$case;
$detail=static fn(array $r):array=>IntranetEnrollmentRefundSummary::project([$r],[42=>true],'TEST',true)[0];
if (isset($show($pending)['pending_change']) || $detail($pending)['pending_change']!==[
    'case_id'=>$pending['case_id'],'reference'=>'DEV-1','reserved_cents'=>1000,'discount_percent'=>25,
    'decision'=>'Canvi pendent · Oferta acordada'
]) throw new RuntimeException('Pending case detail not scoped');
foreach ([['decide'=>false],['resolution'=>'DECISION_PENDING'],['origin'=>'Baixa'],['change_discount_percent'=>null],
    ['enrollment_ids'=>[42,50]],['reserved_cents'=>0],['confirmed_cents'=>200,'authorized_cents'=>200,
    'reserved_cents'=>800,'projection_status'=>'PENDING']] as $patch) {
    if (isset($detail(array_replace($pending,$patch))['pending_change'])) throw new RuntimeException('Unsafe pending case detail');
}
echo "V3 refund projection OK\n";
