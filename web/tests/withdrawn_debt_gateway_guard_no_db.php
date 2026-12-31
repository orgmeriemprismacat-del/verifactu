<?php
declare(strict_types=1);
// No real SIF client, database, HTTP, Redsys signature, or payment. Exercise
// the actual page and shared URL policies with an aborting call observer.
$web = dirname(__DIR__);
$repo = dirname($web);
$page = $web . '/public/pagina_deute_baixa_confirmar.php';
$mirror = $repo . '/sif/private/checkout-release/pagina_deute_baixa_confirmar.php';
$checks=0;
function check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new LogicException($label);
    ++$checks;
}
check(file_get_contents($page)===file_get_contents($mirror),'WEB and private PAY source parity');
$manifest=json_decode(file_get_contents($repo.'/sif/private/checkout-release/release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
$entries=array_values(array_filter($manifest['files'],static fn($e)=>$e['path']==='pagina_deute_baixa_confirmar.php'));
check(count($entries)===1 && $entries[0]['sha256']===hash_file('sha256',$page),'PAY manifest digest');
$root=sys_get_temp_dir().'/withdrawn-debt-guard-'.bin2hex(random_bytes(6));
mkdir($root.'/app/inc',0700,true);
mkdir($root.'/public',0700,true);
$testPage=$root.'/public/pagina_deute_baixa_confirmar.php';
copy($page,$testPage);
copy($web.'/app/PrismaWebLayout.php',$root.'/app/PrismaWebLayout.php');
foreach(['PrismaPayUrls.php','CourseRedsysGatewayGuard.php'] as $name)
    copy($web.'/app/inc/'.$name,$root.'/app/inc/'.$name);
file_put_contents($root.'/app/inc/apiRedsys.php','<?php // Signing intentionally unavailable to this test.');
file_put_contents($root.'/app/WithdrawnDebtPaySession.php', <<<'STUB'
<?php
final class WithdrawnDebtPaySession {
    public static function start(): void {}
    public static function requireSameOrigin(): void {}
    public static function token(): string {return 'offline-fixture';}
    public static function csrf(): string {return 'offline-csrf';}
    public static function billingHash(): string {return 'offline-fingerprint';}
}
STUB
);
file_put_contents($root.'/app/SifWithdrawnDebtCheckoutClient.php', <<<'STUB'
<?php
final class SifWithdrawnDebtCheckoutClient {
    public static int $calls=0;
    public function start(...$args): array {
        self::$calls++;
        throw new LogicException('STOP_BEFORE_ANY_SIF_OR_REDSYS_OPERATION');
    }
}
STUB
);
$base=[
    'SIF_ENV'=>'development',
    'SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED'=>'1',
    'REDSYS_GATEWAY_URL'=>'https://sis-t.redsys.es:25443/sis/realizarPago',
    'SIF_REDSYS_PAYMENT_URL'=>'',
    'SIF_REDSYS_EXPECTED_GATEWAY_HOST'=>'sis-t.redsys.es',
    'SIF_REDSYS_EXPECTED_PAY_HOST'=>'pay-dev.prisma.cat',
    'SIF_REDSYS_CALLBACK_URL'=>'https://pay-dev.prisma.cat/api/redsys/callback.php',
    'SIF_REDSYS_DIAGNOSTIC_LIVE'=>'0',
    'REDSYS_MERCHANT_CODE'=>'999999999',
    'REDSYS_MERCHANT_KEY'=>'offline-not-a-real-key',
    'REDSYS_TERMINAL'=>'1',
];
$before=[]; foreach ($base as $key=>$v) $before[$key]=getenv($key);
$oldPost=$_POST;$oldServer=$_SERVER;
$cases=[
    ['DEV canonical',[],1],
    ['TEST canonical',['SIF_ENV'=>'test','SIF_REDSYS_EXPECTED_PAY_HOST'=>'pay-test.prisma.cat','SIF_REDSYS_CALLBACK_URL'=>'https://pay-test.prisma.cat/api/redsys/callback.php'],1],
    ['PROD remains denied',['SIF_ENV'=>'production'],0],
    ['PRE remains denied',['SIF_ENV'=>'preproduction'],0],
    ['noncanonical env denied',['SIF_ENV'=>'dev'],0],
    ['disabled flag',['SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED'=>'0'],0],
    ['missing gateway',['REDSYS_GATEWAY_URL'=>''],0],
    ['missing expected host',['SIF_REDSYS_EXPECTED_GATEWAY_HOST'=>''],0],
    ['live gateway even with CURS exception',['REDSYS_GATEWAY_URL'=>'https://sis.redsys.es/sis/realizarPago','SIF_REDSYS_EXPECTED_GATEWAY_HOST'=>'sis.redsys.es','SIF_REDSYS_DIAGNOSTIC_LIVE'=>'1'],0],
    ['conflicting alternate gateway',['SIF_REDSYS_PAYMENT_URL'=>'https://sis.redsys.es/sis/realizarPago'],0],
    ['wrong gateway port',['REDSYS_GATEWAY_URL'=>'https://sis-t.redsys.es/sis/realizarPago'],0],
    ['wrong gateway path',['REDSYS_GATEWAY_URL'=>'https://sis-t.redsys.es:25443/other'],0],
    ['foreign PAY host even when callback agrees',['SIF_REDSYS_EXPECTED_PAY_HOST'=>'pay.prisma.cat','SIF_REDSYS_CALLBACK_URL'=>'https://pay.prisma.cat/api/redsys/callback.php'],0],
    ['callback foreign origin',['SIF_REDSYS_CALLBACK_URL'=>'https://pay-test.prisma.cat/api/redsys/callback.php'],0],
    ['callback wrong route',['SIF_REDSYS_CALLBACK_URL'=>'https://pay-dev.prisma.cat/other'],0],
    ['callback with port',['SIF_REDSYS_CALLBACK_URL'=>'https://pay-dev.prisma.cat:443/api/redsys/callback.php'],0],
    ['callback with query',['SIF_REDSYS_CALLBACK_URL'=>'https://pay-dev.prisma.cat/api/redsys/callback.php?x=1'],0],
    ['callback with userinfo',['SIF_REDSYS_CALLBACK_URL'=>'https://fixture@pay-dev.prisma.cat/api/redsys/callback.php'],0],
    ['missing merchant',['REDSYS_MERCHANT_CODE'=>''],0],
    ['missing key',['REDSYS_MERCHANT_KEY'=>''],0],
    ['invalid terminal',['REDSYS_TERMINAL'=>'1x'],0],
];
try {
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=['csrf_token'=>'offline-csrf','confirm_billing'=>'1','payer_name'=>'Fixture','payer_document'=>'TEST'];
    foreach($cases as [$label,$overrides,$expected]) {
        foreach(array_replace($base,$overrides) as $key=>$value) putenv($key.'='.$value);
        if (class_exists('SifWithdrawnDebtCheckoutClient',false)) SifWithdrawnDebtCheckoutClient::$calls=0;
        ob_start();
        try { include $testPage; } finally {$html=ob_get_clean();}
        check(SifWithdrawnDebtCheckoutClient::$calls===$expected,$label.' start call count');
        check(str_contains($html,'Aquest cobrament no està disponible')&&!str_contains($html,'Ds_MerchantParameters'),$label.' no form or payment');
    }
} finally {
    $_POST=$oldPost;$_SERVER=$oldServer;
    foreach($before as $key=>$value) putenv($value===false?$key:$key.'='.$value);
    foreach(['public/pagina_deute_baixa_confirmar.php','app/PrismaWebLayout.php','app/WithdrawnDebtPaySession.php','app/SifWithdrawnDebtCheckoutClient.php','app/inc/apiRedsys.php','app/inc/PrismaPayUrls.php','app/inc/CourseRedsysGatewayGuard.php'] as $file) unlink($root.'/'.$file);
    foreach(['public','app/inc','app'] as $dir) rmdir($root.'/'.$dir);
    rmdir($root);
}
echo "Withdrawn-debt WEB/PAY gateway and callback guard: {$checks} checks PASS; no network, signature, DB or payment\n";
