<?php
declare(strict_types=1);
require_once __DIR__.'/../../sif/src/autoload.php';
require_once __DIR__.'/../app/CourseStatusEditionLease.php';
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;

final class LeaseStatement extends PDOStatement {
    private mixed $value=null;
    public function __construct(private Closure $call) {}
    public function execute(?array $params=null):bool {$this->value=($this->call)($params??[]);return true;}
    public function fetchColumn(int $column=0):mixed {return $this->value;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed {return $this->value;}
}
final class LeasePdo extends PDO {
    public int $locks=0; public bool $busy=false; public bool $tx=false;
    public bool $failRelease=false; public int $rollbacks=0;
    public function __construct(public string $schema,public string $connection,public string $account) {}
    public function getAttribute(int $attribute):mixed {
        return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false};
    }
    public function inTransaction():bool {return $this->tx;}
    public function rollBack():bool {$this->rollbacks++;$this->tx=false;return true;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        $stmt=new LeaseStatement(fn()=>$query==='SELECT DATABASE()'?$this->schema:[$this->schema,$this->connection,$this->account,'server-dev']);
        $stmt->execute();return $stmt;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return new LeaseStatement(function(array $args)use($query){
            if($args!==[Roots::editionLock('2027:01:ACO')])throw new LogicException('wrong lock namespace');
            if(str_contains($query,'IS_USED_LOCK'))return $this->locks>0?1:0;
            if(str_contains($query,'GET_LOCK')){if($this->busy)return 0;$this->locks++;return 1;}
            if(str_contains($query,'RELEASE_LOCK')){if($this->failRelease)throw new RuntimeException('simulated disconnect');return $this->locks>0?(($this->locks--)&&1):0;}
            throw new LogicException('unexpected SQL');
        });
    }
}
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function refuses(Closure $run,int $code):bool {try{$run();return false;}catch(DomainException $e){return $e->getCode()===$code;}}
foreach (['SIF_ENV=development','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0','SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1','SIF_REDSYS_COURSE_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1'] as $setting) putenv($setting);
$scope=['edition_id'=>'2027:01:ACO','request_id'=>str_repeat('a',32),'actor'=>'operator'];
$s=new LeasePdo('sif_dev','30','sif_owner@host');$w=new LeasePdo('web_dev','31','web_owner@host');
$l=new CourseStatusEditionLease($s,$w);
check(!$l->assertHeld($s,$w,$scope),'no lease before operation');
$run=fn()=>['status'=>'ok'];
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');
check(refuses(fn()=>$l->withLease($s,$w,$scope,$run),503)&&$s->locks===0,'unqualified common fence denied before acquire');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
$s->busy=true;check(refuses(fn()=>$l->withLease($s,$w,$scope,$run),409)&&$s->locks===0,'busy edition denied');
$s->busy=false;$s->locks=1;check(refuses(fn()=>$l->withLease($s,$w,$scope,$run),503)&&$s->locks===1,'borrowed lock neither adopted nor released');$s->locks=0;
$r=$l->withLease($s,$w,$scope,function()use($l,$s,$w,$scope,$run){
    check($l->assertHeld($s,$w,$scope),'authoritative lock held');
    check(!$l->assertHeld($s,$w,array_replace($scope,['actor'=>'other'])),'actor bound');
    check(!$l->assertHeld($s,$w,array_replace($scope,['request_id'=>str_repeat('b',32)])),'request bound');
    check(refuses(fn()=>$l->withLease($s,$w,$scope,$run),503),'nested owner denied');
    $s->tx=$w->tx=true;
    check($l->assertHeld($s,$w,$scope),'checkpoint valid within owner transactions');
    $s->tx=$w->tx=false;
    $s->locks++; // canonical inner GET_LOCK on the same connection
    check($l->assertHeld($s,$w,$scope),'canonical inner lock reentrant');$s->locks--;
    return ['status'=>'committed'];
});
check($r['status']==='committed'&&$s->locks===0&&!$l->assertHeld($s,$w,$scope),'result preserved and lock released');
try{$l->withLease($s,$w,$scope,function()use($w){$w->tx=true;throw new RuntimeException('owner error');});}
catch(RuntimeException $e){check($e->getMessage()==='owner error'&&$w->rollbacks===1&&$s->locks===0,'exception preserves error and rolls back only open work');}
$l2=new CourseStatusEditionLease($s,$w);$s->failRelease=true;
$r=$l2->withLease($s,$w,$scope,fn()=>['status'=>'committed']);
check($r['status']==='committed'&&refuses(fn()=>$l2->withLease($s,$w,$scope,$run),503),'release uncertainty never replays committed result');
$s->failRelease=false;$s->locks=0;
$l3=new CourseStatusEditionLease($s,$w);
$l3->withLease($s,$w,$scope,function()use($l3,$s,$w,$scope){
    $w->connection='32';check(!$l3->assertHeld($s,$w,$scope),'physical WEB session changed denied');$w->connection='31';
    check(!$l3->assertHeld($s,$w,$scope),'lost qualification cannot be recovered within same lease');return [];
});
$w->account=$s->account;
check((new CourseStatusEditionLease($s,$w))->withLease($s,$w,$scope,$run)===['status'=>'ok'],'shared account allowed with distinct sessions');
$w->connection=$s->connection;
check(refuses(fn()=>(new CourseStatusEditionLease($s,$w))->withLease($s,$w,$scope,$run),503),'same physical connection denied');
$w->connection='31';
$l4=new CourseStatusEditionLease($s,$w);
$l4->withLease($s,$w,$scope,function()use($l4,$s,$w,$scope){
    $w->account='changed@host';check(!$l4->assertHeld($s,$w,$scope),'account drift denied even with shared access');return [];
});

require_once __DIR__.'/../app/Cur010ActivationNoticeSnapshot.php';
$intent=Cur010ActivationPendingEffects::noticePlan(str_repeat('a',32),'1',[],[
    ['ID'=>9,'INSC CURS'=>'0','correu_pendent_inici'=>'1']
])[0]+['year'=>2027,'month'=>'01','course'=>'ACO','previous_state'=>'P','target_state'=>'1','classroom_id'=>7];
$command=['edition'=>['any'=>'2027','mes'=>'01','curs'=>'ACO'],'actor'=>'operator','from'=>'PENDENT','to'=>'ACTIU','request_id'=>str_repeat('a',32)];
$effects=0;$forbidden=static function()use(&$effects){++$effects;throw new LogicException('unexpected PAY or SMTP');};
$report=Cur010ActivationNoticeSnapshot::deliverAfterCommit($w,$command,[$intent],new stdClass(),new stdClass(),
    'development',$forbidden,$forbidden,$forbidden,fn()=>false);
check($report===['accepted'=>0,'qa'=>0,'review'=>1,'not_sent'=>0]&&$effects===0,'lost postcommit fence prevents PAY and SMTP');
