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
        $test=array_replace_recursive($case,['commercial_preview'=>[
            'target_price_cents'=>$price,'price_difference_cents'=>$price-6000,
            'projected_difference_without_fee_cents'=>$price]]);
        IntranetEqualPriceCourseChange::check($test,$kind);
    }
}
// A planned split with zero actual fractions is an unpaid obligation.
// Unknown or nonzero fraction history remains REVIEW before any effect.
foreach (['0',null] as $empty) {
    $planned=array_replace_recursive($case,['source'=>['legacy_projection'=>['split'=>true,'fraction'=>$empty]]]);
    IntranetEqualPriceCourseChange::check($planned,1);
}
foreach ([['split'=>true,'fraction'=>'2'],['split'=>false,'fraction'=>'1'],['split'=>null,'fraction'=>'0']] as $history) {
    if (IntranetEqualPriceCourseChange::emptyFractionTerms($history)) throw new RuntimeException('Unexpected fraction history accepted');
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
// Zero-paid changes may apply a justified commercial adjustment, without
// a receipt, management fee or new fiscal document. Re-read the same request.
require_once __DIR__.'/../app/IntranetCourseChangeCommand.php';
require_once __DIR__.'/../app/IntranetCourseChangePreview.php';
$context=$case;
$context['target']=['year'=>2027,'month'=>'01','course'=>'B'];
$context['commercial_preview']['standard_cents']=8000;
$context['commercial_preview']['origin_management_fee_cents']=1500;
$draft=['version'=>str_repeat('a',64),'kind'=>1,'reason'=>'Canvi','notes'=>'Test','skip'=>false,
    'price'=>5000,'fee'=>0,'why'=>'Ajust comercial autoritzat','choice'=>'NONE','partial'=>0,'expected'=>[6000,0,6000],'paid'=>0];
$make=static function(array $d)use($context):array {
    $in=['target'=>$context['target'],'draft'=>$d];
    $without=$d;unset($without['version']);
    return ['actor'=>'secretaria','source_idpag'=>'101','operation_key'=>'cc2007:'.str_repeat('b',48),
        'input_hash'=>IntranetCourseChangeCommand::hash($in,'secretaria',7,101),
        'reviewed_input'=>json_encode($in,JSON_THROW_ON_ERROR),'reviewed_amounts'=>json_encode(
            IntranetCourseChangePreview::amounts($context['commercial_preview'],$without),JSON_THROW_ON_ERROR)];
};
foreach ([5000,6000,7000] as $manual) {
    $d=array_replace($draft,['price'=>$manual]);$intent=$make($d);
    $p=IntranetEqualPriceCourseChange::confirmedPrice($context,$intent,'secretaria',7,101,1,'Canvi','Test');
    if ($p['amounts']['price']!==$manual||$p['amounts']['adjustment']!==6000-$manual||$p['amounts']['paid']!==0)
        throw new RuntimeException('Manual price not preserved');
}
// The fee type itself is not a monetary effect: a justified waiver of
// the new charge, with no accumulated fee, follows the same zero-money path.
$waiver=array_replace($draft,['kind'=>4,'fee'=>0,'expected'=>[6000,1500,6000],
    'why'=>'Exempció de despeses autoritzada']);
IntranetEqualPriceCourseChange::check($context,4);
$waiverResult=IntranetEqualPriceCourseChange::confirmedPrice($context,$make($waiver),'secretaria',7,101,4,'Canvi','Test');
if ($waiverResult['amounts']['fee']!==0||$waiverResult['amounts']['due']!==5000)
    throw new RuntimeException('Fee waiver was not retained');
try {
    $charge=array_replace($waiver,['fee'=>1500]);
    IntranetEqualPriceCourseChange::confirmedPrice($context,$make($charge),'secretaria',7,101,4,'Canvi','Test');
    throw new LogicException('Unresolved fee was accepted');
} catch (RuntimeException $error) {if ($error->getCode()!==409) throw $error;}
try {
    $unjustified=array_replace($waiver,['price'=>6000,'why'=>'']);
    $make($unjustified);
    throw new LogicException('Waiver without justification accepted');
} catch (RuntimeException $error) {if ($error->getCode()!==422) throw $error;}
$intent=$make($draft);$changed=$context;$changed['commercial_preview']['target_price_cents']=6001;
$unbound=$intent;$unbound['input_hash']=str_repeat('c',64);
$altered=$intent;$altered['reviewed_amounts']=json_encode(array_replace(json_decode($intent['reviewed_amounts'],true),['price'=>4999]),JSON_THROW_ON_ERROR);
foreach ([[$changed,$intent],[$context,$unbound],[$context,$altered],[$context,$make(array_replace($draft,['fee'=>100]))]] as [$c,$i]) {
    try {IntranetEqualPriceCourseChange::confirmedPrice($c,$i,'secretaria',7,101,1,'Canvi','Test');}
    catch (RuntimeException $error) {if (in_array($error->getCode(),[409,422],true)) continue;throw $error;}
    throw new RuntimeException('Unsafe adjusted price accepted');
}
$manualInput=$input+['standard_target_amount'=>'60.00','manual_price_reason'=>'Ajust comercial autoritzat'];
$manualProof=array_replace_recursive($proof,['impact'=>['pricing_mode'=>'MANUAL','standard_target_amount'=>'60.00',
    'manual_price_reason'=>'Ajust comercial autoritzat']]);
IntranetEqualPriceCourseChange::verifySif($manualProof,7,$manualInput);
try {IntranetEqualPriceCourseChange::verifySif($proof,7,$manualInput);throw new LogicException('Missing manual proof accepted');}
catch (RuntimeException $error) {if ($error->getCode()!==409) throw $error;}
$row = ['ANY'=>2027,'CURS'=>'ABC','MES'=>'04','Grup'=>'B','usuari'=>'fixture','PERENNE'=>'0'];
foreach ([['0','0',[]],['1','0',['2027ABC04B']],['1','1',['2027ABC04B','ABC']]] as [$state,$open,$expected]) {
    $row['state'] = $state;
    $row['PERENNE'] = $open;
    if (IntranetCourseChangeMoodle::classrooms($row) !== $expected) throw new RuntimeException('Moodle mismatch');
}
