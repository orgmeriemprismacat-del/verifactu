<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/UC116SecretaryAccess.php';
$pass=0;
function ok(bool $v,string $m):void{global $pass;if(!$v)throw new RuntimeException('FAIL '.$m);$pass++;}
function denied(callable $fn,string $m):void{try{$fn();}catch(Throwable){ok(true,$m);return;}throw new RuntimeException('Accepted '.$m);}
putenv('SIF_ENV=development');putenv('SIF_UC116_SECRETARY_DEV_ENABLED=0');
denied(fn()=>UC116SecretaryAccess::assertEnabled(),'disabled by default');
putenv('SIF_UC116_SECRETARY_DEV_ENABLED=1');UC116SecretaryAccess::assertEnabled();ok(true,'explicit dev flag');
putenv('SIF_ENV=production');denied(fn()=>UC116SecretaryAccess::assertEnabled(),'production denied');
putenv('SIF_ENV=development');
session_start();
$token=UC116SecretaryAccess::csrf();ok(preg_match('/^[a-f0-9]{64}$/D',$token)===1,'csrf generated');
ok(UC116SecretaryAccess::csrf()===$token,'csrf stable');UC116SecretaryAccess::assertCsrf($token);ok(true,'csrf accepted');
denied(fn()=>UC116SecretaryAccess::assertCsrf(str_repeat('f',64)),'csrf rejected');
$id='12345678-1234-4234-8234-123456789012';
ok(UC116SecretaryAccess::validation($id)===$id,'valid evidence UUID');
denied(fn()=>UC116SecretaryAccess::validation('../file'),'path rejected');
denied(fn()=>UC116SecretaryAccess::validation('bad'),'random id rejected');
echo "UC116 secretary session gate: $pass PASS / 0 FAIL\n";
