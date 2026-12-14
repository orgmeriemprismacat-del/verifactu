<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetPendingNoticePaymentLinkPolicy.php';
// Offline syntax and short-lived-policy classification: not a cryptographic verification.
putenv('SIF_ENV=development');
$checks=0;
$ok=static function(bool $v,string $label)use(&$checks):void{
    if (!$v) {fwrite(STDERR,'FAIL: '.$label.PHP_EOL);exit(1);}
    $checks++;echo 'PASS: '.$label.PHP_EOL;
};
$reject=static function(?string $url,string $code)use($ok):void{
    try{IntranetPendingNoticePaymentLinkPolicy::assertEmailSafe($url);}
    catch(RuntimeException $error){
        $ok($error->getCode()===409&&$error->getMessage()===$code,$code);
        return;
    }
    $ok(false,'unapproved mail link should fail closed');
};
$uc106='https://pay-dev.prisma.cat/pagament/#v1.123.456.1800000000.'
    .str_repeat('A',43);
$uc107='https://pay-dev.prisma.cat/confirmacio/#uc107v2.'
    .str_repeat('B',42);
$first=IntranetPendingNoticePaymentLinkPolicy::inspect($uc106);
$ok($first['kind']==='UC106_SHORT_LIVED','recognize legitimate UC106 URL shape');
$ok($first['maximum_ttl_seconds']===1800,'UC106 token is only valid for 30 minutes');
$ok($first['safe_for_reminder_email']===false,'UC106 is not email-durable');
$second=IntranetPendingNoticePaymentLinkPolicy::inspect($uc107);
$ok($second['kind']==='UC107_STAFF_VERIFICATION_REQUIRED','recognize UC107 verified-only confirmation shape');
$ok($second['safe_for_reminder_email']===false,'UC107 cannot bypass holder verification');
$ok(IntranetPendingNoticePaymentLinkPolicy::inspect(null)['kind']==='MISSING','missing link detected');
$ok(IntranetPendingNoticePaymentLinkPolicy::inspect('')['kind']==='MISSING','blank link detected');
$reject($uc106,'NOTICE_PAYMENT_UC106_TOKEN_TOO_SHORT_FOR_EMAIL');
$reject($uc107,'NOTICE_PAYMENT_UC107_NEEDS_VERIFIED_HOLDER');
$reject(null,'NOTICE_PAYMENT_EMAIL_LINK_MISSING');
$bad=[
    'https://pay.prisma.cat/pagament/#v1.123.456.1800000000.'.str_repeat('A',43),
    'http://pay-dev.prisma.cat/pagament/#v1.123.456.1800000000.'.str_repeat('A',43),
    'https://evil.example/pagament/#v1.123.456.1800000000.'.str_repeat('A',43),
    'https://x@pay-dev.prisma.cat/pagament/#v1.123.456.1800000000.'.str_repeat('A',43),
    'https://pay-dev.prisma.cat:443/pagament/#v1.123.456.1800000000.'.str_repeat('A',43),
    'https://pay-dev.prisma.cat/pagament/?x=1#v1.123.456.1800000000.'.str_repeat('A',43),
    'https://pay-dev.prisma.cat/pagament/#invalid',
    'https://pay-dev.prisma.cat/confirmacio/#'.str_repeat('A',42),
    'https://pay-dev.prisma.cat/foo/bar',
    'https://pay-dev.prisma.cat/confirmacio/foo',
    'https://pay-dev.prisma.cat/pagament/##v1.123.456.1800000000.'.str_repeat('A',43),
];
foreach($bad as $n=>$url){
    $ok(IntranetPendingNoticePaymentLinkPolicy::inspect($url)['kind']==='UNRECOGNIZED',
        'unapproved URL rejected '.$n);
    $reject($url,'NOTICE_PAYMENT_EMAIL_URL_NOT_APPROVED');
}
putenv('SIF_ENV=preproduction');
$ok(IntranetPendingNoticePaymentLinkPolicy::inspect($uc106)['kind']==='UNRECOGNIZED',
    'DEV token cannot be repurposed in PRE');
echo $checks.' payment link policy checks PASS (no URL was signed or sent)'.PHP_EOL;
