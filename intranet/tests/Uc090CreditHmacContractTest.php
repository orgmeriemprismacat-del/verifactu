<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/SifInternalLateDiscountCreditClient.php';
require_once dirname(__DIR__).'/UC090SecretaryCreditAccess.php';
$passes=0;
$ok=static function(bool $value,string $label)use(&$passes):void{
    if (!$value)throw new RuntimeException('UC090 credit HMAC FAIL '.$label);
    $passes++;
};
$reject=static function(callable $call,string $label)use($ok):void{
    try{$call();}catch(InvalidArgumentException|RuntimeException $e){$ok(true,$label);return;}
    throw new RuntimeException('Expected rejection '.$label);
};
putenv('SIF_ENV=development');
putenv('SIF_UC090_CREDIT_SETTLEMENT_DEV_ENABLED=0');
$reject(static fn()=>UC090SecretaryCreditAccess::assertEnabled(),'flag disabled by default');
putenv('SIF_UC090_CREDIT_SETTLEMENT_DEV_ENABLED=1');
UC090SecretaryCreditAccess::assertEnabled();$ok(true,'explicit DEV flag accepts');
$reject(static fn()=>new SifInternalLateDiscountCreditClient('invalid key!',str_repeat('a',32)),'bad signed key id');
$reject(static fn()=>new SifInternalLateDiscountCreditClient('key','short'),'no weak HMAC secret');
$client=new SifInternalLateDiscountCreditClient('key',str_repeat('s',40));
$p=['action'=>'preview','case_id'=>'UC090-CREDIT-TEST-1','holder_name'=>'Legal person'];
$a=$client->prepare('staff-id',['FACTURACIO','SECRETARIA'],$p);
$ok(json_decode($a['body'],true,8,JSON_THROW_ON_ERROR)===$p,'body signed without monetary inputs');
$headers=[];foreach($a['headers'] as $h){[$k,$v]=explode(': ',$h,2);$headers[$k]=$v;}
$ok(($headers['X-SIF-Actor-Id']??'')==='staff-id','HMAC binds actor identity');
$ok(($headers['X-SIF-Actor-Roles']??'')==='FACTURACIO,SECRETARIA','HMAC binds ordered trusted roles');
$ok(preg_match('/^[0-9a-f-]{36}$/D',$headers['X-SIF-Request-Id'])===1,'transport request uses UUID');
$signed=implode("\n",['POST','/api/late-discount/settle-credit.php',$headers['X-SIF-Timestamp'],
    $headers['X-SIF-Request-Id'],'staff-id','FACTURACIO,SECRETARIA',hash('sha256',$a['body'])]);
$ok(hash_equals(hash_hmac('sha256',$signed,str_repeat('s',40)),
    $headers['X-SIF-Signature']),'HMAC signs correct method/path/timestamp/body');
$reject(static fn()=>$client->prepare('staff-id',['not uppercase'],$p),'lowercase role cannot be signed');
$reject(static fn()=>$client->prepare('staff-id',[],$p),'empty authority fails');
$reject(static fn()=>$client->prepare('bad actor',['FACTURACIO'],$p),'malformed actor');
$reject(static fn()=>$client->prepare('staff-id',['FACTURACIO'],['action'=>'refund']),'no refund action');
$reject(static fn()=>$client->prepare('staff-id',['FACTURACIO'],array_replace($p,['holder_name'=>str_repeat('x',4100)])),'bounded request payload');
if(session_status()!==PHP_SESSION_ACTIVE){session_id('uc090-credit-tests');session_start();}
$csrf=UC090SecretaryCreditAccess::csrf();
$ok(preg_match('/^[a-f0-9]{64}$/D',$csrf)===1,'CSRF token full entropy hex');
UC090SecretaryCreditAccess::assertCsrf($csrf);$ok(true,'correct CSRF');
$reject(static fn()=>UC090SecretaryCreditAccess::assertCsrf('wrong'),'forged CSRF');
$ok(UC090SecretaryCreditAccess::csrf()===$csrf,'CSRF remains session bound');
session_write_close();
$reject(static fn()=>UC090SecretaryCreditAccess::assertCsrf($csrf),'missing active session rejected');
$ok($passes===19,'contract count');
echo "$passes PASS / 0 FAIL\n";
