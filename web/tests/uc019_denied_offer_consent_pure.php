<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/inc/Uc019DeniedOfferConsentPolicy.php';

$checks=0;
$eq=static function($expected,$got,$name) use (&$checks) : void {
    if($expected!==$got)throw new RuntimeException($name.': unexpected '.var_export($got,true));
    $checks++;
};
$reject=static function(callable $action,$name)use(&$checks):void{
    try{$action();}catch(RuntimeException){$checks++;return;}
    throw new RuntimeException($name.': accepted invalid consent');
};
$normal=['idpag'=>201,'enrollment_id'=>101,'payment_amount'=>'80.00','discount_type'=>1,'discount_status'=>1];
$eq(null,Uc019DeniedOfferConsentPolicy::identity($normal),'normal checkout unaffected');
Uc019DeniedOfferConsentPolicy::assertConfirmed($normal,[]);
$checks++;
$denied=[
 'idpag'=>'201','enrollment_id'=>101,'payment_amount'=>'40.00','total_amount'=>'80.00',
 'discount_type'=>1,'discount_status'=>2,
 'uc019_denied_offer'=>[
    'source'=>'WEB_DENIAL_PREVIEW_ONLY','target_type'=>1,
    'request_id'=>'12345678-1234-4234-8234-1234567890ab','amount'=>'80.00',
 ],
];
$identity=Uc019DeniedOfferConsentPolicy::identity($denied);
$eq(true,is_string($identity)&&str_contains($identity,'12345678-1234-4234-8234-1234567890ab'),'offer request bound');
$eq(true,str_contains($identity,'80.00'),'full net bound despite fractional checkout');
$reject(static fn()=>Uc019DeniedOfferConsentPolicy::assertConfirmed($denied,[]),'cannot skip commercial consent');
$reject(static fn()=>Uc019DeniedOfferConsentPolicy::assertConfirmed($denied,['uc019_accept_offer'=>'yes']),'reject noncanonical consent');
Uc019DeniedOfferConsentPolicy::assertConfirmed($denied,['uc019_accept_offer'=>'1']);$checks++;
foreach([
 ['discount_type',0],['discount_status',1],['total_amount','120.00'],
 ['uc019_denied_offer',['source'=>'UNVERIFIED']],
]as[$field,$value]){
 $bad=$denied;$bad[$field]=$value;
 $reject(static fn()=>Uc019DeniedOfferConsentPolicy::identity($bad),'tampered '.$field);
}
foreach([
 ['target_type',0],['source','POST'],['request_id','fake'],
 ['request_id','00000000-0000-4000-8000-000000000000'],
 ['amount','70.00'],['amount',80.0],['amount','80.001']
]as[$field,$value]){
 $bad=$denied;$bad['uc019_denied_offer'][$field]=$value;
 $reject(static fn()=>Uc019DeniedOfferConsentPolicy::identity($bad),'offer '.$field);
}
$missing=$denied;unset($missing['uc019_denied_offer']);
$reject(static fn()=>Uc019DeniedOfferConsentPolicy::identity($missing),'deny without WEB offer');
$changed=$denied;$changed['uc019_denied_offer']['request_id']='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$eq(true,Uc019DeniedOfferConsentPolicy::identity($changed)!==$identity,'new request invalidates old billing key');
echo "UC019 denied offer consent: {$checks} PASS / 0 FAIL (pure, no WEB or SIF)\n";
