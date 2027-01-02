<?php
declare(strict_types=1);
// Isolated process only. No DB, SMTP, HTTP or runtime secrets.
require_once __DIR__.'/../app/CourseCheckoutToken.php';
require_once __DIR__.'/../app/inc/Uc107CourseFailureDiagnostic.php';
function checkLink(bool $ok): void {
    if (!$ok) throw new LogicException('UC107 check failed');
}
function mustRefuse(Closure $operation): void {
    try { $operation(); } catch (RuntimeException $e) { return; }
    throw new LogicException('Expected refusal');
}
$otp='SIF_PAYMENT_ACCESS_OTP_ENABLED';
$rev='SIF_PAYMENT_LINK_REVOCATION_ENABLED';
$cut='SIF_REDSYS_COURSE_CUTOVER_ENABLED';
$drain='SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED';
$fence='SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV';
$history='SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED';
$flags=[$otp,$rev,$cut,$drain,$fence,$history,'SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED'];
foreach ($flags as $name) putenv($name.'=0');
putenv('SIF_ENV=development');
$key=random_bytes(32);
$sign=fn()=>CourseCheckoutToken::enrollmentSigner('web_dev',$key);
$token=$sign()(125);
$verify=fn()=>CourseCheckoutToken::verifyTransitional($token,'web_dev',$key);
checkLink($verify()===125);
require_once __DIR__.'/../../sif/private/checkout-release/inc/PayBrowserAccess.php';
require_once __DIR__.'/../app/inc/PrismaPayUrls.php';
checkLink(PrismaPayUrls::url('/pagament/#'.$token)==='https://pay-dev.prisma.cat/pagament/#'.$token);
$endpoint='mostrar_pagina_pagament_automatic.php';
$_GET['view']=bin2hex(random_bytes(8));
$_COOKIE['pay_access_'.substr(hash('sha256',$endpoint),0,16).'_'.$_GET['view']]=$token;
checkLink(CourseCheckoutToken::verifyTransitional(PayBrowserAccess::token($endpoint),'web_dev',$key)===125);
mustRefuse(fn()=>CourseCheckoutToken::verifyTransitional($token,'web_pre',$key));
mustRefuse(fn()=>CourseCheckoutToken::verifyTransitional($token,'web_dev',random_bytes(32)));
checkLink(str_starts_with($token,'ct2.'));
$changed=substr($token,0,8).($token[8]==='a'?'b':'a').substr($token,9);
mustRefuse(fn()=>CourseCheckoutToken::verifyTransitional($changed,'web_dev',$key));
mustRefuse(fn()=>CourseCheckoutToken::enrollmentSigner('web_dev',''));
foreach ($flags as $name) {
    putenv($name.'=1');
    mustRefuse($verify);
    mustRefuse($sign);
    putenv($name.'=0');
}
foreach (['preproduction','production','test'] as $env) {
    putenv('SIF_ENV='.$env);
    mustRefuse($verify);
    mustRefuse($sign);
}
putenv('SIF_ENV=development');
foreach ([$otp,$rev,$cut,$drain] as $name) putenv($name.'=1');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=');
mustRefuse($verify);
foreach (['', 'short-secret', '<placeholder-that-is-at-least-32-characters>'] as $invalidSecret) {
    putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.$invalidSecret);
    try {
        $sign();
        throw new LogicException('Native signer must not fall back to ct1');
    } catch (RuntimeException $error) {
        checkLink($error->getMessage()==='COURSE_INVITATION_SIGNING_SECRET_INVALID');
        $diagnostic=Uc107CourseFailureDiagnostic::inspect($error,'PAYMENT_LINK_PREFLIGHT',true,false);
        checkLink($diagnostic['code']==='CURS_PAYMENT_LINK_UNAVAILABLE' && $diagnostic['status']===503
            && $diagnostic['reason']==='COURSE_INVITATION_SIGNING_SECRET_INVALID');
    }
}
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.bin2hex(random_bytes(32)));
checkLink(CourseCheckoutToken::verifyInvitation($sign()(456))===456);
$d=Uc107CourseFailureDiagnostic::inspect(new RuntimeException('COURSE_INVITATION_UNAVAILABLE'),'PAYMENT_LINK_PREFLIGHT',true,false);
checkLink($d['code']==='CURS_PAYMENT_LINK_UNAVAILABLE' && $d['status']===503
    && $d['reason']==='COURSE_INVITATION_POLICY_REFUSED');
$d=Uc107CourseFailureDiagnostic::inspect(new RuntimeException('UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED'),'PAYMENT_LINK_PREFLIGHT',true,false);
checkLink($d['code']==='CURS_PAYMENT_LINK_UNAVAILABLE' && $d['status']===503
    && $d['reason']==='COURSE_CHECKOUT_SIGNING_SECRET_INVALID');
$d=Uc107CourseFailureDiagnostic::inspect(new RuntimeException('UC107_RECONCILED_REQUEST_RETIRED'),'UC107_LOCK_AND_RECEIPT',true,false);
checkLink($d['code']==='CURS_REQUEST_RETIRED' && $d['status']===409);
foreach (['enviarInscripcio','enviarInscripcioAfiliat'] as $route) {
    $s=file_get_contents(__DIR__.'/../public/ajax/'.$route.'.php');
    $pos=strpos($s,'CourseCheckoutToken::enrollmentSigner(');
    checkLink($pos!==false && $pos<strpos($s,'$uc107Attempt->start()') && $pos<strpos($s,'->reserveIdPag('));
}
checkLink(hash_file('sha256', __DIR__.'/../app/CourseCheckoutToken.php') ===
    hash_file('sha256', __DIR__.'/../../sif/private/checkout-release/CourseCheckoutToken.php'));
echo "UC107 transitional and native links PASS\n";
