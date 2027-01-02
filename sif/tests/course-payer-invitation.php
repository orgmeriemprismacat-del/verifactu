<?php
declare(strict_types=1);
use Prisma\Sif\Service\{CoursePayerInvitation,CoursePaymentContinuationLink,CurrentCoursePayerInvitationReader};
foreach (['TransitionalCourseTerms','CoursePayerV2','CoursePaymentContinuationLink','CoursePayerInvitation','CurrentCoursePayerInvitationReader'] as $name) {
    require_once dirname(__DIR__).'/src/Service/'.$name.'.php';
}
function invitationCheck(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected invitation result'); }
function invitationRejects(callable $fn):void {
    try { $fn(); } catch (RuntimeException $e) {
        invitationCheck($e->getMessage()==='COURSE_INVITATION_UNAVAILABLE');
        return;
    }
    throw new RuntimeException('Unsafe invitation unexpectedly allowed');
}
$row=['ID'=>5,'IDPAG'=>27,'active'=>'1','TIPUS_INSC'=>'I','TIPUS_DESC'=>'1','VALID_DESC'=>'1','A_PAGAR'=>'100','PAGAMENT'=>'0'];
$job=['enrollment_id'=>5,'idpag'=>27,'pending_cents'=>10000];
$profile=['rotate'=>false,'send'=>true];
invitationCheck(CoursePayerInvitation::eligible($row,$job,$profile));
foreach (['ID'=>6,'IDPAG'=>12,'active'=>'X','TIPUS_INSC'=>'G','TIPUS_DESC'=>'4','VALID_DESC'=>'2','PAGAMENT'=>'10'] as $k=>$v) {
    invitationCheck(!CoursePayerInvitation::eligible([$k=>$v]+$row,$job,$profile));
}
invitationCheck(!CoursePayerInvitation::eligible(['TIPUS_DESC'=>'6','VALID_DESC'=>'0']+$row,$job,$profile));
invitationCheck(!CoursePayerInvitation::eligible($row,$job,['rotate'=>true]+$profile));
invitationCheck(!CoursePayerInvitation::eligible($row,$job,['send'=>false]+$profile));
invitationCheck(CoursePayerInvitation::eligible(['PAGAMENT'=>'40']+$row,['pending_cents'=>6000]+$job,$profile));
$caps=['qa'=>false,'consult_rotated'=>true,'send_rotated'=>false];
$saved=['mail_state'=>'NONE','mail_json'=>null];
invitationCheck(CurrentCoursePayerInvitationReader::deliveryAllowsRead($saved,['send'=>false],$caps));
invitationCheck(!CurrentCoursePayerInvitationReader::deliveryAllowsRead($saved,['send'=>false],['qa'=>true]+$caps));
invitationCheck(!CurrentCoursePayerInvitationReader::deliveryAllowsRead(['mail_state'=>'PENDING']+$saved,['send'=>true],$caps));
invitationCheck(!CurrentCoursePayerInvitationReader::deliveryAllowsRead(['mail_state'=>'REVIEW']+$saved,['send'=>false],$caps));
$sent=['mail_state'=>'SENT','mail_json'=>'{"subject":"test"}'];
invitationCheck(!CurrentCoursePayerInvitationReader::deliveryAllowsRead($sent,['send'=>true],$caps));
invitationCheck(CurrentCoursePayerInvitationReader::deliveryAllowsRead($sent,['send'=>true],['send_rotated'=>true]+$caps));
invitationCheck(!CurrentCoursePayerInvitationReader::deliveryAllowsRead(['mail_json'=>'{"qa_sha256":"test"}']+$sent,['send'=>true],['send_rotated'=>true]+$caps));
// Standalone test process only; never use the host's checkout configuration.
putenv('SIF_ENV=development');
putenv('SIF_PAY_WEB_ROOT');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
$nativeFlags=['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'];
foreach (array_merge($nativeFlags,['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED',
    'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV']) as $flag) {
    putenv($flag.'=0');
}
$db=method_exists(PDO::class,'connect') ? PDO::connect('sqlite::memory:') : new PDO('sqlite::memory:');
$dbName='web_dev';
$database=static function () use (&$dbName):string { return $dbName; };
if (method_exists($db,'createFunction')) {
    $db->createFunction('DATABASE',$database,0);
} else {
    $db->sqliteCreateFunction('DATABASE',$database,0);
}
$db->exec("CREATE TABLE params(TIPUS TEXT,VALOR TEXT,DATAI TEXT,DATAF TEXT)");
$issuer=new CoursePaymentContinuationLink();
invitationCheck($issuer->bookmarkableInvitationUrl($db,27,'development')===null);
$db->exec("INSERT INTO params VALUES('keyEncriptar','test-key-2179','2000-01-01',NULL)");
$url=$issuer->bookmarkableInvitationUrl($db,27,'development');
invitationCheck(is_string($url)&&str_starts_with($url,'https://pay-dev.prisma.cat/pagament/#')&&filter_var($url,FILTER_VALIDATE_URL)!==false);
$token=(string)parse_url($url,PHP_URL_FRAGMENT);
invitationCheck(CourseCheckoutToken::verifyTransitional($token,'web_dev','test-key-2179')===27);
$dbName='web_pre';
invitationRejects(fn()=>$issuer->bookmarkableInvitationUrl($db,27,'development'));
$dbName='web_dev';
invitationRejects(fn()=>$issuer->bookmarkableInvitationUrl($db,27,'preproduction'));
// An incomplete native configuration must not fall back to a ct1 locator.
putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
invitationRejects(fn()=>$issuer->bookmarkableInvitationUrl($db,27,'development'));
putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');
$db->exec("INSERT INTO params SELECT * FROM params");
invitationCheck($issuer->bookmarkableInvitationUrl($db,27,'development')===null);
// Native locator: independent of duplicate legacy keys, no fallback on missing secret.
foreach ($nativeFlags as $flag) putenv($flag.'=1');
invitationRejects(fn()=>$issuer->bookmarkableInvitationUrl($db,27,'development'));
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('t',64));
$native=$issuer->bookmarkableInvitationUrl($db,27,'development');
invitationCheck(is_string($native)&&str_starts_with($native,'https://pay-dev.prisma.cat/pagament/#ci3.'));
invitationCheck(CourseCheckoutToken::verifyInvitation((string)parse_url($native,PHP_URL_FRAGMENT))===27);
echo "Invitation policy, transitional UC058 and native OTP link OK\n";
