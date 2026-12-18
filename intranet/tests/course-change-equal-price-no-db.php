<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/IntranetEqualPriceCourseChange.php';

$case = [
    'source'=>[
        'kind'=>'I','shared_idpag'=>false,'idpag_present'=>true,'gift_relation'=>false,'state'=>'0',
        'legacy_projection'=>['discount_type'=>'0','split'=>false],
        'original_context'=>['certificate_present'=>false,'legacy_debtor_alert'=>false],
    ],
    'commercial_preview'=>[
        'status'=>'ESTIMATE_ONLY','rule'=>'STANDARD','price_difference_cents'=>0,
        'target_price_cents'=>6000,'origin_price_cents'=>6000,'projected_difference_without_fee_cents'=>6000,
    ],
];
foreach ([0,1,2,3] as $kind) IntranetEqualPriceCourseChange::check($case, $kind);
foreach ([
    [[],4],
    [['source'=>['state'=>'C']],1],
    [['source'=>['shared_idpag'=>true]],1],
    [['source'=>['gift_relation'=>true]],1],
    [['source'=>['kind'=>'P']],1],
    [['source'=>['original_context'=>['certificate_present'=>true]]],1],
    [['source'=>['original_context'=>['legacy_debtor_alert'=>true]]],1],
    [['source'=>['legacy_projection'=>['split'=>true]]],1],
    [['commercial_preview'=>['price_difference_cents'=>1]],1],
    [['commercial_preview'=>['projected_difference_without_fee_cents'=>0]],1],
    [['commercial_preview'=>['projected_difference_without_fee_cents'=>5999]],1],
    [['commercial_preview'=>['rule'=>'HISTORICAL_PROMOTION_MATCH']],1],
] as [$override,$kind]) {
    try {
        IntranetEqualPriceCourseChange::check(array_replace_recursive($case,$override), $kind);
    } catch (RuntimeException $error) {
        if ($error->getCode() === 409) continue;
        throw $error;
    }
    throw new RuntimeException('Unexpected acceptance');
}
$row = ['ANY'=>2027,'CURS'=>'ABC','MES'=>'04','Grup'=>'B','usuari'=>'fixture','PERENNE'=>'0'];
foreach ([['0','0',[]],['1','0',['2027ABC04B']],['1','1',['2027ABC04B','ABC']]] as [$state,$open,$expected]) {
    $row['state'] = $state;
    $row['PERENNE'] = $open;
    if (IntranetCourseChangeMoodle::classrooms($row) !== $expected) throw new RuntimeException('Moodle mismatch');
}
