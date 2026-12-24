<?php
declare(strict_types=1);
// Isolated simulated MySQL advisory locks; does not touch any database.
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/TransitionalBusinessRuntime.php';
require dirname(__DIR__).'/src/Service/CrossChannelEnrollmentLease.php';
require dirname(__DIR__).'/src/Service/TransitionalCronEnvironment.php';
require dirname(__DIR__).'/src/Service/ManualLinkedRuntime.php';
require dirname(__DIR__,2).'/web/app/inc/TransitionalCourseLegacyGuard.php';
use Prisma\Sif\Service\CrossChannelEnrollmentLease as Lease;
use Prisma\Sif\Service\ManualLinkedRuntime as Runtime;
function verify(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);}
function rejects(callable $run):void {$rejected=false;try{$run();}catch(Throwable){$rejected=true;}verify($rejected,'expected rejection');}
final class TestWeb extends PDO {
    public static array $owners=[];
    public array $acquires=[];
    public bool $uncertain=false;
    public function __construct(public int $session,public string $schema='web_pre'){}
    public function getAttribute(int $attribute):mixed{return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,default=>null};}
    public function inTransaction():bool{return false;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new TestStatement($this,$query);}
}
final class TestStatement extends PDOStatement {
    private mixed $value;
    public function __construct(private TestWeb $web,private string $sql){}
    public function execute(?array $params=null):bool{
        $name=$params[0]??null;
        $this->value=match($this->sql){
            'SELECT DATABASE()'=>$this->web->schema,
            'SELECT CONNECTION_ID()'=>$this->web->session,
            'SELECT IS_USED_LOCK(?)'=>TestWeb::$owners[$name]??null,
            'SELECT GET_LOCK(?,0)'=>$this->acquire($name),
            'SELECT RELEASE_LOCK(?)'=>$this->release($name),
            default=>throw new RuntimeException('Unexpected SQL')
        };
        return true;
    }
    private function acquire(string $name):int{
        if(isset(TestWeb::$owners[$name]))return 0;
        TestWeb::$owners[$name]=$this->web->session;$this->web->acquires[]=$name;
        if($this->web->uncertain)throw new RuntimeException('Simulated lost reply');
        return 1;
    }
    private function release(string $name):int{
        if((TestWeb::$owners[$name]??null)!==$this->web->session)return 0;
        unset(TestWeb::$owners[$name]);return 1;
    }
    public function fetchColumn(int $column=0):mixed{return $this->value;}
}
putenv('SIF_ENV=preproduction');putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
foreach(['PRE','PROD'] as $s){
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$s.'_ENABLED=0');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$s.'_ENABLED=0');
}
verify(!Runtime::fenceRequested()&&!TransitionalCourseLegacyGuard::required(),'flags off');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED=1');
verify(Runtime::fenceRequested()&&TransitionalCourseLegacyGuard::callbackStatus(false,false)===503,'partial fence closes WEB');
rejects(fn()=>Runtime::assertCoherentFence());
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED=1');
verify(Runtime::fenceEnabled(),'qualified PRE test');
$a=new TestWeb(10);$b=new TestWeb(20);
verify(Lease::names([22,3])===['intra-cancel-2008:3','intra-cancel-2008:22'],'numeric order');
rejects(fn()=>Lease::names([3,3]));rejects(fn()=>Lease::names(['3']));rejects(fn()=>Lease::acquire(new TestWeb(9,'gestio'),[3]));
$first=Lease::acquire($a,[22,3]);verify($a->acquires===Lease::names([3,22]),'ordered acquisition');
rejects(fn()=>Lease::acquire($b,[1,3]));verify(!isset(TestWeb::$owners['intra-cancel-2008:1']),'partial scope cleaned');
$borrow=Lease::acquire($a,[3]);$borrow->release();$first->checkpoint();$first->release();verify(TestWeb::$owners===[],'borrow not released by inner');
$a->uncertain=true;rejects(fn()=>Lease::acquire($a,[7]));verify(TestWeb::$owners===[],'uncertain acquisition cleaned');$a->uncertain=false;
$lost=Lease::acquire($a,[1,2]);unset(TestWeb::$owners['intra-cancel-2008:1']);rejects(fn()=>$lost->checkpoint());rejects(fn()=>$lost->release());verify(TestWeb::$owners===[],'other lock cleaned after lost owner');
$replaced=Lease::acquire($a,[5]);$a->session=30;rejects(fn()=>$replaced->release());verify(TestWeb::$owners['intra-cancel-2008:5']===10,'replacement never releases owner');
putenv('SIF_ENV=production');verify(!Runtime::fenceRequested()&&!TransitionalCourseLegacyGuard::required(),'PRE flags never unlock PROD');
echo "PASS cross-channel lease: ordering, contention, cleanup, borrowed owner, replaced session, partial gate and isolation\n";
