<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetCourseChangeProgress.php';
$pay=['source_ok'=>1,'source_state'=>'1','target_ok'=>null,'phase'=>'PAY_PENDING','source_id'=>7,'target_id'=>null];
$moodle=['target_ok'=>1,'target_id'=>9,'source_state'=>'C','phase'=>'MOODLE_PENDING']+$pay;
$done=['phase'=>'COMPLETE']+$moodle;
foreach ([
    [[],7,null],[[$pay],7,'PAY_PENDING'],[[$moodle],7,'MOODLE_PENDING'],[[$moodle],9,'MOODLE_PENDING'],
    [[$done],7,'COMPLETE'],[[$moodle,$pay],7,'REVIEW'],[[['source_ok'=>0]+$pay],7,'REVIEW'],
    [[['target_ok'=>0]+$done],7,'REVIEW'],[[['target_id'=>7]+$moodle],7,'REVIEW'],
    [[['phase'=>'UNKNOWN']+$done],7,'REVIEW'],[[['target_id'=>9]+$pay],7,'REVIEW']
] as [$rows,$id,$expected]) {
    if (IntranetCourseChangeProgress::classify($rows,$id)!==$expected) throw new RuntimeException('Unexpected phase');
}
foreach ([
    [[],null],[[['phase'=>'COMPLETE']],'CANCELLED'],[[['phase'=>'BLOCKING_PAY']],'CANCELLATION'],
    [[['phase'=>'MOODLE_REVIEW']],'CANCELLATION'],[[['phase'=>'UNKNOWN']],'CANCELLATION'],
    [[[],[]],'REVIEW'],[[[]],'REVIEW']
] as [$rows,$expected]) {
    if (IntranetCourseChangeProgress::cancellationStatus($rows)!==$expected) throw new RuntimeException('Unexpected cancellation');
}
