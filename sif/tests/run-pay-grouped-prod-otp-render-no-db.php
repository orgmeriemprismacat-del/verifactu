<?php
declare(strict_types=1);
// No real database, network, SMTP, session or payment. Exercise both actual
// renderer copies in independent PHP runs using the real SIF source policy.
$root = dirname(__DIR__, 2);
$private = getenv('PRISMA_TEST_PRIVATE_MIRROR') === '1';
$base = $private ? $root . '/sif/private/checkout-release' : $root . '/web/app';
$checks=0;
function check(bool $okay, string $label): void {
    global $checks;
    if (!$okay) throw new RuntimeException('FAILED: ' . $label);
    $checks++;
}
function rejects(callable $fn, string $reason): void {
    try { $fn(); } catch (RuntimeException $error) {
        check($error->getMessage() === $reason && $error->getCode() === 503, 'classified ' . $reason);
        return;
    }
    throw new RuntimeException('Unqualified render admitted: ' . $reason);
}

$manifest=json_decode(file_get_contents($root.'/sif/private/checkout-release/release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
foreach (['PagamentGrupAutomatic.php','ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php','ajax/mostrar_pagina_pagament_grup_automatic.php'] as $name) {
    $mirror=$root.'/sif/private/checkout-release/'.$name;
    $entries=array_values(array_filter($manifest['files'],static fn($row) => $row['path']===$name));
    check(count($entries)===1 && hash_file('sha256',$mirror)===$entries[0]['sha256'],'manifest '.$name);
    $canonical=$root.'/web/'.(str_starts_with($name,'ajax/')?'public/':'app/').$name;
    if ($name==='PagamentGrupAutomatic.php') check(file_get_contents($canonical)===file_get_contents($mirror),'byte parity');
    else foreach ([$canonical,$mirror] as $entry) check(str_contains(file_get_contents($entry),"'GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY' => 'GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY'"),'diagnostic '.$entry);
}
require_once $base.'/PagamentGrupAutomatic.php';
require_once $base.'/Numero.php';
require_once $base.'/Text.php';
$env=[
    'SIF_ENV'=>'production',
    'SIF_PAYMENT_ACCESS_OTP_ENABLED'=>'1',
    'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED'=>'1',
    'SIF_PAYMENT_LINK_REVOCATION_ENABLED'=>'1',
    'SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'1',
    'SIF_NOTIFICATION_SMTP_ENABLED'=>'1',
    'SIF_AEAT_ENABLED'=>'0',
    'SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED'=>'1',
    'SIF_REDSYS_GROUP_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED'=>'1',
    'SIF_PAYMENT_ACCESS_OTP_SECRET'=>str_repeat('A',40),
    'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET'=>str_repeat('B',40),
    'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'=>str_repeat('C',40),
];
foreach($env as $key=>$value) putenv($key.'='.$value);
$klass=new ReflectionClass(PagamentGrupAutomatic::class);
$gate=$klass->getMethod('assertGroupedOtpRenderAvailable');
$invoke=static fn(string $type) => $gate->invoke(null,$type);
rejects(static fn()=>$invoke('P'),'GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY'); // no SIF loader
require_once $root.'/sif/src/autoload.php';
foreach(['P','G'] as $type) { $invoke($type); check(true,'qualified PROD '.$type); }
rejects(static fn()=>$invoke('X'),'GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY');
foreach(['SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','SIF_PAYMENT_ACCESS_OTP_SECRET','SIF_UC015_PACK_CHECKOUT_HMAC_SECRET','SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'] as $key) {
    putenv($key.'='.($env[$key]==='0'?'1':'0'));
    rejects(static fn()=>$invoke('P'),'GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY');
    putenv($key.'='.$env[$key]);
}
putenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=0');
$invoke('P'); check(true,'PACK independently admitted');
rejects(static fn()=>$invoke('G'),'GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY');
putenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=0');
$invoke('G'); check(true,'GRUP independently admitted');
rejects(static fn()=>$invoke('P'),'GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY');
putenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=1');
foreach(['development','preproduction'] as $environment) {
    putenv('SIF_ENV='.$environment); $invoke('P'); $invoke('G'); check(true,'existing '.$environment);
}
putenv('SIF_ENV=test'); rejects(static fn()=>$invoke('P'),'GROUPED_OTP_NOT_AVAILABLE_IN_THIS_ENVIRONMENT');
putenv('SIF_ENV=production');
putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0'); rejects(static fn()=>$invoke('G'),'GROUPED_OTP_NOT_AVAILABLE_IN_THIS_ENVIRONMENT');
putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
$render=$klass->getMethod('__mostrarPagamentTargeta');
foreach(['P'=>'Pack','G'=>'Grup'] as $type=>$route) {
    $entity=$klass->newInstanceWithoutConstructor();
    foreach(['tipusInsc'=>$type,'idpag'=>123456,'aPagar'=>new Numero('100.00'),'pagament'=>new Numero('20.00'),'fraccInsc'=>false,'dni'=>new Text('TESTPRIVATE123'),'email'=>new Text('private-test@example.invalid')] as $prop=>$val) {
        // fraccInsc is a legacy dynamic property in some PHP versions.
        if ($klass->hasProperty($prop)) $klass->getProperty($prop)->setValue($entity,$val);
        else $entity->$prop=$val;
    }
    unset($GLOBALS['prisma_fresh_confirmation_proof']);
    $html=$render->invoke($entity,2);
    check(str_contains($html,'prisma-pay-request-code') && str_contains($html,"data-otp-locked='1'"),'OTP displayed and locked '.$type);
    check(!str_contains($html,'TESTPRIVATE123') && !str_contains($html,'private-test@example.invalid'),'no PII '.$type);
    check(str_contains($html,'https://pay.prisma.cat/confirmarFacturacio'.$route.'/'),'canonical fiscal POST '.$type);
    $GLOBALS['prisma_fresh_confirmation_proof']=str_repeat('a',64);
    $fresh=$render->invoke($entity,2);
    check(str_contains($fresh,'prisma-fresh-confirmation-authorization')&&!str_contains($fresh,'prisma-pay-request-code'),'server-bound fresh rendering '.$type);
    check(!str_contains($fresh,'TESTPRIVATE123')&&!str_contains($fresh,'private-test@example.invalid'),'fresh PII not exposed '.$type);
    unset($GLOBALS['prisma_fresh_confirmation_proof']);
}
echo "Grouped PROD OTP renderer: ".$checks." PASS (".($private?'PAY private':'WEB canonical')."; offline)\n";
