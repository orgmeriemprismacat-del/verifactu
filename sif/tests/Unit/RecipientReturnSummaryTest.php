<?php
declare(strict_types=1);
// Synthetic billing session and mocked terminal status. No HTTP, bank or DB.
$root=dirname(__DIR__,2).'/private/checkout-release';
require $root.'/inc/RecipientScopedReturnContext.php';
require $root.'/inc/RecipientScopedBillingConfirmation.php';
foreach (['SIF_ENV=production','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0',
    'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=1','SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1',
    'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1','SIF_PAYMENT_ACCESS_OTP_ENABLED=1'] as $setting) putenv($setting);
foreach (['SIF_UC015_PACK_CHECKOUT_HMAC_SECRET','SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'] as $name)
    putenv($name.'='.str_repeat('fixture-',5));
$_SERVER['HTTP_HOST']='pay.prisma.cat';
$_SERVER['HTTP_ORIGIN']='https://pay.prisma.cat';
$n=0;
function checkReturn(bool $ok):void {
    global $n;
    if (!$ok) throw new LogicException('Return check '.($n+1));
    ++$n;
}
foreach (['PACK','GRUP'] as $type) {
    $_SERVER['REQUEST_METHOD']='POST';
    $token=$type==='PACK'?PackCheckoutToken::issue(42):GroupCheckoutToken::issue(42);
    $nonce=bin2hex(random_bytes(32));
    $hash=str_repeat('b',64);
    $GLOBALS['prisma_payment_verified_payer']['grouped_payment_access']=['scope_sha256'=>$hash];
    $scope=['source_type'=>$type,'idpag'=>42,'lines'=>[
        ['id_insc'=>7,'net_amount'=>'100.05','pending_amount'=>'80.04'],
        ['id_insc'=>8,'net_amount'=>'50.00','pending_amount'=>'50.00'],
    ]];
    session_name('PRISMA_BILLING');session_id('');session_start();
    $_COOKIE['PRISMA_BILLING']=session_id();
    $_SESSION['uc088_recipient_billing_v1'][$type.':42']=['scope'=>$scope,
        'expires_at'=>time()+600,'token_hash'=>hash('sha256',$token),'access_binding'=>$hash,
        'confirmed'=>['nonce_hash'=>hash('sha256',$nonce),'request'=>['idpag'=>42]]];
    session_write_close();
    $snapshot=null;
    $request=RecipientScopedBillingConfirmation::forLaunch($type,42,$token,$nonce,$snapshot);
    checkReturn($snapshot===$scope && $request===['idpag'=>42]);
    foreach (['30.02','80.04','130.04'] as $amount) {
        $intent=['source_type'=>$type,'idpag'=>42,'ds_order'=>'1234','expected_amount'=>$amount,
            'selected_inscription_ids'=>$amount==='130.04'?[7,8]:[7],
            'uuid_intent'=>bin2hex(random_bytes(4)).'-1234-4123-8123-123456789abc'];
        $view=RecipientScopedReturnContext::remember($intent,$token,$snapshot);
        $_COOKIE[session_name()]=session_id();
        $summary=static fn($state,$value,$verified=false)=>RecipientScopedReturnContext::summary(
            $view,['status'=>$state,'receipt_amount'=>$value,'retry_verified'=>$verified]);
        $expected=match($amount){
            '30.02'=>['paid'=>'50.03','pending'=>'50.02'],
            '80.04'=>['paid'=>'100.05','pending'=>'0.00'],
            default=>['paid'=>'150.05','pending'=>'0.00'],
        };
        checkReturn($summary('CONFIRMED',$amount)===$expected);
        checkReturn($summary('CONFIRMED',$amount)===$expected);
        checkReturn($summary('CONFIRMED','1.00')===null);
        checkReturn($summary('REJECTED',$amount)===['paid'=>'20.01','pending'=>$amount==='130.04'?'130.04':'80.04']);
        checkReturn($summary('CANCELLED',$amount,true)===$summary('REJECTED',$amount));
        foreach (['CANCELLED','PENDING','PROCESSING','REVIEW'] as $state) checkReturn($summary($state,$amount)===null);
    }
    $_SERVER['REQUEST_METHOD']='GET';
    $_SERVER['QUERY_STRING']='view='.$view;
    $_GET=['view'=>$view];
    ob_start();require $root.'/respostaPagamentReceptor.php';$html=ob_get_clean();
    checkReturn(!str_contains($html,'<form') && !str_contains($html,$token)
        && str_contains($html,'Import pagat') && str_contains($html,'Import pendent'));
}
echo "PASS $n recipient return checks\n";
