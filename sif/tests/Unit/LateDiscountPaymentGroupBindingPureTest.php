<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2).'/src/Service/LateDiscountPaymentGroupBinding.php';
use Prisma\Sif\Service\LateDiscountPaymentGroupBinding;

$web=[
 'id_insc'=>10,'idpag'=>441,'group_enrollment_ids'=>[10,11],
 'snapshot_fingerprint'=>str_repeat('a',64),
 'reconciliation_complete'=>false,'financial_effect_authorized'=>false,
 'payer_party_key'=>null,'available_surplus_cents'=>null,
];
$payment=[
 'idpag'=>441,'status'=>'REVIEW_REQUIRED',
 'confirmed_charge_cents'=>10000,'invoice_allocated_cents'=>10000,
 'enrollment_attributed_cents'=>10000,'by_enrollment_recorded'=>[10=>6000,11=>4000],
 'has_attribution_gaps'=>false,'bank_refund_verified'=>false,
 'snapshot_fingerprint'=>str_repeat('b',64),
 'reconciliation_complete'=>false,'financial_effect_authorized'=>false,
 'payer_party_key'=>null,'available_surplus_cents'=>null,
];
$p=new LateDiscountPaymentGroupBinding();$n=0;
$ok=static function(bool $b,string $s)use(&$n){if(!$b)throw new RuntimeException('FAIL '.$s);$n++;};
$bad=static function(array $w,array $b,string $s)use($p,$ok){
 try{$p->check($w,$b);}catch(DomainException){$ok(true,$s);return;}
 $ok(false,$s);
};
$x=$p->check($web,$payment);
$ok($x['status']==='PAYER_IDENTITY_AND_FISCAL_REVIEW','still fiscal/payer review');
$ok($x['target_recorded_allocation_cents']===6000,'attribution for target only');
$ok($x['group_enrollment_count']===2,'full WEB group');
$ok($x['payer_party_key']===null,'no payer selected');
$ok($x['available_surplus_cents']===null&&$x['financial_effect_authorized']===false,'no surplus');
$ok(strlen($x['fingerprint'])===64,'hash');
$ok($p->check($web,$payment)['fingerprint']===$x['fingerprint'],'stable hash');
$payment2=$payment;$payment2['by_enrollment_recorded']=[11=>10000];
$ok($p->check($web,$payment2)['status']==='PAYMENT_GROUP_ATTRIBUTION_REVIEW','target missing not automatically assigned');
$payment2=$payment;$payment2['has_attribution_gaps']=true;
$ok($p->check($web,$payment2)['status']==='PAYMENT_GROUP_ATTRIBUTION_REVIEW','reversed/ambiguous payment');
$payment2=$payment;$payment2['invoice_allocated_cents']=9500;
$ok($p->check($web,$payment2)['status']==='PAYMENT_GROUP_ATTRIBUTION_REVIEW','different ledgers');
$payment2=$payment;$payment2['idpag']=442;$bad($web,$payment2,'different IDPAG');
$payment2=$payment;$payment2['by_enrollment_recorded']=[10=>6000,12=>4000];$bad($web,$payment2,'unknown participant');
$payment2=$payment;$payment2['by_enrollment_recorded']=[10=>10001];$bad($web,$payment2,'beyond charge');
$payment2=$payment;$payment2['by_enrollment_recorded']=[10=>5999,11=>4000];$bad($web,$payment2,'sum mismatch');
$payment2=$payment;$payment2['bank_refund_verified']=true;$bad($web,$payment2,'bank assertion forged');
$payment2=$payment;$payment2['payer_party_key']='PAYER';$bad($web,$payment2,'payer cannot be forged');
$payment2=$payment;$payment2['available_surplus_cents']=20;$bad($web,$payment2,'surplus cannot be forged');
$web2=$web;$web2['group_enrollment_ids']=[10,10];$bad($web2,$payment,'repeated membership');
$web2=$web;$web2['group_enrollment_ids']=[11];$bad($web2,$payment,'missing selected enrollment');
$web2=$web;$web2['snapshot_fingerprint']='x';$bad($web2,$payment,'bad WEB hash');
$web2=$web;$web2['reconciliation_complete']=true;$bad($web2,$payment,'fake completion');
$payment2=$payment;$payment2['financial_effect_authorized']=true;$bad($web,$payment2,'no early action');
$payment2=$payment;$payment2['by_enrollment_recorded']=[10=>'60.00',11=>4000];$bad($web,$payment2,'no decimals from client');
echo "UC090 payment group binding: {$n} PASS / 0 FAIL\n";
