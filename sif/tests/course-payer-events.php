<?php
declare(strict_types=1);
use Prisma\Sif\Service\CoursePayerEvents as Events;
use Prisma\Sif\Exception\SifException;
require_once dirname(__DIR__).'/src/autoload.php';

function payerAssert(bool $ok):void {if (!$ok) throw new LogicException('Payer assertion failed');}
function payerDenied(Closure $f):void {
    try {$f();} catch (SifException $e) {return;}
    throw new LogicException('Unexpected payer authorization');
}
foreach (['SIF_PAYER_V2_DEV','SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYER_EVENTS_DEV','SIF_PAYER_ROTATE_DEV'] as $k) putenv($k.'=1');
putenv('SIF_ENV=development');
putenv('SIF_PAYER_LINK_SECRET='.bin2hex(random_bytes(32)));
$db=new PDO('sqlite::memory:');
$db->exec("CREATE TABLE course_payer_event(seq INTEGER PRIMARY KEY,enrollment_id INTEGER,idpag INTEGER,kind TEXT,
 operation TEXT,authorization_uuid TEXT,request_key TEXT,actor TEXT,reason TEXT,pending_cents INTEGER,
 entity_json TEXT,evidence_ref TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(request_key,kind));
 CREATE TABLE payment_access_contact(SOURCE_TYPE TEXT,ID_INSC INTEGER,IDPAG INTEGER,STATUS TEXT,UUID_AUTHORIZATION TEXT,AUTHORIZED_BY TEXT);
 INSERT INTO payment_access_contact VALUES('CURS',8,9,'ACTIVE','auth1','actor')");
$cmd=['profile'=>['entity'=>'5','company'=>'Centre','nif'=>'TEST','debt'=>true],'pending'=>6000,'paid'=>4000,
    'request'=>str_repeat('a',32),'id_insc'=>8,'order'=>9,'reason'=>'test'];
