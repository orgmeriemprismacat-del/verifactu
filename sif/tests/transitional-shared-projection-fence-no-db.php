<?php
declare(strict_types=1);

use Prisma\Sif\Service\SharedTransitionalProjectionFence as Fence;
use Prisma\Sif\Service\TransitionalProjectionIngress as Ingress;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
require dirname(__DIR__).'/src/autoload.php';

function check(bool $value):void { if (!$value) throw new RuntimeException('Unexpected shared lease result'); }
function rejects(Closure $operation):void { try {$operation();} catch (RuntimeException|LogicException $e) {return;} throw new RuntimeException('Unsafe lease accepted'); }
final class LockServer { public array $owners=[]; public array $gets=[]; public array $releases=[]; }
final class FenceSession extends PDO {
    public bool $transaction=true;
    public function __construct(public LockServer $server,public string $schema,public string $session) {}
    public function inTransaction():bool {return $this->transaction;}
    public function getAttribute(int $attr):mixed {return match($attr) {
        PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
        default=>throw new RuntimeException('Unexpected attribute')
    };}
    // The existing external-TPV barrier also checks its optional table.
    // This lock-only fixture contains no external TPV receipts.
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        $statement=$this->prepare($query);
        $statement->execute();
        return $statement;
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return new FenceStatement($this,$sql);
    }
}
final class FenceStatement extends PDOStatement {
    private mixed $value=false;
    public function __construct(private FenceSession $db,private string $sql) {}
    public function execute(?array $params=null):bool {
        $key=$params[0]??null;$server=$this->db->server;$id=$this->db->session;
        $this->value=match($this->sql) {
            'SELECT DATABASE()'=>$this->db->schema,
            'SELECT CONNECTION_ID()'=>$id,
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='manual_external_tpv_invoice_receipt'"=>0,
            'SELECT IS_USED_LOCK(?)'=>$server->owners[$key]??null,
            'SELECT GET_LOCK(?,0)'=>$this->get($server,$key,$id),
            'SELECT RELEASE_LOCK(?)'=>$this->release($server,$key,$id),
            default=>throw new RuntimeException('Unexpected SQL: '.$this->sql)
        };
        return true;
    }
    private function get(LockServer $s,string $key,string $id):int {
        $s->gets[]=$key;
        if (isset($s->owners[$key])) return 0;
        $s->owners[$key]=$id;return 1;
    }
    private function release(LockServer $s,string $key,string $id):int {
        $s->releases[]=$key;
        if (($s->owners[$key]??null)!==$id) return 0;
        unset($s->owners[$key]);return 1;
    }
    public function fetchColumn(int $column=0):mixed {return $this->value;}
    public function errorCode():?string {return "00000";}
}
putenv('SIF_ENV=development');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
$sServer=new LockServer();$wServer=new LockServer();
$s=new FenceSession($sServer,'sif_dev','17');$w=new FenceSession($wServer,'web_dev','28');
$other=new FenceSession($sServer,'sif_dev','19');
$baseline=[42=>['idpag'=>73,'before_cents'=>10000],44=>['idpag'=>74,'before_cents'=>0]];
$coverage=true;$calls=0;
$fence=new Fence([],[],static function(PDO $a,PDO $b,array $scope)use(&$coverage,&$calls,$s,$w):bool {
    check($s===$a && $w===$b);++$calls;return $coverage;
});
check(!$fence->acquire($s,$w,$baseline) && $calls===0);
putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
$private=['web_writer'=>['dsn'=>'mysql:dbname=web_dev','user'=>'projector','password'=>'fixture'],
    'all_channel_coverage'=>static fn()=>false];
check(Fence::fromPrivateConfiguration(['legacy_db'=>['user'=>'reader']],$private) instanceof Fence);
rejects(fn()=>Fence::fromPrivateConfiguration(['legacy_db'=>['user'=>'projector']],$private));
rejects(fn()=>Fence::fromPrivateConfiguration([],array_replace($private,['all_channel_coverage'=>true])));
check(Fence::enrollmentIds(array_reverse($baseline,true))===[42,44]);
rejects(fn()=>Fence::enrollmentIds([42=>$baseline[42],44=>$baseline[42]]));
check($fence->acquire($s,$w,$baseline));
check(count($sServer->owners)===4 && count($wServer->owners)===2);
Ingress::assertNoForeignOwner($s,42);
rejects(fn()=>Ingress::assertNoForeignOwner($other,42));
rejects(fn()=> $fence->acquire($s,$w,$baseline));
check($fence->held($s,$w,$baseline));
$s->transaction=false;check($fence->held($s,$w,$baseline)); // UC028 commit
$s->transaction=true;check($fence->held($s,$w,$baseline)); // PREPARE
$s->transaction=false;$w->transaction=false;check($fence->held($s,$w,$baseline));
check($fence->release($s,$w) && $sServer->owners===[] && $wServer->owners===[]);
Ingress::assertNoForeignOwner($other,42);
// Partial NOWAIT acquisition releases only locks it owns.
$s->transaction=$w->transaction=true;
$wServer->owners['intra-cancel-2008:44']='99';
check(!$fence->acquire($s,$w,$baseline));
$s->transaction=$w->transaction=false;
check($fence->release($s,$w) && $sServer->owners===[] && $wServer->owners===['intra-cancel-2008:44'=>'99']);
unset($wServer->owners['intra-cancel-2008:44']);
// Projector locks belong to the common projector and must NOT be reentered.
$p=Projection::plan('TRANSFER',[['movement_uuid'=>'11111111-1111-4111-8111-111111111111',
    'origin'=>42,'destination'=>44,'cents'=>6500]],$baseline);
$s->transaction=$w->transaction=true;
$sServer->owners[Ingress::lockName(42)]='17';$sServer->owners[Ingress::lockName(44)]='17';
$sServer->gets=[];$sServer->releases=[];
check($fence->acquire($s,$w,$p) && $fence->held($s,$w,$p));
check($sServer->gets===['sif:uc014:course:42','sif:uc014:course:44']);
$w->transaction=false;check($fence->held($s,$w,$p)); // WEB committed, ACK pending
$s->transaction=false;check($fence->held($s,$w,$p)); // ACK committed
check($fence->release($s,$w));
check($sServer->owners===[Ingress::lockName(42)=>'17',Ingress::lockName(44)=>'17']
    && $sServer->releases===['sif:uc014:course:44','sif:uc014:course:42']);
$sServer->owners=[];
$s->transaction=$w->transaction=true;
$coverage=false;check(!$fence->acquire($s,$w,$baseline));
$coverage=true;check(!$fence->held($s,$w,$baseline)); // never reattest a lost lease
$s->transaction=$w->transaction=false;check($fence->release($s,$w));
check($sServer->owners===[] && $wServer->owners===[]);
$s->transaction=$w->transaction=true;
check($fence->acquire($s,$w,$baseline));
$s->session='18';check(!$fence->held($s,$w,$baseline)); // no borrowed/replaced session cleanup
$s->transaction=$w->transaction=false;check(!$fence->release($s,$w));
check($sServer->owners[Ingress::lockName(42)]==='17');
echo "PASS shared native lock ownership, foreign FLOW exclusion, recovery without reentrant CURS, coverage fail closed and session loss (synthetic)\n";
