<?php

declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\Uc130CheckoutLaunch;

$checks=0;
function launchCheck(bool $pass,string $message): void {
    global $checks; ++$checks;
    if(!$pass) throw new RuntimeException('FAIL '.$message);
}
function launchReject(callable $operation,string $message): void {
    try {$operation();} catch(Prisma\Sif\Exception\SifException|InvalidArgumentException|RuntimeException) {
        launchCheck(true,$message); return;
    }
    throw new RuntimeException('FAIL accepted '.$message);
}
$secret=str_repeat('synthetic-uc130-launch-',3);
$launch=new Uc130CheckoutLaunch($secret,'https://pay-dev.prisma.cat');
$root=dirname(__DIR__).'/private/checkout-release';
$returnView=str_repeat('a',32);
foreach([
    'SIF_ENV'=>'development','REDSYS_MERCHANT_CODE'=>'999008881',
    'REDSYS_MERCHANT_KEY'=>'synthetic-sdk-key-only','REDSYS_TERMINAL'=>'001',
    'SIF_REDSYS_CALLBACK_URL'=>'https://pay-dev.prisma.cat/api/redsys/callback.php',
    'SIF_REDSYS_EXPECTED_PAY_HOST'=>'pay-dev.prisma.cat',
    'SIF_REDSYS_EXPECTED_GATEWAY_HOST'=>'sis-t.redsys.es',
    'REDSYS_GATEWAY_URL'=>'https://sis-t.redsys.es:25443/sis/realizarPago',
] as $key=>$value) putenv($key.'='.$value);
$resolved=['intent'=>['IDPAG'=>'501','DS_ORDER'=>'130012345678','EXPECTED_AMOUNT'=>'75.01','TERMINAL'=>'001'],
    'snapshot'=>['inscription'=>['ID'=>101,'IDPAG'=>501,'A_PAGAR'=>'80.00'],
        'declared_payer'=>['name'=>'Synthetic payer'],
        'course'=>['CURS'=>'Synthetic course'],
        'payment'=>['idpag'=>501,'amount'=>'75.01','fractional'=>false],
        'uc130_checkout'=>['requested_cents'=>7501],
        'uc130_commercial_snapshot'=>['lines'=>[['commercial_cents'=>7501,'course_edition'=>'Synthetic edition']]]]];
