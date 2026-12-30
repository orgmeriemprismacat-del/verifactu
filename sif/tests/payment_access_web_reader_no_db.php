<?php
declare(strict_types=1);
// No HTTP, real DB, SMTP or payment effects. Test only guard decisions.
require_once __DIR__.'/../src/Exception/SifException.php';
require_once __DIR__.'/../src/Database/ConnectionFactory.php';
require_once __DIR__.'/../src/Service/ManualLinkedRuntime.php';
require_once __DIR__.'/../src/Service/TransitionalCronEnvironment.php';
require_once __DIR__.'/../src/Service/TransitionalBusinessRuntime.php';
require_once __DIR__.'/../src/Service/FreshConfirmationSession.php';
require_once __DIR__.'/../src/Service/PaymentAccessOtpService.php';
require_once __DIR__.'/../src/Service/GroupedPaymentAccessOtpService.php';

use Prisma\Sif\Database\ConnectionFactory;
$cases=0;
function expectReaderRefusal(array $config,string $reason):void {
    global $cases;
    try { ConnectionFactory::makePaymentAccessWebReader($config); }
    catch (RuntimeException $error) {
        if ($error->getMessage()!==$reason) throw new LogicException('Unexpected reader refusal: '.$error->getMessage());
        $cases++;return;
    }
    throw new LogicException('Unexpected reader connection');
}
$_SERVER=['HTTP_HOST'=>'pay-dev.prisma.cat','HTTPS'=>'on'];
foreach (['SIF_ENV=development','SIF_PAYMENT_ACCESS_OTP_ENABLED=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1','SIF_REDSYS_COURSE_CUTOVER_ENABLED=1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0'] as $setting) putenv($setting);
// Deliberately incomplete DB configuration: no attempt to connect.
$config=['env'=>'development','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
expectReaderRefusal($config,'PAY_ACCESS_WEB_READER_CONFIG');
$wrongEnv=$config;$wrongEnv['env']='production';
expectReaderRefusal($wrongEnv,'PAY_ACCESS_WEB_READER_CONTEXT');
foreach (['HTTP_HOST'=>'web-dev.prisma.cat','HTTPS'=>'off'] as $key=>$bad) {
    $old=$_SERVER[$key];$_SERVER[$key]=$bad;
    expectReaderRefusal($config,'PAY_ACCESS_WEB_READER_CONTEXT');
    $_SERVER[$key]=$old;
}
expectReaderRefusal($config+['shared_dev_owner'=>'FAC044'],'PAY_ACCESS_WEB_READER_CONTEXT');
expectReaderRefusal($config+['legacy_db_profile'=>'payment_projection'],'PAY_ACCESS_WEB_READER_CONTEXT');
$unsafe=$config;$unsafe['aeat']['send_enabled']=true;
expectReaderRefusal($unsafe,'PAY_ACCESS_WEB_READER_CONTEXT');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');
expectReaderRefusal($config,'Cross-channel fence not qualified; retry original operation');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');
putenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED=0');
expectReaderRefusal($config,'PAY_ACCESS_WEB_READER_CONTEXT');

class ReadOnlyTestStatement extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column=0):mixed { return $this->value; }
}
class ReadOnlyTestPdo extends PDO {
    public bool $set=false;
    public function __construct(private mixed $state, private bool $legacy=false,private bool $persistent=false) {}
    public function inTransaction():bool {return false;}
    public function getAttribute(int $attribute):mixed {
        return match($attribute) { PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_PERSISTENT=>$this->persistent,default=>null };
    }
    public function exec(string $statement):int|false {
        if ($statement!=='SET SESSION TRANSACTION READ ONLY') throw new LogicException('Unexpected command');
        $this->set=true;return 0;
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        if (!$this->set) throw new LogicException('Missing readonly SET');
        if ($query==='SELECT @@SESSION.transaction_read_only' && $this->legacy) {
            $e=new PDOException('Unknown system variable');$e->errorInfo=['HY000',1193,''];throw $e;
        }
        if (!in_array($query,['SELECT @@SESSION.transaction_read_only','SELECT @@SESSION.tx_read_only'],true))
            throw new LogicException('Unexpected query');
        return new ReadOnlyTestStatement($this->state);
    }
}
$check=new ReflectionMethod(ConnectionFactory::class,'requireStudentReadOnlySession');
foreach ([new ReadOnlyTestPdo(1),new ReadOnlyTestPdo('1',true)] as $session) {
    $check->invoke(null,$session);if (!$session->set) throw new LogicException('Not readonly');$cases++;
}
foreach ([new ReadOnlyTestPdo(0),new ReadOnlyTestPdo(1,false,true)] as $session) {
    try {$check->invoke(null,$session);}
    catch (RuntimeException $error) {$cases++;continue;}
    throw new LogicException('Accepted unsafe reader');
}
echo "PASS $cases payment access reader guard/read-only cases\n";
