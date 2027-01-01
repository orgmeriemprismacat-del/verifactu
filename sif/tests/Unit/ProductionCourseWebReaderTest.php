<?php
declare(strict_types=1);
// No PDO connection, SMTP, bank intent or real credentials in this test.
require_once dirname(__DIR__,2).'/src/autoload.php';
require_once dirname(__DIR__,2).'/private/checkout-release/CourseCheckoutToken.php';
use Prisma\Sif\Database\ConnectionFactory as Factory;
use Prisma\Sif\Database\PayCheckoutWebReader as Checkout;
use Prisma\Sif\Exception\SifException;
$count=0;
function ck(bool $ok):void {global $count;if(!$ok)throw new RuntimeException('check '.($count+1));++$count;}
function denied(callable $fn):void {try{$fn();}catch(Throwable){ck(true);return;}throw new RuntimeException('expected denial');}
putenv('SIF_PAY_WEB_ROOT='.dirname(__DIR__,2).'/private/checkout-release');
putenv('SIF_ENV=production');
foreach (['SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED','SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED'] as $f) putenv($f.'=1');
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('synthetic-course-',3));
putenv('SIF_PAYMENT_ACCESS_OTP_SECRET='.str_repeat('synthetic-otp-',3));
$_SERVER=['HTTP_HOST'=>'pay.prisma.cat','HTTPS'=>'on'];
$config=['env'=>'production','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false],
 'db'=>['dsn'=>'mysql:host=localhost;dbname=factures','user'=>'fiscal','password'=>'synthetic-fiscal'],
 'legacy_db'=>['dsn'=>'mysql:host=localhost;dbname=web','user'=>'web-owner','password'=>'synthetic-web']];
putenv('SIF_LEGACY_DB_DSN=mysql:host=localhost;dbname=web');
$ctx=new ReflectionMethod(Factory::class,'assertProductionCourseReaderContext');
$settings=new ReflectionMethod(Factory::class,'productionCourseReaderSettings');
$ctx->invoke(null,$config);ck(true);
$bundle=$settings->invoke(null,$config);ck($bundle['dsn']==='mysql:host=localhost;port=3306;dbname=web;charset=utf8mb4'&&$bundle['user']==='web-owner');
foreach (['env'=>'development','shared_dev_owner'=>'UC006','legacy_db_profile'=>'writer','aeat'=>['send_enabled'=>true],'documents'=>['fiscal_qr_enabled'=>true]] as $k=>$v) denied(fn()=>$ctx->invoke(null,array_replace($config,[$k=>$v])));
foreach (['web-dev.prisma.cat','www.prisma.cat','pay-pre.prisma.cat'] as $host){$_SERVER['HTTP_HOST']=$host;denied(fn()=>$ctx->invoke(null,$config));}
$_SERVER=['HTTP_HOST'=>'pay.prisma.cat','HTTPS'=>'off'];denied(fn()=>$ctx->invoke(null,$config));
$_SERVER['HTTPS']='on';
foreach (['SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED'] as $f){putenv($f.'=0');denied(fn()=>$ctx->invoke(null,$config));putenv($f.'=1');}
putenv('SIF_LEGACY_DB_DSN=mysql:host=localhost;dbname=gestio');denied(fn()=>$settings->invoke(null,$config));
$config['legacy_db']['dsn']='mysql:host=localhost;dbname=gestio';ck(str_contains($settings->invoke(null,$config)['dsn'],'dbname=gestio;'));
$config['legacy_db']['dsn']='mysql:host=p:localhost;dbname=gestio';denied(fn()=>$settings->invoke(null,$config));
$config['legacy_db']['dsn']='mysql:host=localhost;dbname=gestio;dbname=web';denied(fn()=>$settings->invoke(null,$config));

