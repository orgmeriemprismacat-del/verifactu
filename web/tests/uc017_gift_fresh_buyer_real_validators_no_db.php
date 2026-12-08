<?php
declare(strict_types=1);
// No DB, network or payment; real UC087/CURS validators and signed gift token.
require dirname(__DIR__).'/app/inc/CourseBillingConfirmation.php';
require dirname(__DIR__).'/app/inc/Uc087StudentDocument.php';
require dirname(__DIR__).'/app/inc/GiftBillingScopeReader.php';
require dirname(__DIR__).'/app/inc/GiftBillingConfirmation.php';
require dirname(__DIR__).'/app/GiftCheckoutToken.php';

putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET='.str_repeat('qa-only-', 8));
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=0');
$n = 0;
function checkFresh(bool $ok): void {
    global $n;
    if (!$ok) throw new RuntimeException('fresh contract assertion '.($n+1));
    ++$n;
}
function rejectFresh(callable $fn): void {
    try { $fn(); } catch (RuntimeException|InvalidArgumentException $e) { checkFresh(true); return; }
    throw new RuntimeException('expected rejection');
}
$document = Uc087StudentDocument::fromRequest(['tipus_document'=>'DNI','pais_emissor_document'=>'ES','dni'=>'12345678Z']);
$metadata = GiftBillingScopeReader::buyerFiscalMetadata('ES','Barcelona',$document,'');
$billing = ['name'=>'Persona QA','nif'=>$document['number'],'email'=>'qa@example.org',
    'country'=>'ES','province'=>'Barcelona','address'=>'Carrer 1','cp'=>'08001','city'=>'Barcelona'];
checkFresh(GiftBillingScopeReader::validateReservationBilling($billing,$metadata));
checkFresh(!GiftBillingScopeReader::validateReservationBilling($billing,['province'=>'Barcelona']));
rejectFresh(fn()=>GiftBillingScopeReader::validateReservationBilling($billing,['province'=>'','id_type'=>'NIF']));
$foreign = Uc087StudentDocument::fromRequest(['tipus_document'=>'PASSAPORT','pais_emissor_document'=>'FR','dni'=>'AB/123']);
$foreignBilling = array_replace($billing,['nif'=>$foreign['number'],'country'=>'FR','province'=>'']);
$foreignMetadata = GiftBillingScopeReader::buyerFiscalMetadata('FR','',$foreign,'03');
checkFresh(!GiftBillingScopeReader::validateReservationBilling($foreignBilling,$foreignMetadata));
checkFresh(!GiftBillingScopeReader::validateReservationBilling($foreignBilling,['province'=>'']));
$trusted = ['gift_scope'=>['gift_id'=>42,'amount'=>'150.00','code_sha256'=>str_repeat('a',64)],
    'amount'=>'150.00','buyer_fiscal_classified'=>true,'billing'=>array_replace($billing,$metadata)];
$verified = ['source'=>'PAY_ACCESS_FRESH_ENROLLMENT','source_type'=>'REGAL','kind'=>'GIFT_BUYER',
    'idpag'=>42,'name'=>'Persona QA','document'=>'12345678Z','email'=>'QA@example.org'];
$token = GiftCheckoutToken::issue(42);
$confirmation = GiftBillingConfirmation::forFreshBuyer($trusted,$token,$verified);
checkFresh($confirmation['billing']===CourseBillingConfirmation::normalize($trusted['billing']));
checkFresh($confirmation['payer']['source']==='PAY_CHECKOUT_DECLARED');
checkFresh($confirmation['gift_scope']===$trusted['gift_scope']);
rejectFresh(fn()=>GiftBillingConfirmation::forFreshBuyer($trusted,GiftCheckoutToken::issue(43),$verified));
rejectFresh(fn()=>GiftBillingConfirmation::forFreshBuyer($trusted,$token.'x',$verified));
foreach (['source'=>'PAY_ACCESS_EMAIL_VERIFIED','source_type'=>'CURS','kind'=>'OTHER','idpag'=>43,
    'name'=>'Other','document'=>'OTHER','email'=>'other@example.org'] as $key=>$value) {
    rejectFresh(fn()=>GiftBillingConfirmation::forFreshBuyer($trusted,$token,array_replace($verified,[$key=>$value])));
}
rejectFresh(fn()=>GiftBillingConfirmation::forFreshBuyer(array_replace($trusted,['buyer_fiscal_classified'=>false]),$token,$verified));
$foreignTrusted = array_replace($trusted,['billing'=>array_replace($foreignBilling,$foreignMetadata)]);
$foreignVerified = array_replace($verified,['document'=>$foreign['number']]);
rejectFresh(fn()=>GiftBillingConfirmation::forFreshBuyer($foreignTrusted,$token,$foreignVerified));
echo "$n assertions PASS (real validators, no DB)\n";
