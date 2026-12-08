<?php
declare(strict_types=1);
// Unit contract: real metadata/confirmation methods; isolated doubles for token and fiscal validator.
final class GiftCheckoutToken {
    public static function verify(string $token): int { return $token === 'gift-42' ? 42 : 43; }
}
final class CourseBillingConfirmation {
    public static function normalize(array $input): array {
        if ($input['country'] === 'ES' && trim($input['province']) === '') throw new RuntimeException('missing province');
        if (($input['id_type'] ?? '') !== 'NIF' && ($input['id_type'] ?? '') !== '') throw new RuntimeException('BILLING_IDENTIFICATION_REVIEW_REQUIRED');
        return $input;
    }
    public static function normalizePayer(array $input): array {
        if (trim($input['name']) === '') throw new RuntimeException('bad payer');
        return $input;
    }
}
require dirname(__DIR__).'/app/inc/GiftBillingScopeReader.php';
require dirname(__DIR__).'/app/inc/GiftBillingConfirmation.php';
$n=0;
function check(bool $ok): void { global $n; if (!$ok) throw new RuntimeException('assertion '.($n+1)); ++$n; }
function reject(callable $fn): void { try {$fn();} catch (RuntimeException|InvalidArgumentException $e) {check(true); return;} throw new RuntimeException('expected rejection'); }
check(GiftBillingScopeReader::buyerProvince('ES',' Barcelona ') === 'Barcelona');
reject(fn()=>GiftBillingScopeReader::buyerProvince('ES',''));
reject(fn()=>GiftBillingScopeReader::buyerProvince('ES',[]));
check(GiftBillingScopeReader::buyerProvince('FR','') === '');
check(GiftBillingScopeReader::supportsDirectBuyerDocument(['type'=>'DNI','country'=>'ES']));
check(GiftBillingScopeReader::supportsDirectBuyerDocument(['type'=>'NIE','country'=>'ES']));
check(!GiftBillingScopeReader::supportsDirectBuyerDocument(['type'=>'PASSAPORT','country'=>'ES']));
check(!GiftBillingScopeReader::supportsDirectBuyerDocument(['type'=>'DNI','country'=>'FR']));
check(!GiftBillingScopeReader::supportsDirectBuyerDocument(null));
$trusted=['gift_scope'=>['gift_id'=>42,'amount'=>'150.00','code_sha256'=>str_repeat('a',64)],'amount'=>'150.00',
 'buyer_address_declared'=>true,'buyer_document'=>['type'=>'DNI','country'=>'ES'],'billing'=>['name'=>'Persona QA','nif'=>'12345678Z','email'=>'qa@example.org','country'=>'ES','province'=>'Barcelona','address'=>'Carrer 1','cp'=>'08001','city'=>'Barcelona']];
$verified=['source'=>'PAY_ACCESS_FRESH_ENROLLMENT','source_type'=>'REGAL','kind'=>'GIFT_BUYER','idpag'=>42,'name'=>'Persona QA','document'=>'12345678Z','email'=>'QA@example.org'];
$confirmation=GiftBillingConfirmation::forFreshBuyer($trusted,'gift-42',$verified);
check($confirmation['billing']===array_replace($trusted['billing'],['id_type'=>'NIF']));
check(!isset($trusted['billing']['id_type']));
check($confirmation['payer']['name']===$trusted['billing']['name']);
check($confirmation['gift_scope']===$trusted['gift_scope']);
check($confirmation['payer']['source']==='PAY_CHECKOUT_DECLARED');
foreach (['source'=>'PAY_ACCESS_EMAIL_VERIFIED','source_type'=>'CURS','kind'=>'OTHER','idpag'=>43,'name'=>'Other','document'=>'OTHER','email'=>'other@example.org'] as $key=>$value) {
    reject(fn()=>GiftBillingConfirmation::forFreshBuyer($trusted,'gift-42',array_replace($verified,[$key=>$value])));
}
reject(fn()=>GiftBillingConfirmation::forFreshBuyer($trusted,'gift-43',$verified));
reject(fn()=>GiftBillingConfirmation::forFreshBuyer(array_replace($trusted,['buyer_address_declared'=>false]),'gift-42',$verified));
reject(fn()=>GiftBillingConfirmation::forFreshBuyer(array_replace($trusted,['buyer_document'=>['type'=>'PASSAPORT','country'=>'FR']]),'gift-42',$verified));
reject(fn()=>GiftBillingConfirmation::forFreshBuyer(array_replace($trusted,['buyer_document'=>['type'=>null,'country'=>null]]),'gift-42',$verified));
$bad=$trusted; $bad['billing']['province']='';
reject(fn()=>GiftBillingConfirmation::forFreshBuyer($bad,'gift-42',$verified));
// Spanish document and foreign postal address remain separate.
$abroad = $trusted;
$abroad['billing']['country'] = 'FR';
$abroad['billing']['province'] = '';
$abroadConfirmation = GiftBillingConfirmation::forFreshBuyer($abroad,'gift-42',$verified);
check($abroadConfirmation['billing']['country'] === 'FR');
check($abroadConfirmation['billing']['id_type'] === 'NIF' && !isset($abroadConfirmation['billing']['id_country']));

// Recovery with a foreign buyer residing in ES requires explicit fiscal selection.
// A different recipient remains possible only on the confirmed PAY route.
$recovered = array_replace($trusted,['buyer_document'=>['type'=>'PASSAPORT','country'=>'FR']]);
$recovered['billing']['nif'] = 'AB/123';
$csrf = GiftBillingConfirmation::begin($recovered,'gift-42',['name'=>'Comprador QA','document'=>'AB/123']);
$recipient = $trusted['billing'];
try {
    GiftBillingConfirmation::confirm($recovered,'gift-42',str_repeat('0',64),$recipient);
    throw new LogicException('invalid CSRF accepted');
} catch (RuntimeException $e) { check($e->getMessage()==='GIFT_BILLING_CSRF_INVALID'); }
try {
    GiftBillingConfirmation::confirm($recovered,'gift-42',$csrf,$recipient);
    throw new LogicException('missing explicit fiscal type accepted');
} catch (RuntimeException $e) { check($e->getMessage()==='BILLING_IDENTIFICATION_INVALID'); }
$recipient['id_type']='NIF';
$recoveredConfirmation=GiftBillingConfirmation::confirm($recovered,'gift-42',$csrf,$recipient);
check($recoveredConfirmation['billing']===$recipient);
$frozen=GiftBillingConfirmation::requireConfirmed($recovered,'gift-42',$recoveredConfirmation['nonce']);
check($frozen['billing']===$recipient && $frozen['payer']['document']==='AB/123');
check(!isset($recovered['billing']['id_type']) && $recovered['billing']['nif']==='AB/123');
echo "$n assertions PASS (isolated no-DB contract)\n";
