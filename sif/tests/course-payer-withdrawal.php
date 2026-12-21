<?php
declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CoursePayerEvents as Events;
use Prisma\Sif\Service\CoursePayerWithdrawal as Withdrawal;
require dirname(__DIR__).'/src/autoload.php';

function check(bool $ok):void { if (!$ok) throw new LogicException('Withdrawal assertion'); }
function rejected(Closure $f,int $expected=409):void {
    try { $f(); } catch (SifException $e) { check($e->getCode()===$expected); return; }
    throw new LogicException('Unexpected withdrawal');
}
foreach (['SIF_PAYER_V2_DEV','SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYER_EVENTS_DEV','SIF_PAYER_ROTATE_DEV','SIF_PAYER_V2_WRITE_DEV'] as $k)
    putenv($k.'=1');
putenv('SIF_ENV=development');
putenv('SIF_PAYER_LINK_SECRET='.str_repeat('s',32));
$db=new PDO('sqlite::memory:');
$db->exec("CREATE TABLE course_payer_withdrawal(request_key TEXT PRIMARY KEY, authorization_uuid TEXT,
 enrollment_id INTEGER,idpag INTEGER,actor TEXT,reason TEXT,digest TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE course_payer_event(seq INTEGER PRIMARY KEY,enrollment_id INTEGER,idpag INTEGER,kind TEXT,
 operation TEXT,authorization_uuid TEXT,request_key TEXT,actor TEXT,reason TEXT,pending_cents INTEGER,
 entity_json TEXT,evidence_ref TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(request_key,kind));
 CREATE TABLE payment_access_contact(SOURCE_TYPE TEXT,ID_INSC INTEGER,IDPAG INTEGER,STATUS TEXT,UUID_AUTHORIZATION TEXT,AUTHORIZED_BY TEXT)");
$uuid='10000000-0000-4000-8000-000000000001';
$db->prepare("INSERT INTO payment_access_contact VALUES('CURS',8,9,'ACTIVE',?,'actor')")->execute([$uuid]);
$cmd=['action'=>'WITHDRAW_ACCESS','id_insc'=>8,'order'=>9,'expected'=>$uuid,
    'scope_dni'=>hash('sha256','fixture-DNI'),'request'=>str_repeat('b',32),'reason'=>'Retirada'];
$assign=['profile'=>['entity'=>'5','company'=>'Centre','nif'=>'TEST','debt'=>true],'pending'=>6000,'paid'=>4000,
    'request'=>str_repeat('a',32),'id_insc'=>8,'order'=>9,'reason'=>'test'];
$db->beginTransaction();
Events::debt($db,$assign,'actor',$uuid);
Events::rotate($db,$assign,'actor',$uuid);
$db->commit();

$contact=['UUID_AUTHORIZATION'=>$uuid,'IDPAG'=>9];
Withdrawal::assertContact($cmd,[$contact]);
foreach ([[],[$contact,$contact],[['IDPAG'=>10]+$contact],[['UUID_AUTHORIZATION'=>'other']+$contact]] as $bad)
    rejected(fn()=>Withdrawal::assertContact($cmd,$bad));
foreach ([['reason'=>''],['expected'=>'other'],['request'=>'x'],['scope_dni'=>'raw'],['order'=>0],['profile'=>[]]] as $bad)
    rejected(fn()=>Withdrawal::validate($bad+$cmd),422);
check(!Withdrawal::hasReceipt($db,$cmd,'actor'));
rejected(fn()=>Withdrawal::record($db,$cmd,'actor'));

$db->beginTransaction();
$db->exec("UPDATE payment_access_contact SET STATUS='REVOKED'");
Withdrawal::record($db,$cmd,'actor');
check(Withdrawal::hasReceipt($db,$cmd,'actor'));
check(Events::summary($db,8,9)['link']==='REVOKE');
$db->rollBack();
check(!Withdrawal::hasReceipt($db,$cmd,'actor'));
check(Events::summary($db,8,9)['link']==='ROTATE');
check($db->query('SELECT STATUS FROM payment_access_contact')->fetchColumn()==='ACTIVE');

$db->beginTransaction();
$db->exec("UPDATE payment_access_contact SET STATUS='REVOKED'");
Withdrawal::record($db,$cmd,'actor');
$db->commit();
check(Withdrawal::hasReceipt($db,array_reverse($cmd,true),'actor'));
rejected(fn()=>Withdrawal::hasReceipt($db,$cmd,'other-actor'));
foreach ([['reason'=>'Different'],['order'=>10],['id_insc'=>18],['scope_dni'=>hash('sha256','other')]] as $bad)
    rejected(fn()=>Withdrawal::hasReceipt($db,$bad+$cmd,'actor'));
$state=Events::summary($db,8,9);
check($state['debt']['company']==='Centre' && $state['debt_pending_cents']===6000 && $state['link']==='REVOKE');
check($state['history'][0]['request_key']===$cmd['request']);
check(count(Withdrawal::history($db,8,9))===1 && Withdrawal::history($db,18,9)===[]);
check(!isset(Withdrawal::history($db,8,9)[0]['digest']));
putenv('SIF_PAYER_V2_WRITE_DEV=0');
check(Withdrawal::hasReceipt($db,$cmd,'actor')); // receipt recovery survives disabled writes
check(!Withdrawal::enabled());
putenv('SIF_PAYER_V2_WRITE_DEV=1');
// Legacy access with no versioned link: withdrawing must NOT invent a protected link event.
$legacy=['id_insc'=>18,'order'=>19,'request'=>str_repeat('c',32)]+$cmd;
$db->beginTransaction();
Withdrawal::record($db,$legacy,'actor');
$db->commit();
check(Withdrawal::hasReceipt($db,$legacy,'actor'));
check(Events::latest($db,19,'LINK')===null);
echo "PASS withdrawal receipt, actor/scope collision, exact contact, rollback, debt invariance and legacy isolation\n";
