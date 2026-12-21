<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundRegistration as Bridge;
require dirname(__DIR__).'/src/autoload.php';

// Contract test only: synthetic PDO metadata, no physical DEV DB or real fence.
final class Fac044CheckpointStatement extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function execute(?array $params=null):bool { return true; }
    public function fetchColumn(int $column=0):mixed { return $this->value; }
    public function errorCode():?string { return '00000'; }
}
final class Fac044CheckpointPdo extends PDO {
    public bool $active=true;
    public function __construct(public string $schema,public string $connection) {}
    public function inTransaction():bool { return $this->active; }
    public function getAttribute(int $attribute):mixed {
        if ($attribute===PDO::ATTR_DRIVER_NAME) return 'mysql';
        throw new LogicException('Unexpected attribute');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return new Fac044CheckpointStatement(match($query) {
            'SELECT DATABASE()'=>$this->schema,'SELECT CONNECTION_ID()'=>$this->connection,
            default=>throw new LogicException('Unexpected SQL'),
        });
    }
}
putenv('SIF_ENV=development'); // This process, fake PDO only.
$s=new Fac044CheckpointPdo('sif_dev','17');
$w=new Fac044CheckpointPdo('web_dev','28');
$scope=[42=>['idpag'=>73,'before_cents'=>10000]];
$owner=['17','28'];
$check=new ReflectionMethod(Bridge::class,'assertChannelFenceCheckpoint');
$invoke=static function(?array $rows,Closure $held) use($check,$s,$w,$owner):void {
    $check->invoke(null,$s,$w,$owner,$rows,$held);
};
$calls=0;
$held=static function(PDO $actualS, PDO $actualW,array $actualRows) use($s,$w,$scope,&$calls):bool {
    if ($actualS!==$s || $actualW!==$w || $actualRows!==$scope) throw new LogicException('Scope changed');
    ++$calls;
    return true;
};
$reject=static function(Closure $work):void {
    try { $work(); } catch (RuntimeException|LogicException $e) { return; }
    throw new Exception('Unsafe owner checkpoint accepted');
};
$invoke(null,$held); // No capture: link-only / verified completed replay.
if ($calls!==0) throw new Exception('Unexpected lease proof');
$invoke($scope,$held); // capture under a SIF transaction
$s->active=false;
$invoke($scope,$held); // UC028 commit, before PREPARE
$s->active=true;
$invoke($scope,$held); // settlement transaction
$s->active=false;
$invoke($scope,$held); // settlement commit
if ($calls!==4) throw new Exception('Missing lease checkpoint');
foreach ([false,1,'true',null] as $lost) $reject(static fn()=>$invoke($scope,static fn()=>$lost));
$reject(static fn()=>$invoke($scope,static function() use($w):bool {$w->active=false; return true;}));
$w->active=true;
$reject(static fn()=>$invoke($scope,static function() use($s):bool {$s->active=true; return true;}));
$s->active=false;
$reject(static fn()=>$invoke($scope,static function() use($w):bool {$w->connection='29'; return true;}));
$w->connection='28';
$w->active=false;
$reject(static fn()=>$invoke(null,$held));
$w->active=true;
$reject(static fn()=>$invoke($scope,static function():bool {throw new RuntimeException('Lease unknown');}));
$invoke($scope,$held);
echo "PASS FAC044 continuous fence checkpoint (synthetic metadata, not a MySQL fence)\n";

$recover=new ReflectionMethod(Bridge::class,'assertFreshRecoverySessions');
$s->active=$w->active=false;
$ns=new Fac044CheckpointPdo('sif_dev','30');
$nw=new Fac044CheckpointPdo('web_dev','31');
$ns->active=$nw->active=false;
$validate=static fn(mixed $sessions)=>$recover->invoke(null,$s,$w,$owner,$sessions);
if ($validate([$ns,$nw])!==[$ns,$nw]) throw new RuntimeException('Fresh pair rejected');
foreach ([null,[$ns],[$s,$nw],[$ns,$w],[$nw,$ns],[$ns,$ns]] as $bad) $reject(static fn()=>$validate($bad));
$ns->connection='17';$reject(static fn()=>$validate([$ns,$nw]));$ns->connection='30';
$nw->active=true;$reject(static fn()=>$validate([$ns,$nw]));$nw->active=false;
$w->active=true;$reject(static fn()=>$validate([$ns,$nw]));$w->active=false;
if ($validate([$ns,$nw])!==[$ns,$nw]) throw new RuntimeException('Fresh pair rejected');
echo "PASS FAC044 postcommit recovery session handoff (synthetic metadata)\n";
