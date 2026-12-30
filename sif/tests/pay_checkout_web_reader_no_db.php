<?php
declare(strict_types=1);
// Guard/SQL contract only: no MySQL, HTTP, SMTP or bank intent.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\PayCheckoutWebReader;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\RecipientScopedCheckoutEndpoint;
use Prisma\Sif\Service\CourseIntentDiagnosticReason;

$checks=0;
function ok(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new LogicException($label);
    ++$checks;
}
function refuse(callable $fn, string $reason): void {
    try { $fn(); } catch (RuntimeException $error) {
        ok($error->getMessage()===$reason,'Unexpected refusal: '.$error->getMessage());return;
    }
    throw new LogicException('Expected refusal '.$reason);
}

$_SERVER=['HTTP_HOST'=>'pay-dev.prisma.cat','HTTPS'=>'on','REQUEST_METHOD'=>'POST'];
foreach (['SIF_ENV=development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1',
    'SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0'] as $setting) putenv($setting);
$actor=['source_channel'=>'INTERNAL_API','request_id'=>'c14551ca-f128-4b9a-b94c-15d980efaba5','roles'=>['PAYMENT_CHANNEL']];
$config=['env'=>'development','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
// Empty credential bundle means the valid scope stops at configuration (no TCP).
foreach ([['CURS','intent'],['PACK','scope'],['PACK','intent'],['GRUP','scope'],['GRUP','intent']] as [$source,$action]) {
    refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$actor,$source,$action),'PAY_CHECKOUT_WEB_READER_CONFIG');
}
foreach ([['CURS','scope'],['REGAL','intent'],['GRUP','status'],['PACK','other']] as [$source,$action]) {
    refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$actor,$source,$action),'PAY_CHECKOUT_WEB_READER_CONTEXT');
}
foreach (['HTTP_HOST'=>'web-dev.prisma.cat','HTTPS'=>'off','REQUEST_METHOD'=>'GET'] as $key=>$bad) {
    $saved=$_SERVER[$key];$_SERVER[$key]=$bad;
    refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$actor,'CURS','intent'),'PAY_CHECKOUT_WEB_READER_CONTEXT');
    $_SERVER[$key]=$saved;
}
foreach (['source_channel'=>'WEB','request_id'=>'invalid','roles'=>['OTHER']] as $key=>$bad) {
    $denied=$actor;$denied[$key]=$bad;
    refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$denied,'PACK','scope'),'PAY_CHECKOUT_WEB_READER_CONTEXT');
}
foreach (['env'=>'preproduction','aeat'=>['send_enabled'=>true],'documents'=>['fiscal_qr_enabled'=>true],
    'shared_dev_owner'=>'UC004','legacy_db_profile'=>'redsys_projection'] as $key=>$bad) {
    $denied=$config;$denied[$key]=$bad;
    refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($denied,$actor,'GRUP','intent'),'PAY_CHECKOUT_WEB_READER_CONTEXT');
}
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');
refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$actor,'CURS','intent'),'Cross-channel fence not qualified; retry original operation');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
$config['db']=['dsn'=>'mysql:host=localhost;dbname=sif_dev','user'=>'test_sif','password'=>'test_sif_password'];
$config['legacy_db']=['dsn'=>'mysql:host=localhost;dbname=gestio','user'=>'test_web','password'=>'test_web_password'];
refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$actor,'CURS','intent'),'PAY_CHECKOUT_WEB_READER_CONFIG');
$config['legacy_db']['dsn']='mysql:host=localhost;dbname=web_dev';
$config['legacy_db']['password']='test_sif_password';
refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$actor,'CURS','intent'),'PAY_CHECKOUT_WEB_READER_CONFIG');
unset($config['legacy_db']);
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$actor,'CURS','intent'),'Legacy DB DSN not configured');
putenv('SIF_ENV=preproduction');
refuse(fn()=>ConnectionFactory::makePayCheckoutWebReader($config,$actor,'CURS','intent'),'Legacy DB DSN not configured');

