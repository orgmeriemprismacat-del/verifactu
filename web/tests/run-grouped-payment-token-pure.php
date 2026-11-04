<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/inc/GroupedPaymentAccessToken.php';
require dirname(__DIR__).'/app/inc/GroupedPaymentTokenPolicy.php';
require dirname(__DIR__).'/app/inc/GroupedPaymentLegacyCompatibility.php';
function rejectGroupedToken(callable $fn): bool { try { $fn(); } catch (RuntimeException $e) { return true; } return false; }
$keys=['SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED','SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS','GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT','GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL','GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST'];
$original=[]; foreach($keys as $key){$original[$key]=getenv($key);putenv($key);}
$now=new DateTimeImmutable('2026-10-12T04:00:00Z');
$secret=str_repeat('synthetic',4);
$expiry=$now->modify('+600 seconds');
$passes=0;
$check=static function(string $name,bool $value) use (&$passes):void {if(!$value)throw new RuntimeException('FAIL: '.$name);echo "PASS: {$name}\n";++$passes;};
try {
    $token=GroupedPaymentAccessToken::encode(880,$secret,$expiry,$now);
    $check('roundtrip',GroupedPaymentAccessToken::decode($token,$secret,$now)===880);
    $check('wrong key',rejectGroupedToken(fn()=>GroupedPaymentAccessToken::decode($token,str_repeat('wrong',8),$now)));
    $check('weak encode key',rejectGroupedToken(fn()=>GroupedPaymentAccessToken::encode(880,'short',$expiry,$now)));
    $check('weak decode key',rejectGroupedToken(fn()=>GroupedPaymentAccessToken::decode($token,'short',$now)));
    foreach ([0,16,48] as $position) {
        $raw=base64_decode(strtr(substr($token,4),'-_','+/'),true);
        $raw[$position]=chr(ord($raw[$position])^1);
        $altered='gp2.'.rtrim(strtr(base64_encode($raw),'+/','-_'),'=');
        $check('tamper byte '.$position,rejectGroupedToken(fn()=>GroupedPaymentAccessToken::decode($altered,$secret,$now)));
    }
    $check('expiry boundary',rejectGroupedToken(fn()=>GroupedPaymentAccessToken::decode($token,$secret,$expiry)));
    $check('future issuance',rejectGroupedToken(fn()=>GroupedPaymentAccessToken::decode($token,$secret,$now->modify('-121 seconds'))));
    $check('lifetime ceiling',rejectGroupedToken(fn()=>GroupedPaymentAccessToken::encode(880,$secret,$now->modify('+31 days'),$now)));
    $check('cutover disabled by default',!GroupedPaymentTokenPolicy::cutoverEnabled());
    $check('TTL missing rejected',rejectGroupedToken(fn()=>GroupedPaymentTokenPolicy::expiryFromEnvironment($now)));
    $check('TTL below minimum rejected',rejectGroupedToken(fn()=>GroupedPaymentTokenPolicy::expiryForSeconds('299',$now)));
    $check('TTL above maximum rejected',rejectGroupedToken(fn()=>GroupedPaymentTokenPolicy::expiryForSeconds('2592001',$now)));
    $check('explicit TTL exact',GroupedPaymentTokenPolicy::expiryForSeconds('600',$now)->getTimestamp()===$expiry->getTimestamp());
    $check('legacy disabled by default',!GroupedPaymentLegacyCompatibility::isTokenAllowed('legacy-fixture',$now));
    putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=1');putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL=2026-10-12');
    $check('legacy no allowlist rejected',!GroupedPaymentLegacyCompatibility::isTokenAllowed('legacy-fixture',$now));
    putenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST='.hash('sha256','legacy-fixture'));
    $check('legacy explicitly allowlisted accepted',GroupedPaymentLegacyCompatibility::isTokenAllowed('legacy-fixture',$now));
    $check('legacy other token rejected',!GroupedPaymentLegacyCompatibility::isTokenAllowed('other-fixture',$now));
    $check('legacy cutoff rejected',!GroupedPaymentLegacyCompatibility::isTokenAllowed('legacy-fixture',$now->modify('+1 day')));
} finally {foreach($original as $key=>$value){$value===false?putenv($key):putenv($key.'='.$value);}}
echo "Grouped token pure: {$passes} PASS / 0 FAIL; no HTTP/DB/mail\n";