class ReaderStateStatement extends PDOStatement {
    public function __construct(private mixed $state){}
    public function fetchColumn(int $column=0):mixed{return $this->state;}
}
class ReaderStatePdo extends PDO {
    public int $sets=0;public int $queries=0;
    public function __construct(public mixed $state=1,public bool $persistent=false,public bool $active=false,public int $unknown=0){}
    public function inTransaction():bool{return $this->active;}
    public function getAttribute(int $attr):mixed{return match($attr){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>$this->persistent};}
    public function exec(string $sql):int|false {if($sql!=='SET SESSION TRANSACTION READ ONLY')throw new RuntimeException('unexpected SQL');++$this->sets;return 0;}
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        ++$this->queries;
        if ($sql==='SELECT @@SESSION.transaction_read_only'&&$this->unknown){$e=new PDOException('fixture');$e->errorInfo=['HY000',$this->unknown,'fixture'];throw $e;}
        return new ReaderStateStatement($this->state);
    }
}
$readonly=new ReflectionMethod(Factory::class,'requireStudentReadOnlySession');
foreach ([new ReaderStatePdo(),new ReaderStatePdo('1',false,false,1193)] as $pdo){$readonly->invoke(null,$pdo);ck($pdo->sets===1&&$pdo->queries===($pdo->unknown?2:1));}
foreach ([new ReaderStatePdo(0),new ReaderStatePdo(1,true),new ReaderStatePdo(1,false,true),new ReaderStatePdo(1,false,false,1045)] as $pdo)denied(fn()=>$readonly->invoke(null,$pdo));
foreach (['SELECT ID FROM inscripcions WHERE IDPAG=?','SELECT ID FROM inscripcions FOR UPDATE','SELECT COUNT(*) FROM inscripcions'] as $sql){Checkout::assertSelect($sql);ck(true);}
foreach (['UPDATE inscripcions SET PAGAMENT=60','DELETE FROM inscripcions','SELECT ID INTO OUTFILE \'/tmp/x\' FROM inscripcions','SELECT 1; UPDATE inscripcions SET PAGAMENT=60','SET SESSION TRANSACTION READ WRITE'] as $sql)denied(fn()=>Checkout::assertSelect($sql));
// Source isolation: a qualified CURS reader never grants PACK/GRUP/REGAL.
foreach (['PACK','GRUP','GROUPED','REGAL','TALLER',null] as $source) {
    ck(!Factory::productionPaymentReaderEnabled($source));
    denied(fn()=>$ctx->invoke(null,$config,$source));
}
foreach (['SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED',
          'SIF_REDSYS_GROUP_CUTOVER_ENABLED','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED'] as $f) putenv($f.'=1');
foreach (['SIF_UC015_PACK_CHECKOUT_HMAC_SECRET','SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'] as $f)
    putenv($f.'='.str_repeat('synthetic-grouped-',3));
foreach (['PACK','GRUP','GROUPED'] as $source) ck(Factory::productionPaymentReaderEnabled($source));
putenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=0');
ck(!Factory::productionPaymentReaderEnabled('PACK'));ck(Factory::productionPaymentReaderEnabled('GRUP'));
foreach (['SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED','SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED',
          'SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'] as $f) putenv($f.'=1');
putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET='.str_repeat('synthetic-gift-',3));
ck(Factory::productionPaymentReaderEnabled('REGAL'));
putenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=0');ck(!Factory::productionPaymentReaderEnabled('REGAL'));
putenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_AEAT_ENABLED=1');
foreach (['CURS','PACK','GRUP','GROUPED','REGAL'] as $source)ck(!Factory::productionPaymentReaderEnabled($source));
putenv('SIF_AEAT_ENABLED=0');
ck(\Prisma\Sif\Service\SignedDeniedCourseIntentRetirement::automaticEnabled());
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=0');
ck(!\Prisma\Sif\Service\SignedDeniedCourseIntentRetirement::automaticEnabled());
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=1');
$proof=new \Prisma\Sif\Service\SignedDeniedCourseIntentRetirement();
denied(fn()=>$proof->reconcile(new ReaderStatePdo('sif_dev'),184712,125549));
ck(!$proof->reconcile(new ReaderStatePdo('factures'),184712,125549,'1234',false,'operator'));
$legacy=base64_encode(str_repeat('x',64));
$gate=\Prisma\Sif\Service\HistoricalPaymentAccess::FLAG;
putenv($gate.'=0');ck(!\Prisma\Sif\Service\HistoricalPaymentAccess::candidateEnabled('regal/pagament',$legacy));
putenv($gate.'=1');ck(\Prisma\Sif\Service\HistoricalPaymentAccess::candidateEnabled('regal/pagament',$legacy));
\Prisma\Sif\Service\HistoricalPaymentAccess::assertCanonicalGates('REGAL');ck(true);
putenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=0');
denied(fn()=>\Prisma\Sif\Service\HistoricalPaymentAccess::assertCanonicalGates('REGAL'));
require_once dirname(__DIR__,2).'/private/checkout-release/SifRedsysCourseIntentClient.php';
$timeout=new ReflectionMethod(SifRedsysCourseIntentClient::class,'responseWindowSeconds');
ck($timeout->invoke(null,'pay.prisma.cat')===30);
ck($timeout->invoke(null,'pay-dev.prisma.cat')===10);
putenv('SIF_FISCAL_QR_ENABLED=1');ck($timeout->invoke(null,'pay.prisma.cat')===10);
putenv('SIF_ENV=development');ck($timeout->invoke(null,'pay-dev.prisma.cat')===30);
putenv('SIF_ENV=preproduction');ck($timeout->invoke(null,'pay-pre.prisma.cat')===10);
echo "PASS $count production multi-source reader and transport assertions\n";
