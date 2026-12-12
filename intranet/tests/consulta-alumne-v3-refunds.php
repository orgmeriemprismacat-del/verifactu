<?php
declare(strict_types=1);

require_once __DIR__.'/../app/IntranetEnrollmentRefundSummary.php';

$case = ['dni'=>'TEST', 'enrollment_ids'=>[42], 'reference'=>'DEV-1', 'state'=>'AUTHORIZED',
    'reserved_cents'=>1000, 'history'=>['PRIVATE'], 'student'=>'PRIVATE'];
$rows = IntranetEnrollmentRefundSummary::project([
    $case,
    ['dni'=>'OTHER'] + $case,
    ['enrollment_ids'=>[50]] + $case,
    ['enrollment_ids'=>[42,50], 'state'=>'REVIEW'] + $case,
    ['state'=>'COMPLETED', 'reserved_cents'=>0] + $case,
], [42=>true], 'TEST');
if (count($rows)!==3 || $rows[0]!==['case_id'=>null,'id'=>42,'reference'=>'DEV-1','label'=>'Pendent de retornar',
        'open'=>true,'reserved'=>1000] || $rows[1]['reserved']!==null || !$rows[1]['open']
    || $rows[2]['open'] || str_contains(json_encode($rows, JSON_THROW_ON_ERROR),'PRIVATE')) {
    throw new RuntimeException('Scope or shared reservation error');
}
foreach ([['enrollment_ids'=>['42']], ['reserved_cents'=>-1], ['state'=>'NEW']] as $invalid) {
    try {
        IntranetEnrollmentRefundSummary::project([$invalid + $case], [42=>true], 'TEST');
        throw new RuntimeException('Malformed case accepted');
    } catch (UnexpectedValueException) {}
}
echo "V3 refund projection OK\n";
