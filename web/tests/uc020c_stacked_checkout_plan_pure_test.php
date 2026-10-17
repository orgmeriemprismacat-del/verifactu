<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/inc/CourseTemporalStackedCheckoutPlan.php';
require_once dirname(__DIR__) . '/inc/CourseTemporalPromotionProof.php';

$n=0;
$check=static function(bool $ok,string $label)use(&$n):void {
    if(!$ok) throw new LogicException('FAIL '.$label); ++$n;
};
$reject=static function(callable $fn,string $name)use(&$n):void {
    try{$fn();}catch(RuntimeException $error){++$n;return;}
    throw new LogicException('FAIL should reject '.$name);
};
$proof=CourseTemporalPromotionProof::fromSelectedRow([
  'ID'=>'33','ID_PREU'=>'4','TIPUS'=>'20','CURS'=>'ABC','MES'=>'OCT',
  'PERCENTATGE'=>'20','PREU'=>'80.00','START_EPOCH'=>'100','END_EPOCH'=>'300'
],4,'ABC','30','OCT','100.00',200);
$coupon=['ID'=>'42','CODI_DESCOMPTE'=>'AUTUMN10','ACUM'=>'1',
  'TIPUS_CALC'=>'0','PERCENTATGE'=>'10','PREU'=>'0.00',
  'PREU_FIX'=>'0.00','USED'=>'0','VALID_NOW'=>'1'];
$quote=CourseTemporalStackedCheckoutPlan::quote($proof,$coupon);
$check($quote['original_base_cents']===10000,'verified original base');
$check($quote['previous_net_cents']===8000,'verified temporal net');
$check($quote['existing_reduction_cents']===2000,'verified first reduction');
$check($quote['promotion_basis_cents']===8000,'ACUM1 uses 80 as coupon basis');
$check($quote['promotion_reduction_cents']===800,'second 10 percent cuts 8');
$check($quote['final_net_cents']===7200,'frozen final 72');
$check($quote['replaces_existing_discount']===false,'does not replace temporal');
$check($quote['raises_price_against_current']===false,'cannot raise current price');
$stack=CourseTemporalStackedCheckoutPlan::freezeAfterClaim(
    $proof,$quote,str_repeat('a',64),91,8123);
$check($stack['BASE_AMOUNT']==='100.00'
  && $stack['FINAL_NET_AMOUNT']==='72.00','frozen pair 100->72');
$check($stack['TOTAL_DISCOUNT_AMOUNT']==='28.00','exact total 20+8');
$check($stack['ID_INSC']===91 && $stack['IDPAG']===8123,'enrollment identity');
$check($stack['COUPON_ROW_FINGERPRINT']===str_repeat('a',64),
    'locked coupon proof is supplied separately from quote');
foreach([
  'invalid temporal origin'=>[$proof+[], $coupon],
  'ACUM0 not a pair'=>[$proof,array_replace($coupon,['ACUM'=>'0'])],
  'USED coupon'=>[$proof,array_replace($coupon,['USED'=>'1'])],
  'not currently valid'=>[$proof,array_replace($coupon,['VALID_NOW'=>'0'])],
  'malformed amount'=>[array_replace($proof,['net_amount'=>'80.001']),$coupon],
  'wrong first discount'=>[array_replace($proof,['discount_amount'=>'19.00']),$coupon],
  'zero second discount'=>[$proof,array_replace($coupon,['PERCENTATGE'=>'0'])],
  'nonpositive final'=>[$proof,array_replace($coupon,['PERCENTATGE'=>'100'])],
]as $name=>[$inputProof,$inputCoupon]){
  if($name==='invalid temporal origin')$inputProof['origin']='USER_POST';
  $reject(static fn()=>CourseTemporalStackedCheckoutPlan::quote($inputProof,$inputCoupon),$name);
}
$reject(static fn()=>CourseTemporalStackedCheckoutPlan::freezeAfterClaim(
 $proof,$quote,'browser-claimed',91,8123),'forged fingerprint');
$reject(static fn()=>CourseTemporalStackedCheckoutPlan::freezeAfterClaim(
 $proof,$quote,str_repeat('a',64),0,8123),'missing enrollment identity');
echo "UC020cStackedCheckoutPlan: {$n} PASS pure PHP; no claim/DB/SMTP/checkout\n";
