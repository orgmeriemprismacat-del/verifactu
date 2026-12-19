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
echo "V3 refund projection OK\n";
