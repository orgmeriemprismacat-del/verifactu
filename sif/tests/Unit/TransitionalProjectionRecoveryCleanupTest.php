<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOException;
use PDOStatement;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalProjectionRecoveryCleanupTest
{
    private static function finish(PDO $sif,PDO $web,array $locks,?\Throwable $primary):void
    {
        (new \ReflectionMethod(Projection::class,'finishRecovery'))->invoke(null,$sif,$web,$locks,$primary);
    }

    public function testPrimaryFailurePreservedAndBothConnectionsCleaned():void
    {
        $primary=new PDOException('writer failed');
        $sif=new RecoveryCleanupPdo();$web=new RecoveryCleanupPdo();
        self::finish($sif,$web,['first','second'],$primary);
        Assert::same(1,$web->rollbacks);
        Assert::same(1,$sif->rollbacks);
        Assert::same(['second','first'],$sif->released);
        Assert::same(false,$web->active);
        Assert::same(false,$sif->active);
    }

    public function testCleanupContinuesAfterRollbackOrReleaseFailure():void
    {
        $primary=new PDOException('original conflict');
        foreach (['throw','false','still_active'] as $mode) {
            $sif=new RecoveryCleanupPdo();$web=new RecoveryCleanupPdo($mode);
            $sif->failedLock='second';
            $e=Assert::throws(\RuntimeException::class,fn()=>self::finish($sif,$web,['first','second'],$primary));
            Assert::same($primary,$e->getPrevious());
            Assert::same(1,$web->rollbacks);
            Assert::same(1,$sif->rollbacks);
            Assert::same(['second','first'],$sif->released);
            Assert::same(false,$sif->active);
        }
    }

    public function testCleanupCannotReturnSuccessfulResultIfUncertain():void
    {
        $sif=new RecoveryCleanupPdo();$web=new RecoveryCleanupPdo();
        $sif->active=$web->active=false;
        self::finish($sif,$web,['first'],null);
        Assert::same(0,$sif->rollbacks);
        Assert::same(0,$web->rollbacks);
        $sif->failedLock='first';
        $e=Assert::throws(\RuntimeException::class,fn()=>self::finish($sif,$web,['first'],null));
        Assert::same('Projection lock release uncertain',$e->getPrevious()?->getMessage());
        $sif->active=true;
        $e=Assert::throws(\RuntimeException::class,fn()=>self::finish($sif,$web,[],null));
        Assert::same('Projection returned with an open transaction',$e->getPrevious()?->getMessage());
        Assert::same(false,$sif->active);
    }

    public function testUncertainCommitMustRecoverSameIntent():void
    {
        $m=new \ReflectionMethod(Projection::class,'recoveryFailure');
        $primary=new PDOException('commit failed');
        Assert::same($primary,$m->invoke(null,'BEFORE_WEB_COMMIT',$primary));
        foreach (['WEB_COMMIT_UNCERTAIN','WEB_COMMITTED','ACK_COMMIT_UNCERTAIN','ACK_READ_COMMIT','ACK_CONFIRMED'] as $phase) {
            $e=$m->invoke(null,$phase,$primary);
            Assert::same(\RuntimeException::class,$e::class);
            Assert::same($primary,$e->getPrevious());
            Assert::same('Projection outcome requires reconciliation; recover same durable intent',$e->getMessage());
        }
    }
}

final class RecoveryCleanupPdo extends PDO
{
    public bool $active=true;
    public int $rollbacks=0;
    public array $released=[];
    public ?string $failedLock=null;
    public function __construct(private string $rollbackMode='ok') {}
    public function inTransaction():bool {return $this->active;}
    public function rollBack():bool
    {
        $this->rollbacks++;
        if ($this->rollbackMode==='throw') throw new PDOException('rollback failed');
        if ($this->rollbackMode==='false') return false;
        if ($this->rollbackMode!=='still_active') $this->active=false;
        return true;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if ($query!=='SELECT RELEASE_LOCK(?)') throw new \RuntimeException('Unexpected SQL');
        return new RecoveryCleanupStatement(function(array $args):int {
            $this->released[]=$args[0];
            return $args[0]===$this->failedLock?0:1;
        });
    }
}
final class RecoveryCleanupStatement extends PDOStatement
{
    private int $result=0;
    public function __construct(private \Closure $release) {}
    public function execute(?array $params=null):bool {$this->result=($this->release)($params??[]);return true;}
    public function fetchColumn(int $column=0):mixed {return $this->result;}
}
