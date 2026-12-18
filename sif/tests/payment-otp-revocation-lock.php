<?php
declare(strict_types=1);

use Prisma\Sif\Service\CoursePayerEvents;
use Prisma\Sif\Service\PaymentAccessOtpService;

require_once dirname(__DIR__).'/src/autoload.php';

/** Isolated regression: emulate named locks and the interleaving, not MySQL's lock engine. */
final class PaymentOtpRevocationFixture extends PDO
{
    public ?Closure $beforeLock = null;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_starts_with($query, 'SELECT GET_LOCK(') && $this->beforeLock !== null) {
            $callback = $this->beforeLock;
            $this->beforeLock = null;
            $callback();
        }
        // SQLite cannot parse FOR UPDATE; real row-lock contention needs MySQL.
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

function otpLockAssert(bool $ok, string $message): void
{
    if (!$ok) throw new LogicException($message);
}
function otpLockDenied(Closure $operation, int $code, string $message): void
{
    try {
        $operation();
    } catch (RuntimeException $error) {
        otpLockAssert($error->getCode() === $code && $error->getMessage() === $message,
            'Unexpected OTP error: '.$error->getMessage());
        return;
    }
    throw new LogicException('Expected OTP denial: '.$message);
}

putenv('SIF_ENV=development');
foreach (['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYER_V2_DEV','SIF_PAYER_EVENTS_DEV'] as $flag) {
    putenv($flag.'=1');
}
putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=0');
putenv('SIF_PAYER_LINK_SECRET='.str_repeat('l',32));
putenv('SIF_PAYMENT_ACCESS_OTP_SECRET='.str_repeat('o',32));
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('c',32));

$db = new PaymentOtpRevocationFixture('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE course_payer_event(seq INTEGER PRIMARY KEY,enrollment_id INTEGER,idpag INTEGER,
    kind TEXT,operation TEXT,authorization_uuid TEXT);
    INSERT INTO course_payer_event VALUES(1,8,9,'LINK','ROTATE','auth1');
    CREATE TABLE inscripcions(ID INTEGER, IDPAG INTEGER, NOM TEXT, COGNOMS TEXT, DNI TEXT,
    CORREU TEXT, `INSC CURS` TEXT, TIPUS_INSC TEXT, A_PAGAR INTEGER, PAGAMENT INTEGER);
    INSERT INTO inscripcions VALUES(8,9,'Test','Student','TEST','student@example.invalid','1','C',10,0);
    CREATE TABLE payment_access_contact(SOURCE_TYPE TEXT, ID_INSC INTEGER, IDPAG INTEGER,
    STATUS TEXT, UUID_AUTHORIZATION TEXT, PAYER_NAME TEXT, PAYER_EMAIL TEXT, EMAIL_SHA256 TEXT);
    CREATE TABLE course_payer_v2(enrollment_id INTEGER, idpag INTEGER, authorization_uuid TEXT, profile_json TEXT);
    CREATE TABLE payment_access_challenge(UUID_CHALLENGE TEXT PRIMARY KEY, SOURCE_TYPE TEXT,
    ID_INSC INTEGER, IDPAG INTEGER, UUID_AUTHORIZATION TEXT, RECIPIENT_SHA256 TEXT,
    SESSION_BINDING_HASH TEXT, OTP_HASH TEXT, STATUS TEXT, FAILED_ATTEMPTS INTEGER, EXPIRES_AT TEXT,
    VERIFIED_AT TEXT, INVALIDATED_AT TEXT);
    CREATE TABLE payment_access_audit(EVENT_CODE TEXT, SOURCE_TYPE TEXT, ID_INSC INTEGER,
    IDPAG INTEGER, UUID_AUTHORIZATION TEXT, UUID_CHALLENGE TEXT, ACTOR_TYPE TEXT, RECIPIENT_SHA256 TEXT)");
$emailHash = hash('sha256','payer@example.invalid');
$db->prepare("INSERT INTO payment_access_contact VALUES('CURS',8,9,'ACTIVE','auth1','Test Payer','payer@example.invalid',?)")
    ->execute([$emailHash]);

$trace = [];
$allowLock = true;
$db->sqliteCreateFunction('GET_LOCK', static function ($name, $timeout) use (&$trace, &$allowLock, $db): int {
    $trace[] = ['get', $name, session_status(), $db->inTransaction()];
    return $allowLock ? 1 : 0;
}, 2);
$db->sqliteCreateFunction('RELEASE_LOCK', static function ($name) use (&$trace, $db): int {
    $trace[] = ['release', $name, session_status(), $db->inTransaction()];
    return 1;
}, 1);

$service = new PaymentAccessOtpService($db,$db,[]);
$lockName = new ReflectionMethod($service,'enrollmentLockName');
$key = 'prisma:payment-otp:8'; // Existing CURS contact-admin and payer-mail lock.
otpLockAssert($lockName->invoke(null,['source'=>'CURS','id_insc'=>8]) === $key,'CURS lock differs from revocation writer');
otpLockAssert($lockName->invoke(null,['source'=>'TALLER','id_insc'=>8]) === 'prisma:payment-otp:TALLER:8','TALLER collision');
otpLockAssert($lockName->invoke(null,['source'=>'REGAL','id_insc'=>8]) === 'prisma:payment-otp:REGAL:8','REGAL collision');