foreach ([
    'SELECT DATABASE()', 'SELECT @@SESSION.transaction_read_only','SELECT @@server_uuid',
    'SELECT CONNECTION_ID()', 'SELECT GET_LOCK(?,0)', 'SELECT RELEASE_LOCK(?)',
    'SELECT IS_USED_LOCK(?) = CONNECTION_ID()',
    'SELECT @@SESSION.innodb_lock_wait_timeout AS row_timeout, @@SESSION.lock_wait_timeout AS metadata_timeout',
    'SELECT ID, IDPAG, `ANY`, MES, CURS, `INSC CURS` AS state FROM inscripcions WHERE ID=? FOR SHARE',
    'SELECT ID_INSC FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2 FOR SHARE',
    'SELECT * FROM discount_documentary_acceptance WHERE ID_INSC=? LIMIT 2 FOR SHARE',
    "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('discount_documentary_projection','discount_documentary_acceptance')",
    'SELECT STATE, ISOLATION_LEVEL FROM performance_schema.events_transactions_current WHERE THREAD_ID=PS_CURRENT_THREAD_ID()',
    'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID FOR SHARE',
    'SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?',
    "SELECT ID FROM inscripcions WHERE NOT EXISTS (SELECT 1 FROM curs WHERE CURS=?) AND (TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T')",
    "SELECT CASE WHEN (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R') THEN 1 ELSE 0 END FROM inscripcions i WHERE UPPER(TRIM(i.DNI))=?",
    "SELECT 'DELETE; UPDATE INTO OUTFILE' AS literal_value",
] as $sql) { PayCheckoutWebReader::assertSelect($sql);++$checks; }
foreach ([
    'UPDATE inscripcions SET PAGAMENT=?','DELETE FROM inscripcions','INSERT INTO inscripcions VALUES(?)',
    'ALTER TABLE inscripcions ADD X INT','SET SESSION TRANSACTION READ WRITE','CALL mutate()', 'DO GET_LOCK(?,0)',
    'SELECT 1; UPDATE inscripcions SET PAGAMENT=0','SELECT 1 INTO OUTFILE "/tmp/test"',
    'SELECT 1 INTO @variable','SELECT @v:=1','SELECT LOAD_FILE(?)','SELECT dangerous_udf()',
    'SELECT web_dev.dangerous_udf()','SELECT `dangerous_udf`()','SELECT 1 /*!50000 INTO OUTFILE "x" */',
    'SELECT 1 --comment','WITH x AS (SELECT 1) DELETE FROM inscripcions',
] as $sql) refuse(fn()=>PayCheckoutWebReader::assertSelect($sql),'PAY_CHECKOUT_WEB_READER_SQL_DENIED');
$unopened=(new ReflectionClass(PayCheckoutWebReader::class))->newInstanceWithoutConstructor();
foreach ([
    fn()=>$unopened->prepare('UPDATE inscripcions SET PAGAMENT=0'),
    fn()=>$unopened->query('SELECT 1 INTO OUTFILE "x"'),
    fn()=>$unopened->exec('SET SESSION TRANSACTION READ WRITE'),
    fn()=>$unopened->exec('UPDATE inscripcions SET PAGAMENT=0'),
    fn()=>$unopened->prepare('SELECT 1',[PDO::ATTR_EMULATE_PREPARES=>true]),
    fn()=>$unopened->setAttribute(PDO::ATTR_EMULATE_PREPARES,true),
    fn()=>$unopened->commit(),
] as $operation) refuse($operation,'PAY_CHECKOUT_WEB_READER_SQL_DENIED');

foreach (['Transitional database privilege boundary not verified'=>'WEB_GRANT_BOUNDARY',
    'Cross-channel fence not qualified; retry original operation'=>'FENCE_NOT_QUALIFIED',
    'PAY_CHECKOUT_WEB_READER_CONTEXT'=>'WEB_READER_CONTEXT','PAY_CHECKOUT_WEB_READER_CONFIG'=>'WEB_READER_CONFIG',
    'PAY_CHECKOUT_WEB_READER_CONNECTION'=>'WEB_READER_CONNECTION','PAY_CHECKOUT_WEB_READER_SESSION'=>'WEB_READER_SESSION',
    'PAY_CHECKOUT_WEB_READER_SQL_DENIED'=>'WEB_READER_SQL_DENIED'] as $message=>$expected) {
    ok(RecipientScopedCheckoutEndpoint::diagnosticReason(SifException::unavailable($message))===$expected,'Recipient private diagnostic');
    ok(CourseIntentDiagnosticReason::fromMessage($message)===$expected,'Course private diagnostic');
}
$root=dirname(__DIR__);
foreach (['public/api/redsys/course-intent.php','public/api/redsys/group-intent.php',
    'public/api/redsys/intents/create.php','src/Http/RecipientScopedCheckoutEndpoint.php'] as $path) {
    $src=file_get_contents($root.'/'.$path);
    ok(strpos($src,'makePayCheckoutWebReader(')>strpos($src,'->authenticate('),'Authenticated reader: '.$path);
}
$pack=file_get_contents($root.'/src/Service/RedsysPackPaymentIntentService.php');
$ownership=file_get_contents($root.'/src/Service/Uc130LegacyCheckoutOwnershipGuard.php');
ok(str_contains($pack,'[], $checkoutReader)') && str_contains($ownership,'$web=$checkoutReader??ConnectionFactory::makeLegacy'),'PACK reuses reader; other callers unchanged');
$manifest=json_decode(file_get_contents($root.'/config/pay-domain-deployment.json'),true,512,JSON_THROW_ON_ERROR);
ok(in_array('src/Database/PayCheckoutWebReader.php',$manifest['sifFiles'],true),'Release includes implementation');
echo "PASS $checks checkout reader scope, SQL, diagnostics and deployment contracts (no DB)\n";
