<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundRuntimeFence;
use Prisma\Sif\Service\TransitionalCourseChangeProjectionLease as Lease;

require_once __DIR__.'/../src/Service/PendingRefundRuntimeFence.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeProjectionLease.php';

// Test doubles only: never provision a runtime coverage callback.
final class LeaseTestPdo extends PDO
{
    private bool $active=false;
    public bool $rollbackFails=false;
    public function __construct() {}
    public function beginTransaction():bool {$this->active=true;return true;}
    public function inTransaction():bool {return $this->active;}
    public function commit():bool {$this->active=false;return true;}
    public function rollBack():bool {
        if ($this->rollbackFails) return false;
        $this->active=false;return true;
    }
}
final class TestOwner implements PendingRefundRuntimeFence
{
    public int $acquisitions=0;
    public int $releases=0;
    public bool $allow=true;
    public bool $valid=true;
    public bool $clean=true;
    public array $checkpoints=[];
    public function openWeb(bool $writer):PDO {throw new LogicException('not used');}
    public function acquire(PDO $sif,PDO $web,array $scope):bool {
        ++$this->acquisitions;return $this->allow;
    }
    public function held(PDO $sif,PDO $web,array $scope):bool {
        $this->checkpoints[]=[$sif->inTransaction(),$web->inTransaction()];
        return $this->valid;
    }
    public function release(PDO $sif,PDO $web):bool {
        if ($sif->inTransaction()||$web->inTransaction()) throw new LogicException('premature release');
        ++$this->releases;return $this->clean;
    }
}
$n=0;
$check=static function(bool $ok)use(&$n):void{
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(Closure $f)use($check):void{
    try {$f();} catch (RuntimeException|LogicException) {$check(true);return;}
    throw new RuntimeException('Unsafe recovery accepted');
};
$manifest=['schema'=>'fixture','operation'=>'original','rows'=>[]];
$pair=static fn()=>[new LeaseTestPdo(),new LeaseTestPdo(),new TestOwner()];
$ok=static fn()=>true;
[$s,$w,$o]=$pair();
$r=Lease::run($s,$w,$o,$manifest,$ok,static function(Closure $acquire,Closure $held)use($s,$w,$manifest,$check,$o):array{
    $s->beginTransaction();$w->beginTransaction();
    $check($acquire($s,$w,$manifest));$check($held($s,$w,$manifest));
    $check(!$acquire($s,$w,$manifest)); // no nested/reacquired lease
    $check(!$held($s,$w,['schema'=>'other']));
    $check(!$held(new LeaseTestPdo(),$w,$manifest));
    $w->commit();$check($held($s,$w,$manifest));
    $s->commit();$check($held($s,$w,$manifest));$check($o->releases===0);
    return ['status'=>'ACKNOWLEDGED'];
});
$check($r['status']==='ACKNOWLEDGED'&&$o->acquisitions===1&&$o->releases===1);
$check(in_array([true,true],$o->checkpoints,true)&&in_array([true,false],$o->checkpoints,true)
    &&in_array([false,false],$o->checkpoints,true));
[$s,$w,$o]=$pair();
$check(Lease::run($s,$w,$o,$manifest,$ok,static fn()=>['status'=>'ACKNOWLEDGED','reused'=>true])['reused']);
$check($o->acquisitions===0&&$o->releases===0);
foreach (['busy','approval','post_web','post_ack','release','rollback'] as $fault) {
    [$s,$w,$o]=$pair();
    if ($fault==='busy') $o->allow=false;
    if ($fault==='release') $o->clean=false;
    if ($fault==='rollback') $w->rollbackFails=true;
    $reject(static fn()=>Lease::run($s,$w,$o,$manifest,static fn()=>$fault!=='approval',
        static function(Closure $acquire,Closure $held)use($s,$w,$o,$fault,$manifest):array{
            $s->beginTransaction();$w->beginTransaction();
            if (!$acquire($s,$w,$manifest)) throw new RuntimeException('blocked');
            if ($fault==='rollback') throw new RuntimeException('uncertain rollback');
            $w->commit();
            if ($fault==='post_web') $o->valid=false;
            if (!$held($s,$w,$manifest)) throw new RuntimeException('lost lease');
            $s->commit();
            if ($fault==='post_ack') $o->valid=false;
            return ['status'=>'ACKNOWLEDGED'];
        }));
    $check($o->acquisitions===1&&$o->releases===($fault==='rollback'?0:1));
}
echo "PASS $n UC071 shared projection lease assertions\n";
