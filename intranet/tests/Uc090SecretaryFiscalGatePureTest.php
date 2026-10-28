<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/UC090SecretaryFiscalAccess.php';
$pass=0;
$ok=static function(bool $condition,string $label)use(&$pass):void{
    if(!$condition)throw new RuntimeException('FAIL '.$label);++$pass;
};
$reject=static function(callable $call,int $expected,string $label)use($ok):void{
    try{$call();}catch(RuntimeException $e){$ok($e->getCode()===$expected,$label);return;}
    throw new RuntimeException('Expected rejection '.$label);
};
$env=getenv('SIF_ENV');$flag=getenv('SIF_UC090_FISCAL_DEV_ENABLED');
try {
    putenv('SIF_ENV=development');putenv('SIF_UC090_FISCAL_DEV_ENABLED');
    $reject(fn()=>UC090SecretaryFiscalAccess::assertEnabled(),503,'off by default');
    putenv('SIF_UC090_FISCAL_DEV_ENABLED=1');UC090SecretaryFiscalAccess::assertEnabled();$ok(true,'explicit DEV only');
    foreach(['production','preproduction','test',''] as $other){
        putenv('SIF_ENV='.$other);$reject(fn()=>UC090SecretaryFiscalAccess::assertEnabled(),503,'not enabled in '.$other);
    }
    $reject(fn()=>UC090SecretaryFiscalAccess::csrf(),401,'no session no csrf');
    ini_set('session.use_cookies','0');
    if(!session_start())throw new RuntimeException('test session unavailable');
    $csrf=UC090SecretaryFiscalAccess::csrf();
    $ok(preg_match('/^[a-f0-9]{64}$/D',$csrf)===1,'cryptographic CSRF token');
    $ok(UC090SecretaryFiscalAccess::csrf()===$csrf,'stable token for session');
    UC090SecretaryFiscalAccess::assertCsrf($csrf);$ok(true,'session token accepted');
    foreach([null,[],42,'',str_repeat('0',64)] as $bad){
        $reject(fn()=>UC090SecretaryFiscalAccess::assertCsrf($bad),403,'invalid token denied');
    }
    $_SESSION['csrf_uc090_approval']=str_repeat('a',64);
    $reject(fn()=>UC090SecretaryFiscalAccess::assertCsrf($_SESSION['csrf_uc090_approval']),403,'commercial token cannot confirm fiscal action');
    session_write_close();
    $reject(fn()=>UC090SecretaryFiscalAccess::assertCsrf($csrf),403,'closed session cannot reuse global session array');
} finally {
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);
    putenv($flag===false?'SIF_UC090_FISCAL_DEV_ENABLED':'SIF_UC090_FISCAL_DEV_ENABLED='.$flag);
}
echo "$pass PASS / 0 FAIL\n";
