<?php
declare(strict_types=1);
// No SQL server or SMTP: exercise authenticated envelopes and source parity.
$root=dirname(__DIR__,2);
require_once $root.'/web/app/GiftLegacyLinkToken.php';
function giftAssert(bool $ok, string $label): void {
    if (!$ok) throw new LogicException($label);
}
function giftRefused(Closure $operation): void {
    try { $operation(); } catch (RuntimeException) { return; }
    throw new LogicException('Expected refusal');
}
$flags=['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','SIF_PAYMENT_ACCESS_OTP_ENABLED',
    'SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED','SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED',
    'SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'];
foreach($flags as $flag) putenv($flag.'=0');
putenv('SIF_ENV=development');
$key='sample'; // fixture, never the deployed key
foreach(['payment','confirmation'] as $purpose) {
    $token=GiftLegacyLinkToken::issue('123456',$key,$purpose,'web_dev');
    giftAssert(GiftLegacyLinkToken::verify($token,$key,$purpose,'web_dev')==='123456','DEV round trip');
    giftRefused(fn()=>GiftLegacyLinkToken::verify($token,$key,$purpose,'web_pre'));
    giftRefused(fn()=>GiftLegacyLinkToken::verify($token,$key,$purpose));
    giftRefused(fn()=>GiftLegacyLinkToken::verify($token,'wrong!', $purpose,'web_dev'));
    giftRefused(fn()=>GiftLegacyLinkToken::verify($token,$key,$purpose==='payment'?'confirmation':'payment','web_dev'));
    foreach($flags as $flag) {
        putenv($flag.'=1');
        giftRefused(fn()=>GiftLegacyLinkToken::verify($token,$key,$purpose,'web_dev'));
        putenv($flag.'=0');
    }
    putenv('SIF_ENV=production');
    giftRefused(fn()=>GiftLegacyLinkToken::issue('123456',$key,$purpose,'web_dev'));
    putenv('SIF_ENV=development');
}
giftRefused(fn()=>GiftLegacyLinkToken::verify('legacy',$key,'payment','web_dev'));
$strong=str_repeat('b',32);
$token=GiftLegacyLinkToken::issue('123456',$strong,'payment');
giftAssert(GiftLegacyLinkToken::verify($token,$strong,'payment')==='123456','strong compatibility');
$release=$root.'/sif/private/checkout-release/';
$manifest=json_decode(file_get_contents($release.'release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
$hashes=array_column($manifest['files'],'sha256','path');
foreach(['inc/GiftCourseCatalog.php','GiftLegacyLinkToken.php','inc/Uc107EnrollmentReceipt.php','RegalCurs.php',
 'ajax/enviarInscripcio.php','ajax/enviarInscripcioAfiliat.php','ajax/mostrar_pagina_pagament_regal_automatic.php',
 'ajax/mostrar_confirmacio_regal_pagament_automatic.php'] as $path) {
    giftAssert(hash_file('sha256',$release.$path)===($hashes[$path]??null),'manifest '.$path);
    $web=$root.'/web/'.(str_starts_with($path,'ajax/')?'public/':'app/').$path;
    $s=file_get_contents($web); $p=file_get_contents($release.$path);
    if(str_contains($path,'enviarInscripcio')) {
        foreach([$s,$p] as $body) {
            giftAssert(strpos($body,'$uc107BeforeEffects = true;')<strpos($body,'$uc107BeforeEffects = false;'),'effect barrier');
            giftAssert(str_contains($body,'->retireBeforeEffects()'),'live recovery');
        }
    }
    if($path==='inc/GiftCourseCatalog.php') {
        giftAssert($s===$p && substr_count($s,'COLLATE utf8mb4_unicode_ci')===5,'collation parity');
    }
    if($path==='inc/Uc107EnrollmentReceipt.php') {
        giftAssert($s===$p && str_contains($s,'$this->startedHere') && str_contains($s,"'UC107_RUNTIME_BEFORE_EFFECTS'"),'receipt parity');
    }
}
echo "UC107 REGAL transitional recovery regression PASS\n";