$ok=static fn($db,$scope)=>$scope+['authorized'=>true,'evidence_ref'=>'test-proof'];
payerAssert(Events::admit($db,9,'legacy')===null);
$db->beginTransaction();
Events::rotate($db,$cmd,'actor','auth1');
payerDenied(fn()=>Events::debt($db,$cmd,'actor','auth1',fn($db,$scope)=>['pending_cents'=>10000]+$ok($db,$scope)));
$db->rollBack();
payerAssert(Events::latest($db,9,'LINK')===null);
$db->beginTransaction();
payerDenied(fn()=>Events::debt($db,$cmd,'other-actor','auth1'));
payerDenied(fn()=>Events::debt($db,$cmd,'actor','wrong-auth'));
payerDenied(fn()=>Events::debt($db,['id_insc'=>99]+$cmd,'actor','auth1'));
$db->exec("INSERT INTO payment_access_contact VALUES('CURS',8,99,'ACTIVE','other','other')");
payerDenied(fn()=>Events::debt($db,$cmd,'actor','auth1'));
$db->exec("DELETE FROM payment_access_contact WHERE UUID_AUTHORIZATION='other'");
payerAssert(Events::latest($db,9,'DEBT')===null);
Events::debt($db,$cmd,'actor','auth1');
payerAssert(Events::latest($db,9,'DEBT')['evidence_ref']===null);
Events::rotate($db,$cmd,'actor','auth1');
$db->commit();
$first=parse_url(Events::url($db,9,'auth1'),PHP_URL_FRAGMENT);
payerAssert(Events::admit($db,9,$first)==='auth1');
payerDenied(fn()=>Events::admit($db,9,'legacy'));
$otp=new Prisma\Sif\Service\PaymentAccessOtpService($db,$db,[]);
$check=new ReflectionMethod($otp,'assertInvitation');
$claims=['id_insc'=>8,'idpag'=>9];
Prisma\Sif\Service\PaymentAccessOtpService::admitInvitation($db,9,$first);
$check->invoke($otp,$claims,'auth1');
payerDenied(fn()=>Events::admit($db,10,$first));
$db->beginTransaction();
$cmd['request']=str_repeat('b',32);
$cmd['profile']['company']='Second';
$cmd['pending']=5000;
$cmd['paid']=5000;
$db->exec("UPDATE payment_access_contact SET UUID_AUTHORIZATION='auth2'");
Events::debt($db,$cmd,'actor','auth2',$ok);
Events::rotate($db,$cmd,'actor','auth2');
$db->commit();
$second=parse_url(Events::url($db,9,'auth2'),PHP_URL_FRAGMENT);
payerDenied(fn()=>Events::admit($db,9,$first));
payerAssert(Events::admit($db,9,$second)==='auth2');
try { $check->invoke($otp,$claims,'auth2'); throw new LogicException('Stale session accepted'); }
catch (RuntimeException $error) { payerAssert($error->getCode()===403); }
Prisma\Sif\Service\PaymentAccessOtpService::admitInvitation($db,9,$second);
$check->invoke($otp,$claims,'auth2');
// A new link with the same authorization must invalidate the old admission.
$db->beginTransaction();
$cmd['request']=str_repeat('d',32);
Events::rotate($db,$cmd,'actor','auth2');
$db->commit();
$third=parse_url(Events::url($db,9,'auth2'),PHP_URL_FRAGMENT);
payerDenied(fn()=>Events::admit($db,9,$second));
try { $check->invoke($otp,$claims,'auth2'); throw new LogicException('Stale same-UUID session accepted'); }
catch (RuntimeException $error) { payerAssert($error->getCode()===403); }
Prisma\Sif\Service\PaymentAccessOtpService::admitInvitation($db,9,$third);
$check->invoke($otp,$claims,'auth2');
// Expire the browser admission without waiting for the real TTL.
$sessionOpen=new ReflectionMethod($otp,'openSession');
$sessionOpen->invoke(null);
$_SESSION['payer_version'][9][1]=time()-1;
session_write_close();
try { $check->invoke($otp,$claims,'auth2'); throw new LogicException('Expired invitation session accepted'); }
catch (RuntimeException $error) { payerAssert($error->getCode()===403 && $error->getMessage()==='PAYMENT_OTP_LINK_REVOKED'); }
Prisma\Sif\Service\PaymentAccessOtpService::admitInvitation($db,9,$third);
$check->invoke($otp,$claims,'auth2');
$matches=new ReflectionMethod($otp,'grantMatches');
$version=(int)Events::current($db,9)['seq'];
$scope=$claims+['source'=>'CURS'];
$contact=['uuid'=>'auth2','email_hash'=>'hash','invitation_seq'=>$version];
$grant=$scope+['verified_until'=>time()+60,'contact_uuid'=>'auth2','email_hash'=>'hash','invitation_seq'=>$version];
payerAssert($matches->invoke($otp,$grant,$scope,$contact));
payerAssert(!$matches->invoke($otp,['invitation_seq'=>$version-1]+$grant,$scope,$contact));
payerAssert(!$matches->invoke($otp,['verified_until'=>time()-1]+$grant,$scope,$contact));
session_start();
$_SESSION['payer_version'][9][1]=time()-1;
session_write_close();
try { $check->invoke($otp,$claims,'auth2'); throw new LogicException('Expired invitation session accepted'); }
catch (RuntimeException $error) { payerAssert($error->getCode()===403); }
Prisma\Sif\Service\PaymentAccessOtpService::admitInvitation($db,9,$third);
$check->invoke($otp,$claims,'auth2');
$summary=Events::summary($db,8,9);
payerAssert($summary['debt']['company']==='Second' && $summary['debt_pending_cents']===5000);
$debts=array_values(array_filter($summary['history'],static fn($r)=>$r['kind']==='DEBT'));
payerAssert($debts[0]['entity']['company']==='Second' && $debts[1]['entity']['company']==='Centre');
payerAssert($debts[0]['request_key']===str_repeat('b',32) && !isset($debts[0]['evidence_ref']));
$db->beginTransaction();
payerDenied(fn()=>Events::debt($db,['pending'=>6000,'request'=>str_repeat('e',32)]+$cmd,'actor','auth2'));
$db->rollBack();
// A failed replacement with an explicit optional mandate is atomic.
$db->beginTransaction();
$db->exec("UPDATE payment_access_contact SET UUID_AUTHORIZATION='auth3'");
payerDenied(fn()=>Events::debt($db,['request'=>str_repeat('e',32)]+$cmd,'actor','auth3',static fn()=>[]));
$db->rollBack();
payerAssert(Events::summary($db,8,9)['debt']['company']==='Second');
payerAssert(Events::admit($db,9,$third)==='auth2');
$db->beginTransaction();
$cmd['profile']['release']=true;
$cmd['profile']['debt']=false;
$cmd['request']=str_repeat('c',32);
Events::debt($db,$cmd,'actor','auth2');
Events::revoke($db,8,9,'actor','reason');
$db->commit();
payerDenied(fn()=>Events::admit($db,9,$third));
$state=Events::summary($db,8,9);
payerAssert($state['debt']===null && $state['history'][1]['entity']['company']==='Second' && array_column($state['history'],'operation')===['REVOKE','RELEASE','ROTATE','ROTATE','REPLACE','ROTATE','ASSIGN']);
// Disabling rotation must not resurrect a revoked link.
putenv('SIF_PAYER_ROTATE_DEV=0');
try {
    payerAssert(!Events::canRotate());
    payerDenied(fn()=>Events::admit($db,9,$third));
    payerDenied(fn()=>Events::admit($db,9,'legacy'));
    payerDenied(fn()=>$check->invoke($otp,$claims,'auth2'));
} finally {
    putenv('SIF_PAYER_ROTATE_DEV=1');
}
// Emulate only MySQL metadata discovery in the isolated SQLite fixture.
$db->exec("ATTACH DATABASE ':memory:' AS information_schema");
$db->sqliteCreateFunction('DATABASE',static fn()=>'fixture',0);
$db->exec("CREATE TABLE information_schema.tables(table_schema TEXT,table_name TEXT);
 INSERT INTO information_schema.tables VALUES('fixture','course_payer_event')");
putenv('SIF_PAYER_EVENTS_DEV=0');
try {
    payerAssert(!Events::enabled() && Events::enforce($db));
    payerAssert(Events::latest($db,9,'LINK')['operation']==='REVOKE');
    payerAssert(Events::latest($db,9,'DEBT')['operation']==='RELEASE');
    payerAssert(Events::summary($db,8,9)['history'][1]['operation']==='RELEASE');
    payerDenied(fn()=>Events::admit($db,9,$third));
    payerDenied(fn()=>Events::admit($db,9,'legacy'));
    payerDenied(fn()=>$check->invoke($otp,$claims,'auth2'));
    payerAssert(Events::admit($db,10,'legacy')===null);
} finally {
    putenv('SIF_PAYER_EVENTS_DEV=1');
}
// A new scope can be assigned without an extra mandate; OTP revocation
// must not implicitly release that responsibility.
$db->exec("INSERT INTO payment_access_contact VALUES('CURS',18,19,'ACTIVE','auth19','actor')");
$other=['id_insc'=>18,'order'=>19,'request'=>str_repeat('f',32),'profile'=>['entity'=>'5','company'=>'Centre','nif'=>'TEST','debt'=>true]]+$cmd;
$db->beginTransaction();
Events::debt($db,$other,'actor','auth19');
Events::rotate($db,$other,'actor','auth19');
Events::revoke($db,18,19,'actor','OTP withdrawn');
$db->commit();
payerAssert(Events::summary($db,18,19)['debt']['company']==='Centre');
payerAssert(Events::summary($db,18,19)['link']==='REVOKE');
payerAssert(Events::summary($db,8,9)['debt']===null);
echo "PASS administrative debt without extra mandate, optional mandate, rotation, scope, rollback and revocation\n";
