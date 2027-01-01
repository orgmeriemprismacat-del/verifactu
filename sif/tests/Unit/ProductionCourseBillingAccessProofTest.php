<?php
declare(strict_types=1);
// Synthetic checkout and in-process PHP session only. No DB, mail or TPV.
require_once dirname(__DIR__,2).'/private/checkout-release/CourseCheckoutToken.php';
require_once dirname(__DIR__,2).'/private/checkout-release/inc/CourseBillingConfirmation.php';
$count=0;
function ck(bool $ok):void {global $count;if(!$ok)throw new RuntimeException('check '.($count+1));++$count;}
function deny(callable $fn):void {try{$fn();}catch(RuntimeException $e){ck($e->getMessage()==='BILLING_CONFIRMATION_IDENTITY_MISMATCH');return;}throw new RuntimeException('expected rejection');}
putenv('SIF_ENV=production');
foreach (['SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED','SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED'] as $flag)putenv($flag.'=1');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('synthetic-course-',3));
$approved=['enrollment_id'=>41,'idpag'=>52,'payment_amount'=>'60.00'];
$proof=['enrollment_id'=>41,'idpag'=>52,'authorization_uuid'=>'','invitation_seq'=>null,'recipient_sha256'=>str_repeat('a',64),'verified_until'=>time()+600];
$method=new ReflectionMethod(CourseBillingConfirmation::class,'paymentAccessProof');
$GLOBALS['prisma_payment_verified_payer']=['payment_access'=>$proof];
ck($method->invoke(null,$approved)===$proof);
$token=CourseCheckoutToken::issue(52,41);
$csrf=CourseBillingConfirmation::begin($approved,$token,['name'=>'Persona pagadora','document'=>'12345678Z','source'=>'PAY_ACCESS_EMAIL_VERIFIED']);
$billing=['name'=>'Destinatari fiscal','nif'=>'00000000T','address'=>'Carrer de Prova 10','cp'=>'17001','city'=>'Girona','province'=>'Girona','country'=>'ES','email'=>'qa@example.invalid'];
$review=CourseBillingConfirmation::review($approved,$token,$csrf,$billing);
$confirmed=CourseBillingConfirmation::confirmReviewed($approved,$token,$csrf,$review['review_nonce']);
$payload=CourseBillingConfirmation::requireConfirmed($approved,$token,$confirmed['nonce']);
ck($payload['payment_access']===$proof);
ck($payload['billing']['email']==='qa@example.invalid' && $payload['payer']['document']==='12345678Z');
// Browser-posted proof never replaces the front controller's server-held proof.
$_POST['payment_access']=$proof;
unset($GLOBALS['prisma_payment_verified_payer']);
deny(fn()=>$method->invoke(null,$approved));
foreach (['enrollment_id'=>42,'idpag'=>53,'authorization_uuid'=>null,'invitation_seq'=>'1','recipient_sha256'=>'invalid','verified_until'=>time()-1,'verified_until'=>time()+3600] as $key=>$v) {
    $GLOBALS['prisma_payment_verified_payer']=['payment_access'=>array_replace($proof,[$key=>$v])];
    deny(fn()=>$method->invoke(null,$approved));
}
$GLOBALS['prisma_payment_verified_payer']=['payment_access'=>$proof+['extra'=>1]];
deny(fn()=>$method->invoke(null,$approved));
$GLOBALS['prisma_payment_verified_payer']=['payment_access'=>$proof];
putenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED=0');ck($method->invoke(null,$approved)===null);
putenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED=1');
foreach (['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_PAYMENT_LINK_REVOCATION_ENABLED'] as $flag) {
    putenv($flag.'=0');deny(fn()=>$method->invoke(null,$approved));putenv($flag.'=1');
}
foreach (['development','preproduction'] as $env) {
    putenv('SIF_ENV='.$env);ck($method->invoke(null,$approved)===$proof);
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');ck($method->invoke(null,$approved)===null);
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
}
putenv('SIF_ENV=test');ck($method->invoke(null,$approved)===null);
$root=dirname(__DIR__,2);
// The existing academic-revision policy is intentionally independent; only
// the paymentAccessProof implementation must be identical across the copies.
$proofMethod=static function(string $path):string {
    $source=file_get_contents($path);
    $start=strpos($source,'    private static function paymentAccessProof(');
    $end=strpos($source,'    private static function key(', $start);
    return substr($source,$start,$end-$start);
};
ck($proofMethod($root.'/private/checkout-release/inc/CourseBillingConfirmation.php')===$proofMethod(dirname($root).'/web/app/inc/CourseBillingConfirmation.php'));
echo "PASS $count production billing access proof assertions\n";
