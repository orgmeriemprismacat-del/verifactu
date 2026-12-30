<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__).'/form-readonly.php';
require dirname(__DIR__).'/connection-check.php';
function ok(bool $pass):void{if(!$pass)throw new RuntimeException('check failed');}
putenv('SIF_ENV=development');
$c=['scope'=>'DEV','environment'=>'development','permit'=>null,'cron_hash'=>'','form_readonly'=>true,
    'user'=>'operator','password_hash'=>password_hash(str_repeat('x',24),PASSWORD_BCRYPT,['cost'=>4]),
    'form_binding'=>str_repeat('a',64)];
$get=['HTTPS'=>'on','HTTP_HOST'=>'pay-dev.prisma.cat','REQUEST_METHOD'=>'GET'];
$now=time();
$s=['migration_read_login'=>['user'=>'operator','binding'=>str_repeat('a',64),'expires'=>$now+900],'migration_read_csrf'=>str_repeat('b',64)];
ok(lotDevFormConfig($c)&&lotDevFormAuthorized($c,$get,$s,$now));
foreach([['form_readonly'=>false],['scope'=>'WEB'],['environment'=>'production'],['permit'=>['a']],['cron_hash'=>'test'],['form_binding'=>str_repeat('c',64)],['user'=>'cron-migracio']] as $x)
    ok(!lotDevFormAuthorized($x+$c,$get,$s,$now));
foreach([['HTTPS'=>'off'],['HTTP_HOST'=>'pay.prisma.cat'],['REQUEST_METHOD'=>'POST'],['QUERY_STRING'=>'x=1']] as $x)
    ok(!lotDevFormAuthorized($c,$x+$get,$s,$now));
ok(!lotDevFormAuthorized($c,$get,[],$now));
ok(!lotDevFormAuthorized($c,$get,$s,$now+900));
ok(!lotDevFormAuthorized($c,$get,$s,$now-1));
$post=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>'https://pay-dev.prisma.cat']+$get;
$a=['action'=>'login','token'=>str_repeat('b',64),'operator'=>'operator','password'=>str_repeat('x',24)];
ok(lotDevFormPost($post,$a,$s)&&lotDevFormPassword($c,$a));
ok(lotDevFormPost($post,['action'=>'logout']+$a,$s));
foreach(['inventory','preview','arm','armCron','next','pause','sample','survey'] as $action)
    ok(!lotDevFormPost($post,['action'=>$action]+$a,$s));
ok(!lotDevFormPost(['HTTP_ORIGIN'=>'https://web-dev.prisma.cat']+$post,$a,$s));
ok(!lotDevFormPost($post,['token'=>'mismatch']+$a,$s));
ok(!lotDevFormPassword($c,['operator'=>'other']+$a));
ok(!lotDevFormPassword($c,['password'=>str_repeat('y',24)]+$a));
ok(!lotDevFormPassword($c,['password'=>str_repeat('x',72).'y']+$a));
ok(lotDevConnectionCheck($c,$get,[])['web_dev']['read']==='NO_VERIFICAT');
putenv('SIF_ENV=production');
ok(!lotDevFormAuthorized($c,$get,$s,$now));
echo "DEV form read-only guards: PASS\n";
