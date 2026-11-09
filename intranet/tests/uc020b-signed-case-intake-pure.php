<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
require __DIR__.'/../app/SifInternalSensitiveDiscountIntakeClient.php';
$oldEnv=getenv('SIF_ENV');$oldFlag=getenv('SIF_UC020B_INTAKE_DEV_ENABLED');
$passed=0;$failed=0;
function ok(bool $check,string $label):void {global $passed,$failed;if($check){++$passed;echo '[PASS] '.$label.PHP_EOL;}else{++$failed;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function blocked(int $expected,callable $fn,string $label):void {
    try {$fn();ok(false,$label);}catch(\RuntimeException $e){ok($e->getCode()===$expected,$label);}
    catch(\Throwable $e){ok(false,$label.' unexpected '.$e::class);}
}
const URL='https://pay-dev.prisma.cat/api/discount-sensitive/intake.php';
const SECRET='this-is-a-synthetic-test-only-hmac-key-with-more-than-32-characters';
putenv('SIF_ENV=development');putenv('SIF_UC020B_INTAKE_DEV_ENABLED');
blocked(503,fn()=>new SifInternalSensitiveDiscountIntakeClient(URL,'synthetic-key',SECRET),'DEV feature disabled by default');
putenv('SIF_ENV=production');putenv('SIF_UC020B_INTAKE_DEV_ENABLED=1');
blocked(503,fn()=>new SifInternalSensitiveDiscountIntakeClient(URL,'synthetic-key',SECRET),'never active in production');
putenv('SIF_ENV=development');
blocked(503,fn()=>new SifInternalSensitiveDiscountIntakeClient('https://pay.prisma.cat/api/discount-sensitive/intake.php','key',SECRET),'production host refused');
blocked(503,fn()=>new SifInternalSensitiveDiscountIntakeClient('http://pay-dev.prisma.cat/api/discount-sensitive/intake.php','key',SECRET),'plain HTTP refused');
blocked(503,fn()=>new SifInternalSensitiveDiscountIntakeClient('https://pay-dev.prisma.cat/api/discount-evidence/manage.php','key',SECRET),'UC116 endpoint not silently reused');
blocked(503,fn()=>new SifInternalSensitiveDiscountIntakeClient(URL.'?actor=admin','key',SECRET),'query parameters refused');
blocked(503,fn()=>new SifInternalSensitiveDiscountIntakeClient(URL,'key','short'),'short secret refused');
$client=new SifInternalSensitiveDiscountIntakeClient(URL,'test-key',SECRET);
$payload=['action'=>'request','uuid_operation'=>'11111111-1111-4111-8111-111111111111',
    'subject_party_key'=>'BENEF:712','discount_type'=>'5','request_id'=>'22222222-2222-4222-8222-222222222222'];
$r=$client->prepare('secretary',['SECRETARIA'],$payload);
ok(is_string($r['body'])&&json_decode($r['body'],true) === $payload,'signed body keeps exact stable business request');
ok(count($r['headers'])===8,'all signed headers present');
$headers=[];
foreach($r['headers'] as $line){$parts=explode(': ',$line,2);if(count($parts)===2)$headers[$parts[0]]=$parts[1];}
ok(($headers['X-SIF-Actor-Id']??null)==='secretary','actor is signed');
ok(($headers['X-SIF-Actor-Roles']??null)==='SECRETARIA','roles are signed');
ok(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
    $headers['X-SIF-Request-Id']??'')===1,'fresh transport request UUID v4');
$canonical=implode("\n",[
    'POST','/api/discount-sensitive/intake.php',$headers['X-SIF-Timestamp'],
    $headers['X-SIF-Request-Id'],'secretary','SECRETARIA',hash('sha256',$r['body'])
]);
$clientSource=file_get_contents(__DIR__.'/../app/SifInternalSensitiveDiscountIntakeClient.php');
ok(is_string($clientSource)
    && str_contains($clientSource,"4[a-f0-9]{3}-[89ab][a-f0-9]{3}")
    && !str_contains($clientSource,"[a-f0-9-]{36}"),
    'returned SIF case identity is strictly UUIDv4, not any 36 hyphen characters');
ok(hash_equals(hash_hmac('sha256',$canonical,SECRET),$headers['X-SIF-Signature']??''),
    'HMAC matches InternalApiAuthenticator canonical contract');
$r2=$client->prepare('secretary',['SECRETARIA'],$payload);
$transport1=$headers['X-SIF-Request-Id'];$transport2='';
foreach($r2['headers'] as $header)if(str_starts_with($header,'X-SIF-Request-Id: '))$transport2=substr($header,18);
ok($transport1!==$transport2 && $r['body']===$r2['body'],
    'fresh transport id with same durable business key for replay');
blocked(401,fn()=>$client->prepare('secretary',['secretaria'],$payload),'lowercase untrusted role refused');
blocked(401,fn()=>$client->prepare('secretary',[],$payload),'missing actor roles refused');
blocked(401,fn()=>$client->prepare('', ['SECRETARIA'],$payload),'missing actor refused');
$bad=$payload;$bad['payment_enabled']=true;
blocked(422,fn()=>$client->prepare('secretary',['SECRETARIA'],$bad),'browser payment key not accepted');
$bad=$payload;$bad['private_reason']='personal';
blocked(422,fn()=>$client->prepare('secretary',['SECRETARIA'],$bad),'private cause cannot enter signed intake');
$bad=$payload;$bad['action']='approve';
blocked(422,fn()=>$client->prepare('secretary',['SECRETARIA'],$bad),'cannot transform request into approval');
if($oldEnv===false)putenv('SIF_ENV');else putenv('SIF_ENV='.$oldEnv);
if($oldFlag===false)putenv('SIF_UC020B_INTAKE_DEV_ENABLED');else putenv('SIF_UC020B_INTAKE_DEV_ENABLED='.$oldFlag);
echo 'UC020b signed intake client: '.$passed.' PASS / '.$failed.' FAIL'.PHP_EOL;
exit($failed?1:0);