$openSession = new ReflectionMethod($service,'openSession');
$payload = 'v1.9.8.'.(time()+900);
$token = $payload.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256','UC014|COURSE_CHECKOUT|'.$payload,
    (string)getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET'),true)),'+/','-_'),'=');
$code = '123456';
$binding = str_repeat('b',64);
$setChallenge = static function (string $challenge, int $version) use ($db,$openSession,$emailHash,$binding,$code): void {
    $db->prepare("INSERT INTO payment_access_challenge
        (UUID_CHALLENGE,SOURCE_TYPE,ID_INSC,IDPAG,UUID_AUTHORIZATION,RECIPIENT_SHA256,SESSION_BINDING_HASH,
        OTP_HASH,STATUS,FAILED_ATTEMPTS,EXPIRES_AT) VALUES (?,'CURS',8,9,'auth1',?,?,?,'SENT',0,?)")
        ->execute([$challenge,$emailHash,hash('sha256',$binding),hash_hmac('sha256',$challenge.'|'.$code,
            (string)getenv('SIF_PAYMENT_ACCESS_OTP_SECRET')),gmdate('Y-m-d H:i:s',time()+300)]);
    $openSession->invoke(null);
    $_SESSION['uc1764_verified_payment'] = ['binding'=>$binding,'challenge'=>$challenge,
        'idpag'=>9,'id_insc'=>8,'source'=>'CURS','invitation_seq'=>$version];
    session_write_close();
};

$sessionDir = sys_get_temp_dir().'/prisma-otp-lock-'.bin2hex(random_bytes(8));
if (!mkdir($sessionDir,0700)) throw new RuntimeException('Session fixture unavailable');
session_save_path($sessionDir);
try {
    $first = parse_url(CoursePayerEvents::url($db,9,'auth1'),PHP_URL_FRAGMENT);
    PaymentAccessOtpService::admitInvitation($db,9,$first);
    $setChallenge('challenge-old',1);

    $allowLock = false;
    otpLockDenied(fn()=>$service->verify($token,$code),429,'PAYMENT_OTP_BUSY');
    otpLockAssert($trace === [['get',$key,PHP_SESSION_NONE,false]],'Busy path held session or released unowned lock');
    otpLockAssert(session_status() === PHP_SESSION_NONE && !$db->inTransaction(),'Busy path leaked resources');

    $trace = [];
    $allowLock = true;
    // Rotation wins after the preliminary contact read but before GET_LOCK.
    // Leave the old challenge SENT deliberately: the version check must also deny it.
    $db->beforeLock = static fn()=>$db->exec("INSERT INTO course_payer_event VALUES(2,8,9,'LINK','ROTATE','auth1')");
    otpLockDenied(fn()=>$service->verify($token,$code),403,'PAYMENT_OTP_LINK_REVOKED');
    $expectedTrace = [['get',$key,PHP_SESSION_NONE,false],['release',$key,PHP_SESSION_NONE,false]];
    otpLockAssert($trace === $expectedTrace,'Revocation path did not acquire/release in safe order');
    otpLockAssert((int)$db->query('SELECT COUNT(*) FROM payment_access_audit')->fetchColumn() === 0,'Revoked OTP was audited as verified');
    otpLockAssert($db->query("SELECT STATUS FROM payment_access_challenge WHERE UUID_CHALLENGE='challenge-old'")->fetchColumn() === 'SENT',
        'Revoked OTP changed the old challenge unexpectedly');
    otpLockAssert(!$service->status($token)['verified'],'Revoked session granted access');

    $trace = [];
    $second = parse_url(CoursePayerEvents::url($db,9,'auth1'),PHP_URL_FRAGMENT);
    PaymentAccessOtpService::admitInvitation($db,9,$second);
    otpLockDenied(fn()=>$service->verify($token,$code),403,'PAYMENT_OTP_SESSION_REQUIRED');
    otpLockAssert($trace === $expectedTrace,'Missing-session path leaked lock or transaction');

    $trace = [];
    $setChallenge('challenge-new',2);
    otpLockAssert($service->verify($token,$code) === ['ok'=>true,'verified'=>true],'Current-version OTP not verified');
    otpLockAssert($trace === $expectedTrace,'Successful verification did not close session before releasing lock');
    otpLockAssert($service->status($token)['verified'],'Current-version grant unavailable');
    otpLockAssert($db->query("SELECT STATUS FROM payment_access_challenge WHERE UUID_CHALLENGE='challenge-new'")->fetchColumn() === 'VERIFIED',
        'Current challenge was not verified');
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    foreach (glob($sessionDir.'/sess_*') ?: [] as $sessionFile) unlink($sessionFile);
    rmdir($sessionDir);
}
echo "PASS CURS OTP revocation lock, ordering, busy path and rotated invitation (SQLite simulation)\n";