$form=$launch->bankForm($resolved,$root,$returnView);
launchCheck($form['action']==='https://sis-t.redsys.es:25443/sis/realizarPago','DEV only uses official Redsys test gateway');
launchCheck($form['fields']['Ds_SignatureVersion']==='HMAC_SHA512_V2','native canonical signature version');
$parameters=json_decode(base64_decode(strtr($form['fields']['Ds_MerchantParameters'],'-_','+/')),true,64,JSON_THROW_ON_ERROR);
launchCheck($parameters['DS_MERCHANT_AMOUNT']===7501,'75.01 owner amount overrides historical 80.00 without changing history');
launchCheck($parameters['DS_MERCHANT_ORDER']==='130012345678','literal persisted order preserved');
launchCheck($parameters['DS_MERCHANT_MERCHANTDATA']==='UC014I501A7501F0','original IDPAG retained in native callback metadata');
launchCheck($parameters['DS_MERCHANT_MERCHANTURL']==='https://pay-dev.prisma.cat/api/redsys/callback.php','canonical SIF callback retained');
launchCheck($parameters['DS_MERCHANT_URLOK']==='https://pay-dev.prisma.cat/respostaOkPagamentAutomatic.php?view='.$returnView,'native session-held return selector retained');
launchCheck(!str_contains($parameters['DS_MERCHANT_URLOK'],'501')&&!str_contains($parameters['DS_MERCHANT_URLOK'],'130012345678'),'return URL contains no order or original IDPAG');
$derived=openssl_encrypt('130012345678','aes-128-cbc',substr('synthetic-sdk-key-only',0,16),OPENSSL_RAW_DATA,str_repeat("\0",16));
$expected=rtrim(strtr(base64_encode(hash_hmac('sha512',$form['fields']['Ds_MerchantParameters'],base64_encode($derived),true)),'+/','-_'),'=');
launchCheck(hash_equals($expected,$form['fields']['Ds_Signature']),'SDK form HMAC verifies independently without contacting bank');
$fraction=$resolved; $fraction['intent']['EXPECTED_AMOUNT']='25.01';
$fraction['snapshot']['payment']['amount']='25.01'; $fraction['snapshot']['payment']['fractional']=true;
$fraction['snapshot']['uc130_checkout']['requested_cents']=2501;
$fractionForm=$launch->bankForm($fraction,$root,$returnView);
$p=json_decode(base64_decode(strtr($fractionForm['fields']['Ds_MerchantParameters'],'-_','+/')),true,64,JSON_THROW_ON_ERROR);
launchCheck($p['DS_MERCHANT_AMOUNT']===2501&&$p['DS_MERCHANT_MERCHANTDATA']==='UC014I501A2501F1','remaining legitimate fraction uses its own exact expected amount');
$lastFraction=$resolved; $lastFraction['snapshot']['payment']['fractional']=true;
$lastForm=$launch->bankForm($lastFraction,$root,$returnView);
$last=json_decode(base64_decode(strtr($lastForm['fields']['Ds_MerchantParameters'],'-_','+/')),true,64,JSON_THROW_ON_ERROR);
launchCheck($last['DS_MERCHANT_MERCHANTDATA']==='UC014I501A7501F1','final full-balance fraction retains canonical frozen fractional marker');
$badAmount=$resolved; $badAmount['intent']['EXPECTED_AMOUNT']='74.00';
launchReject(fn()=>$launch->bankForm($badAmount,$root,$returnView),'bank amount cannot differ from frozen payment');
$badRequested=$resolved; $badRequested['snapshot']['uc130_checkout']['requested_cents']=7400;
launchReject(fn()=>$launch->bankForm($badRequested,$root,$returnView),'bank amount cannot differ from exact frozen request cents');
launchReject(fn()=>new Uc130CheckoutLaunch($secret,'https://pay.prisma.cat'),'production origin is unavailable');
launchReject(fn()=>new Uc130CheckoutLaunch($secret,'https://evil.invalid'),'arbitrary launch origin is unavailable');
putenv('REDSYS_GATEWAY_URL=https://sis.redsys.es/sis/realizarPago');
launchReject(fn()=>$launch->bankForm($resolved,$root,$returnView),'DEV cannot redirect to live bank');
putenv('REDSYS_GATEWAY_URL=https://sis-t.redsys.es:25443/sis/realizarPago');
putenv('SIF_REDSYS_CALLBACK_URL=https://pay.prisma.cat/api/redsys/callback.php');
launchReject(fn()=>$launch->bankForm($resolved,$root,$returnView),'cross-environment callback rejected');
putenv('SIF_REDSYS_CALLBACK_URL=https://pay-dev.prisma.cat/api/redsys/callback.php');
putenv('REDSYS_TERMINAL=002');
launchReject(fn()=>$launch->bankForm($resolved,$root,$returnView),'different merchant terminal rejected');
putenv('REDSYS_TERMINAL=001'); putenv('REDSYS_MERCHANT_KEY=');
launchReject(fn()=>$launch->bankForm($resolved,$root,$returnView),'missing bank secret fails closed');
launchReject(fn()=>$launch->bankForm($resolved,$root,'not-a-return-view'),'invalid return selector rejected');

putenv('SIF_ENV=preproduction');
putenv('REDSYS_MERCHANT_KEY=synthetic-sdk-key-only');
putenv('SIF_REDSYS_CALLBACK_URL=https://pay-pre.prisma.cat/api/redsys/callback.php');
putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-pre.prisma.cat');
$pre=new Uc130CheckoutLaunch($secret,'https://pay-pre.prisma.cat');
$preForm=$pre->bankForm($resolved,$root,$returnView);
$preParameters=json_decode(base64_decode(strtr($preForm['fields']['Ds_MerchantParameters'],'-_','+/')),true,64,JSON_THROW_ON_ERROR);
launchCheck($preForm['action']==='https://sis-t.redsys.es:25443/sis/realizarPago','PRE keeps the sandbox gateway');
launchCheck($preParameters['DS_MERCHANT_AMOUNT']===7501,'PRE preserves the frozen exact amount');
launchCheck($preParameters['DS_MERCHANT_MERCHANTURL']==='https://pay-pre.prisma.cat/api/redsys/callback.php','PRE callback stays on PRE');
launchCheck($preParameters['DS_MERCHANT_URLOK']==='https://pay-pre.prisma.cat/respostaOkPagamentAutomatic.php?view='.$returnView,'PRE return stays on PRE');
launchReject(fn()=>new Uc130CheckoutLaunch($secret,'https://pay-dev.prisma.cat'),'PRE rejects the DEV origin');
putenv('SIF_REDSYS_CALLBACK_URL=https://pay-dev.prisma.cat/api/redsys/callback.php');
launchReject(fn()=>$pre->bankForm($resolved,$root,$returnView),'PRE rejects a DEV callback');
putenv('SIF_REDSYS_CALLBACK_URL=https://pay-pre.prisma.cat/api/redsys/callback.php');
putenv('REDSYS_GATEWAY_URL=https://sis.redsys.es/sis/realizarPago');
launchReject(fn()=>$pre->bankForm($resolved,$root,$returnView),'PRE rejects live Redsys');
putenv('SIF_ENV=production');
launchReject(fn()=>$pre->bankForm($resolved,$root,$returnView),'PRE launch support does not enable production');
echo "PASS UC130 native checkout launch: {$checks} offline checks; no bank calls\n";
