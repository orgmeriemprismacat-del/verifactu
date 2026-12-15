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
    ['state'=>'COMPLETED', 'confirmed_cents'=>1000, 'reserved_cents'=>0] + $case,
], [42=>true], 'TEST');
if (count($rows)!==3 || $rows[0]!==['case_id'=>null,'id'=>42,'reference'=>'DEV-1','label'=>'Pendent de retornar',
        'open'=>true,'requested'=>1000,'pending_decision'=>null,'pending_return'=>1000,'reserved'=>1000,'authorized'=>1000,'confirmed'=>0] || $rows[1]['reserved']!==null || !$rows[1]['open']
    || $rows[1]['requested']!==null || $rows[1]['pending_decision']!==null || $rows[1]['pending_return']!==null || $rows[1]['authorized']!==null || $rows[1]['confirmed']!==null || $rows[2]['confirmed']!==1000 || $rows[2]['open'] || str_contains(json_encode($rows, JSON_THROW_ON_ERROR),'PRIVATE')) {
    throw new RuntimeException('Scope or shared reservation error');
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
foreach ([['confirmed_cents'=>1001],['authorized_cents'=>'10'],['enrollment_ids'=>['42']], ['reserved_cents'=>-1], ['state'=>'NEW']] as $invalid) {
    try {
        IntranetEnrollmentRefundSummary::project([$invalid + $case], [42=>true], 'TEST');
        throw new RuntimeException('Malformed case accepted');
    } catch (UnexpectedValueException) {}
}
echo "V3 refund projection OK\n";
