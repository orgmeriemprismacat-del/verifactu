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
$metadata=GiftBillingScopeReader::buyerFiscalMetadata('ES','Barcelona',['type'=>'DNI','country'=>'ES'],'');
check($metadata === ['province'=>'Barcelona','id_type'=>'NIF']);
reject(fn()=>GiftBillingScopeReader::buyerFiscalMetadata('ES','',['type'=>'DNI','country'=>'ES'],''));
reject(fn()=>GiftBillingScopeReader::buyerFiscalMetadata('ES',[],['type'=>'DNI','country'=>'ES'],''));
reject(fn()=>GiftBillingScopeReader::buyerFiscalMetadata('ES','Barcelona',['type'=>'DNI','country'=>'ES'],'03'));
check(GiftBillingScopeReader::buyerFiscalMetadata('FR','',['type'=>'PASSAPORT','country'=>'FR'],'') === ['province'=>'']);
check(GiftBillingScopeReader::buyerFiscalMetadata('FR','',['type'=>'PASSAPORT','country'=>'FR'],'03') === ['province'=>'','id_type'=>'03','id_country'=>'FR']);
check(GiftBillingScopeReader::storedBuyerFiscalMetadata('ES','Barcelona','NIF','DNI','ES') === $metadata);
check(GiftBillingScopeReader::storedBuyerFiscalMetadata('ES',null,null,'DNI','ES') === []);
check(GiftBillingScopeReader::storedBuyerFiscalMetadata('ES','Barcelona',null,'DNI','ES') === ['province'=>'Barcelona']);
check(GiftBillingScopeReader::storedBuyerFiscalMetadata('FR','','03','PASSAPORT','FR') === ['province'=>'','id_type'=>'03','id_country'=>'FR']);
reject(fn()=>GiftBillingScopeReader::storedBuyerFiscalMetadata('ES',null,'NIF','DNI','ES'));
reject(fn()=>GiftBillingScopeReader::storedBuyerFiscalMetadata('ES','Barcelona','NIF','PASSAPORT','FR'));
reject(fn()=>GiftBillingScopeReader::storedBuyerFiscalMetadata('FR','','03','PASSAPORT','ES'));
$trusted=['gift_scope'=>['gift_id'=>42,'amount'=>'150.00','code_sha256'=>str_repeat('a',64)],'amount'=>'150.00',
 'buyer_fiscal_classified'=>true,'billing'=>['name'=>'Persona QA','nif'=>'12345678Z','email'=>'qa@example.org','country'=>'ES','province'=>'Barcelona','address'=>'Carrer 1','cp'=>'08001','city'=>'Barcelona','id_type'=>'NIF']];
$verified=['source'=>'PAY_ACCESS_FRESH_ENROLLMENT','source_type'=>'REGAL','kind'=>'GIFT_BUYER','idpag'=>42,'name'=>'Persona QA','document'=>'12345678Z','email'=>'QA@example.org'];
check(GiftBillingScopeReader::validateReservationBilling($trusted['billing'], $metadata));
check(!GiftBillingScopeReader::validateReservationBilling($trusted['billing'], ['province'=>'Barcelona']));
check(!GiftBillingScopeReader::validateReservationBilling($trusted['billing'], ['province'=>'Barcelona','id_type'=>'03','id_country'=>'FR']));
reject(fn()=>GiftBillingScopeReader::validateReservationBilling($trusted['billing'], ['province'=>'','id_type'=>'NIF']));
$confirmation=GiftBillingConfirmation::forFreshBuyer($trusted,'gift-42',$verified);
check($confirmation['billing']===$trusted['billing']);
check($confirmation['payer']['name']===$trusted['billing']['name']);
check($confirmation['gift_scope']===$trusted['gift_scope']);
check($confirmation['payer']['source']==='PAY_CHECKOUT_DECLARED');
foreach (['source'=>'PAY_ACCESS_EMAIL_VERIFIED','source_type'=>'CURS','kind'=>'OTHER','idpag'=>43,'name'=>'Other','document'=>'OTHER','email'=>'other@example.org'] as $key=>$value) {
    reject(fn()=>GiftBillingConfirmation::forFreshBuyer($trusted,'gift-42',array_replace($verified,[$key=>$value])));
}
reject(fn()=>GiftBillingConfirmation::forFreshBuyer($trusted,'gift-43',$verified));
reject(fn()=>GiftBillingConfirmation::forFreshBuyer(array_replace($trusted,['buyer_fiscal_classified'=>false]),'gift-42',$verified));
$bad=$trusted; $bad['billing']['province']='';
reject(fn()=>GiftBillingConfirmation::forFreshBuyer($bad,'gift-42',$verified));
echo "$n assertions PASS (isolated no-DB contract)\n";
