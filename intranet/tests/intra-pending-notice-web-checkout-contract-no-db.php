<?php
declare(strict_types=1);
/**
 * Actual source-level WEB token issuers + INTRANET notification policy.
 * Uses fake test-only secrets, no database, SMTP, HTTP or real user tokens.
 */
require_once dirname(__DIR__, 2) . '/web/app/CourseCheckoutToken.php';
require_once dirname(__DIR__, 2) . '/web/app/inc/Uc107ConfirmationTokenV2.php';
require_once dirname(__DIR__) . '/app/IntranetPendingNoticePaymentLinkPolicy.php';

putenv('SIF_ENV=development');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . str_repeat('x', 64));
$checks=0;
$ok=static function(bool $pass,string $name)use(&$checks):void{
    if(!$pass){fwrite(STDERR,'FAIL: '.$name.PHP_EOL);exit(1);}
    echo 'PASS: '.$name.PHP_EOL; $checks++;
};
$reject=static function(string $url,string $code)use($ok):void{
    try{IntranetPendingNoticePaymentLinkPolicy::assertEmailSafe($url);}
    catch(RuntimeException $error){
        $ok((int)$error->getCode()===409 && $error->getMessage()===$code,$code);
        return;
    }
    $ok(false,'unsafe reminder link was not rejected');
};

$before=time();
$short=CourseCheckoutToken::issue(123456,789);
$identity=CourseCheckoutToken::verify($short);
$after=time();
$ok($identity['idpag']===123456,'real UC106 token binds IDPAG');
$ok($identity['enrollment_id']===789,'real UC106 token binds enrollment');
$ok($identity['expires_at'] >= $before+1799
    && $identity['expires_at'] <= $after+1801,'real UC106 token expires in 30 minutes');
$uc106='https://pay-dev.prisma.cat/pagament/#'.$short;
$info=IntranetPendingNoticePaymentLinkPolicy::inspect($uc106);
$ok($info['kind']==='UC106_SHORT_LIVED','email policy recognizes real UC106 fragment');
$ok($info['safe_for_reminder_email']===false,'real 30-minute link cannot enter mail');
$reject($uc106,'NOTICE_PAYMENT_UC106_TOKEN_TOO_SHORT_FOR_EMAIL');

$masterKey='offline-only-confirmation-key-for-tests';
$long=Uc107ConfirmationTokenV2::issue(789,$masterKey,'COURSE');
$ok(Uc107ConfirmationTokenV2::decode($long,$masterKey,'COURSE')===789,
    'UC107 V2 encrypts and authenticates enrollment');
$uc107='https://pay-dev.prisma.cat/confirmacio/#'.$long;
$info=IntranetPendingNoticePaymentLinkPolicy::inspect($uc107);
$ok($info['kind']==='UC107_STAFF_VERIFICATION_REQUIRED',
    'email policy recognizes real UC107 confirmation');
$ok($info['safe_for_reminder_email']===false,
    'real UC107 token does not bypass secretary identity verification');
$reject($uc107,'NOTICE_PAYMENT_UC107_NEEDS_VERIFIED_HOLDER');

$ok($checks===10,'ten WEB/INTRANET checkout contract checks');
echo $checks.' cross-source checkout checks PASS'.PHP_EOL;
