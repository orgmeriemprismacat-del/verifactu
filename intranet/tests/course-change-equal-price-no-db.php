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
foreach ([0,1,2,3] as $kind) {
    foreach ([4000,6000,8000] as $price) {
        IntranetEqualPriceCourseChange::check(array_replace_recursive($case,['commercial_preview'=>[
            'target_price_cents'=>$price,'price_difference_cents'=>$price-6000,
            'projected_difference_without_fee_cents'=>$price]]),$kind);
    }
}
$input=['source_course'=>'A','target_course'=>'B','original_amount'=>'60.00','proposed_target_amount'=>'80.00'];
$proof=['_http_status'=>200,'ok'=>true,'can_confirm'=>true,'source_enrollment_id'=>7,
    'source_course'=>'A','target_course'=>'B','invoice_resolution'=>'NONE',
    'invoices'=>[],'invoice_before_payment'=>[],'source_funds'=>['ledger_available'=>'0.00','confirmed'=>true,'provenance'=>'NO_FUNDS_REQUIRED'],
    'successive_change'=>['is_successive'=>false],
    'impact'=>['original_amount'=>'60.00','effective_target_amount'=>'80.00','target_total'=>'80.00',
        'amount_due'=>'80.00','management_fee'=>'0.00','paid_amount'=>'0.00','funds_to_reallocate'=>'0.00',
        'fiscal_decision'=>'NONE','fiscal_action'=>'NONE','invoice_issued'=>false]];
IntranetEqualPriceCourseChange::verifySif($proof,7,$input);
foreach ([
    ['can_confirm'=>false],['source_course'=>'WRONG'],['invoices'=>[['number'=>'F1']]],
    ['impact'=>['effective_target_amount'=>'60.00']],['impact'=>['paid_amount'=>'0.01']],
    ['impact'=>['fiscal_decision'=>'RECTIFY_DIFFERENCE']],['impact'=>['funds_to_reallocate'=>'0.01']],
    ['source_funds'=>['confirmed'=>false]],['successive_change'=>['is_successive'=>true]],
] as $patch) {
    try { IntranetEqualPriceCourseChange::verifySif(array_replace_recursive($proof,$patch),7,$input); }
    catch (RuntimeException $error) { if ($error->getCode()===409) continue; throw $error; }
    throw new RuntimeException('Unexpected SIF acceptance');
}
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
