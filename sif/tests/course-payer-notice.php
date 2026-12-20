<?php
declare(strict_types=1);
use Prisma\Sif\Service\{CoursePayerEvents,HistoricalPaymentAccess,PaymentAccessOtpService};
require_once dirname(__DIR__).'/src/autoload.php';

function noticeCheck(bool $ok):void {
    if (!$ok) throw new LogicException('Unexpected notice result');
}
function noticeRejected(Closure $issue,string $reason):void {
    try { $issue(); } catch (RuntimeException $e) {
        if ($e->getMessage() === $reason) return;
        throw $e;
    }
    throw new LogicException('Notice unexpectedly issued');
}
putenv('SIF_ENV=development');
foreach (['SIF_PAYER_V2_DEV','SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYER_EVENTS_DEV','SIF_PAYER_ROTATE_DEV',
    'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'] as $k) putenv($k.'=1');
foreach (['SIF_PAYER_LINK_SECRET','SIF_PAYMENT_ACCESS_OTP_SECRET','UC014_COURSE_CHECKOUT_HMAC_SECRET'] as $k)
    putenv($k.'='.bin2hex(random_bytes(32)));
function noticeDatabase(string $name):PDO {
    if (class_exists(PDO\Sqlite::class)) {
        $pdo=new PDO\Sqlite('sqlite::memory:');
        $pdo->createFunction('DATABASE',fn()=>$name);
    } else {
        $pdo=new PDO('sqlite::memory:');
        $pdo->sqliteCreateFunction('DATABASE',fn()=>$name);
    }
    return $pdo;
}
$db=noticeDatabase('sif_dev');
$web=noticeDatabase('web_dev');
$db->exec("ATTACH DATABASE ':memory:' AS information_schema;
 CREATE TABLE information_schema.tables(TABLE_SCHEMA TEXT,TABLE_NAME TEXT);
 INSERT INTO information_schema.tables VALUES('sif_dev','course_payer_event');
 CREATE TABLE payment_link_source_block(ID INTEGER,SOURCE_TYPE TEXT,SOURCE_ID TEXT,IDPAG INTEGER);
 CREATE TABLE course_payer_event(seq INTEGER PRIMARY KEY,enrollment_id INTEGER,idpag INTEGER,kind TEXT,
 operation TEXT,authorization_uuid TEXT,request_key TEXT,actor TEXT,reason TEXT,pending_cents INTEGER,
 entity_json TEXT,evidence_ref TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE payment_access_contact(SOURCE_TYPE TEXT,ID_INSC INTEGER,IDPAG INTEGER,STATUS TEXT,
 UUID_AUTHORIZATION TEXT,PAYER_NAME TEXT,PAYER_EMAIL TEXT,EMAIL_SHA256 TEXT)");
$web->exec("CREATE TABLE inscripcions(ID INTEGER,IDPAG INTEGER,TIPUS_INSC,`INSC CURS`,`ANY`,MES,CURS,CORREU,
 A_PAGAR,PAGAMENT,TIPUS_DESC,VALID_DESC,correu_pendent_inici,correu_pendent_inici_gen,NOM,COGNOMS,DNI);
 INSERT INTO inscripcions VALUES(8,9,'I','0','2026','12','A','student@example.org','100','40','','','1','0','Test','','');
 CREATE TABLE curs(`ANY`,MES,CURS,ESTAT);
 INSERT INTO curs VALUES('2026','12','A','1')");
$otp=new PaymentAccessOtpService($db,$web,[]);
$student=fn()=>$otp->noticeInvitation(8,9,hash('sha256','student@example.org'));
noticeCheck($student()===null);
$web->exec('ALTER TABLE inscripcions ADD COLUMN PAY_IDENTITY_EPOCH INTEGER NOT NULL DEFAULT 0');
$web->exec('UPDATE inscripcions SET PAY_IDENTITY_EPOCH=1 WHERE ID=8');
noticeRejected($student,'PAYMENT_OTP_CONTACT_REAUTHORIZATION_REQUIRED');
$match = new ReflectionMethod(PaymentAccessOtpService::class, 'grantMatches');
$claims = ['source'=>'CURS', 'id_insc'=>8, 'idpag'=>9];
$grant = $claims + ['verified_until'=>time()+60, 'contact_uuid'=>'auth1',
    'email_hash'=>hash('sha256','payer@example.org')];
$contact = ['uuid'=>'auth1', 'email_hash'=>$grant['email_hash']];
noticeCheck($match->invoke($otp,$grant,$claims,$contact)===true);
noticeCheck($match->invoke($otp,$grant,$claims,$contact+['identity_epoch'=>'1'])===false);
noticeCheck($match->invoke($otp,$grant+['identity_epoch'=>'1'],$claims,$contact+['identity_epoch'=>'1'])===true);
noticeCheck($match->invoke($otp,$grant+['identity_epoch'=>'1'],$claims,$contact+['identity_epoch'=>'2'])===false);
$db->prepare("INSERT INTO payment_access_contact VALUES('CURS',8,9,'ACTIVE','auth1','Centre','payer@example.org',?)")
   ->execute([hash('sha256','payer@example.org')]);
noticeRejected($student,'PAYMENT_NOTICE_RECIPIENT_CHANGED');
$db->beginTransaction();
CoursePayerEvents::rotate($db,['id_insc'=>8,'order'=>9,'request'=>str_repeat('a',32),'reason'=>'test','pending'=>6000],'actor','auth1');
$db->commit();
$issue=$student;
if (method_exists(HistoricalPaymentAccess::class,'issueEnrollmentInvitation')) {
    $issuer=new HistoricalPaymentAccess($web,$db,[]);
    $issue=fn()=>$issuer->issueEnrollmentInvitation(['enrollment_id'=>8,'idpag'=>9,'enrollment_type'=>'I',
        'student_email'=>'Student@example.org','edition_id'=>'2026A12','operation_id'=>'test',
        'total_cents'=>10000,'paid_cents'=>4000,'outstanding_cents'=>6000],'development');
    echo "Testing #2198 issuer\n";
}
noticeRejected($issue,'PAYMENT_NOTICE_RECIPIENT_CHANGED');
$db->prepare("UPDATE payment_access_contact SET PAYER_EMAIL='student@example.org',EMAIL_SHA256=?")
   ->execute([hash('sha256','student@example.org')]);
noticeCheck($issue()===CoursePayerEvents::url($db,9,'auth1'));
$db->beginTransaction();
CoursePayerEvents::revoke($db,8,9,'actor','test');
$db->commit();
noticeRejected($issue,'PAYMENT_NOTICE_LINK_INACTIVE');
putenv('SIF_PAYER_EVENTS_DEV=0');
noticeRejected($issue,'PAYMENT_NOTICE_LINK_INACTIVE');
echo "OK payer notice\n";
