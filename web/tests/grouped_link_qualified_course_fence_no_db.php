<?php
declare(strict_types=1);
require_once __DIR__.'/../app/inc/GroupedPaymentTokenPolicy.php';
require_once __DIR__.'/../app/inc/GroupedPaymentAccessToken.php';
$checks=0;
function verifyCase(bool $condition):void {global $checks; if(!$condition) throw new LogicException('Grouped link assertion');$checks++;}
function refuseCase(Closure $operation):void {try { $operation(); } catch(RuntimeException) {verifyCase(true);return;} throw new LogicException('Unexpected grouped locator acceptance');}
$flags=['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','SIF_PAYMENT_ACCESS_OTP_ENABLED',
    'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED',
    'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED',
    'SIF_REDSYS_GROUP_CUTOVER_ENABLED','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED'];
foreach($flags as $flag)putenv($flag.'=0');
putenv('SIF_ENV=development');
putenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=300');
$master=str_repeat('x',32);
foreach(['PACK','GRUP'] as $source) {
    $sign=fn()=>GroupedPaymentAccessToken::enrollmentSigner($source,'web_dev',$master);
    $legacy=$sign()(125);
    verifyCase(GroupedPaymentAccessToken::decodeTransitional($legacy,'web_dev',$master)===['source'=>$source,'idpag'=>125]);
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
    refuseCase($sign);
    putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');
    refuseCase($sign);
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
    $token=$sign()(126);
    verifyCase(GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$master)===['source'=>$source,'idpag'=>126]);
    verifyCase(GroupedPaymentAccessToken::decodeTransitional($legacy,'web_dev',$master)===['source'=>$source,'idpag'=>125]);
    refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_pre',$master));
    refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',str_repeat('z',32)));
    refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional(str_replace('gt1.'.$source.'.','gt1.'.($source==='PACK'?'GRUP':'PACK').'.',$token),'web_dev',$master));
    refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$master,new DateTimeImmutable('+301 seconds')));
    foreach(array_slice($flags,0,7) as $flag) {
        putenv($flag.'=1');refuseCase($sign);
        refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$master));
        putenv($flag.'=0');
    }
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
    putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=1');
    verifyCase(GroupedPaymentAccessToken::mixedCourseOtpMode());
    $mixed=$sign()(127);
    verifyCase(GroupedPaymentAccessToken::decodeTransitional($mixed,'web_dev',$master)===['source'=>$source,'idpag'=>127]);
    foreach (['SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED'] as $blocked) {
        putenv($blocked.'=1');refuseCase($sign);
        refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional($mixed,'web_dev',$master));
        putenv($blocked.'=0');
    }
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');refuseCase($sign);
    verifyCase(!GroupedPaymentAccessToken::mixedCourseOtpMode());
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
    putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=invalid');refuseCase($sign);
    putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=0');refuseCase($sign);
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');refuseCase($sign);
    refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$master));
    putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
    putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=0');refuseCase($sign);
    refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$master));
    putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');
    foreach(['preproduction','production','test'] as $environment){
        putenv('SIF_ENV='.$environment);refuseCase($sign);
        refuseCase(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$master));
    }
    putenv('SIF_ENV=development');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=invalid');refuseCase($sign);
    foreach(array_slice($flags,7) as $flag)putenv($flag.'=0');
}
// A refused preflight never reveals secrets or falls back to another policy.
foreach (['PACK','GRUP'] as $source) {
    putenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=300');
    putenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1');
    try {
        GroupedPaymentAccessToken::enrollmentSigner($source,'web_dev',$master);
        throw new LogicException('Expected grouped gate refusal');
    } catch (RuntimeException $error) {
        verifyCase(GroupedPaymentAccessToken::preflightFailureReason($error)
            === 'GROUPED_LINK_GATE_SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED');
    }
    putenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=0');
    putenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=invalid');
    try {
        GroupedPaymentAccessToken::enrollmentSigner($source,'web_dev',$master);
        throw new LogicException('Expected TTL refusal');
    } catch (RuntimeException $error) {
        verifyCase(GroupedPaymentAccessToken::preflightFailureReason($error) === 'GROUPED_LINK_TTL_INVALID');
    }
}
verifyCase(GroupedPaymentAccessToken::preflightFailureReason(new RuntimeException('DO NOT LOG raw detail'))
    === 'GROUPED_LINK_UNCLASSIFIED');
echo "PASS $checks grouped locator cases with qualified CURS projection fence, product MAC, expiry and native gates\n";
