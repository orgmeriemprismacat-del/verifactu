<?php
declare(strict_types=1);
// No database, HTTP, Moodle, SMTP or operation is executed by this contract.
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\Cur010HmacEconomics;
use Prisma\Sif\Service\Cur010NativeEconomics;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;
function ok(bool $v,string $why):void {if(!$v)throw new RuntimeException($why);echo "PASS $why\n";}
function denied(Closure $f,string $why):void {try {$f();} catch (Throwable) {ok(true,$why);return;}throw new RuntimeException($why);}
final class Cur010LeaseDb extends PDO {
    public string $server='server-A';public string $schema;public string $owner='42';
    public function __construct(string $schema){$this->schema=$schema;}
    public function inTransaction():bool {return false;}
    public function getAttribute(int $attr):mixed {return $attr===PDO::ATTR_ERRMODE?PDO::ERRMODE_EXCEPTION:null;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {return new Cur010LeaseStatement($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {return new Cur010LeaseStatement($this,$query);}
}
final class Cur010LeaseStatement extends PDOStatement {
    public function __construct(private Cur010LeaseDb $db,private string $sql){}
    public function execute(?array $params=null):bool {return true;}
    public function fetchColumn(int $column=0):mixed {
        if(str_contains($this->sql,'@@server_uuid'))return $this->db->server;
        if(str_contains($this->sql,'DATABASE()'))return $this->db->schema;
        if(str_contains($this->sql,'= CONNECTION_ID()'))return '0';
        if(str_contains($this->sql,'IS_USED_LOCK'))return $this->db->owner;
        throw new LogicException('unexpected query '.$this->sql);
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        if(str_contains($this->sql,'edition_lifecycle_event'))return [];
        throw new LogicException('unexpected query '.$this->sql);
    }
}
$settings=['SIF_ENV'=>'development','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1'];
$old=[];foreach($settings as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
try {
    $sif=new Cur010LeaseDb('sif_dev');$web=new Cur010LeaseDb('web_dev');
    $owner=new Cur010HmacEconomics($sif,$web,'secretaria');
    ok($owner->run(['action'=>'readiness','server'=>'server-A'])===['ready'=>true],'same MySQL server required');
    $web->server='server-B';
    ok($owner->run(['action'=>'readiness','server'=>'server-A'])===['ready'=>false],'different MySQL server blocked');
    $web->server='server-A';
    $scope=['edition_id'=>'2027:01:ACO','request_id'=>str_repeat('a',32),'actor'=>'secretaria'];
    $p=['action'=>'ingress','scope'=>$scope,'lease'=>['server'=>'server-A','connection'=>'42'],'args'=>[]];
    ok($owner->run($p)===['available'=>true],'actual external edition and request locks may authorize economic read');
    $sif->owner='7';denied(fn()=>$owner->run($p),'lost lock refused');$sif->owner='42';
    $bad=$p;$bad['scope']['actor']='other';denied(fn()=>$owner->run($bad),'actor forgery refused');
    denied(fn()=>$owner->run(['action'=>'execute','command'=>[]]),'whole browser command refused');
    denied(fn()=>$owner->run(['action'=>'callback_proof','meta'=>[],'claim'=>true]),'reverse callback removed');
    putenv('SIF_ENV=production');denied(fn()=>$owner->run($p),'PROD refused');putenv('SIF_ENV=development');
    foreach (['PACK','GRUP','USOC','REGAL'] as $name) ok((new Cur010NativeEconomics($name,'secretaria'))->owner()===$name,'economic owner '.$name);
    denied(fn()=>new Cur010NativeEconomics('ORDINARY','secretaria'),'no generic specialist fallback');
    ok(EditionCancellationManifestRepository::editionLock($scope['edition_id'])==='cur010:'.substr(hash('sha256','edition:'.$scope['edition_id']),0,56),'same lock namespace');
    $src=file_get_contents(__DIR__.'/../src/Service/Cur010HmacEconomics.php');
    $native=file_get_contents(__DIR__.'/../src/Service/Cur010NativeEconomics.php');
    ok(!str_contains($src,'IntranetCourseStateManager')&&!str_contains($src,'curl_init')&&!str_contains($native,'UPDATE inscripcions')
        &&!str_contains($native,'EnrollmentCancellationRuntime::withdrawal'),'PAY has no academic writer or reverse transport');
    $local=file_get_contents(__DIR__.'/../../intranet/app/Cur010NativeAcademicWriter.php');
    ok(str_contains($local,'UPDATE inscripcions')&&str_contains($local,'EnrollmentCancellationRuntime::withdrawal')
        &&!str_contains($local,'cur010_specialist_approval')&&!str_contains($local,'SET PAGAMENT'),'INTRA owns academic writer only');
    $canRead=(new ReflectionClass(Cur010HmacEconomics::class))->getMethod('ordinaryLinkCandidate');
    $block=[['SOURCE_TYPE'=>'CURS','REASON_CODE'=>'WITHDRAWAL','ACTOR_ID'=>'secretaria']];
    $applied=['STATE'=>'ECONOMIC_FISCAL_APPLIED'];
    ok($canRead->invoke(null,'0',null,[],'secretaria'),'ordinary fresh preflight');
    ok(!$canRead->invoke(null,'0',$applied,$block,'secretaria'),'active row with blocked link is not fresh');
    ok($canRead->invoke(null,'X',$applied,[],'secretaria'),'WEB committed before PAY block can recover original case');
    ok($canRead->invoke(null,'X',$applied,$block,'secretaria'),'existing exact block permits original readback');
    ok(!$canRead->invoke(null,'X',null,[],'secretaria'),'X without durable case is not authority');
    ok(!$canRead->invoke(null,'X',['STATE'=>'DECISION_REQUIRED'],[],'secretaria'),'X without economic approval is not authority');
    ok(!$canRead->invoke(null,'X',$applied,$block,'other'),'different actor block denied');
    echo "CUR010 economic HMAC offline contract PASS\n";
} finally {foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
