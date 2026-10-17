<?php
declare(strict_types=1);
require dirname(__DIR__) . '/UC116SecretaryAccess.php';
require dirname(__DIR__) . '/Uc116CaseLookupClient.php';

$passed = 0;
function ensure(bool $ok, string $name): void {
    global $passed;
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    $passed++;
}
function denied(callable $fn, string $name): void {
    try { $fn(); }
    catch (RuntimeException $error) { ensure(true, $name); return; }
    throw new RuntimeException('FAIL: allowed ' . $name);
}

foreach (['', 'test', 'production', 'local'] as $env) {
    putenv('SIF_ENV=' . $env);
    putenv('SIF_UC116_SECRETARIA_ENABLED=1');
    denied(fn() => UC116SecretaryAccess::assertEnabled(), 'environment ' . $env);
}
putenv('SIF_ENV=development');
putenv('SIF_UC116_SECRETARIA_ENABLED=0');
denied(fn() => UC116SecretaryAccess::assertEnabled(), 'disabled in development');
putenv('SIF_UC116_SECRETARIA_ENABLED=1');
UC116SecretaryAccess::assertEnabled(); ensure(true, 'explicit development enabled');
foreach (['1','42','99999999999'] as $id) ensure(UC116SecretaryAccess::id($id)>0, 'id valid');
foreach (['0','01','-3','abc','1.1','', '123456789012'] as $id) {
    denied(fn() => UC116SecretaryAccess::id($id), 'invalid id');
}
denied(fn() => UC116SecretaryAccess::id(42), 'integer form invalid');
putenv('SIF_UC116_INTRANET_ORIGIN=https://intranet-dev.prisma.cat');
$_SERVER['HTTP_HOST']='intranet-dev.prisma.cat';
$_SERVER['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';
$_SERVER['HTTP_ORIGIN']='https://intranet-dev.prisma.cat';
UC116SecretaryAccess::assertSameOrigin();ensure(true,'same origin');
foreach (['http://intranet-dev.prisma.cat', 'https://attacker.invalid',
    'https://intranet.prisma.cat.attacker.invalid'] as $origin) {
    $_SERVER['HTTP_ORIGIN']=$origin;
    denied(fn()=>UC116SecretaryAccess::assertSameOrigin(),'reject cross-origin');
}
$_SERVER['HTTP_ORIGIN']='https://intranet-dev.prisma.cat';
$_SERVER['HTTP_X_REQUESTED_WITH']='';
denied(fn()=>UC116SecretaryAccess::assertSameOrigin(),'reject non-XHR');
$_SERVER['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
$csrf=UC116SecretaryAccess::csrf();
ensure(preg_match('/^[a-f0-9]{64}$/D',$csrf)===1,'csrf generated');
UC116SecretaryAccess::assertCsrf($csrf);ensure(true,'csrf same');
denied(fn()=>UC116SecretaryAccess::assertCsrf(str_repeat('0',64)),'csrf other');
$client=new Uc116CaseLookupClient('key-1',str_repeat('S',32),'development');
$a=$client->prepare('SECRETARIA',['SECRETARIA'],['action'=>'lookup','id_insc'=>42]);
$b=$client->prepare('SECRETARIA',['SECRETARIA'],['action'=>'lookup','id_insc'=>42]);
ensure($a['url']==='https://pay-dev.prisma.cat/api/discount-evidence/case.php','PAY DEV host');
ensure($a['headers']!==$b['headers'],'nonce fresh');
$headers=[];
foreach($a['headers'] as $line){[$k,$v]=explode(': ',$line,2);$headers[$k]=$v;}
$canonical=implode("\n",['POST','/api/discount-evidence/case.php',
    $headers['X-SIF-Timestamp'],$headers['X-SIF-Request-Id'],
    $headers['X-SIF-Actor-Id'],$headers['X-SIF-Actor-Roles'],hash('sha256',$a['body'])]);
ensure(hash_equals($headers['X-SIF-Signature'],hash_hmac('sha256',$canonical,str_repeat('S',32))),'HMAC exact');
denied(fn()=>new Uc116CaseLookupClient('key-1',str_repeat('S',32),'production'),'no production client');
denied(fn()=>$client->prepare('SECRETARIA',['SECRETARIA'],['action'=>'unknown']),'invalid action');
echo "UC116 secretary secure boundary: {$passed} PASS / 0 FAIL\n";