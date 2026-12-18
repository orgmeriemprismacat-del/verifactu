<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOException;
use PDOStatement;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalProjectionAdvisoryLockTest
{
    private static function acquire(PDO $db,array &$locks,?string &$uncertain):void
    {
        (new \ReflectionMethod(Projection::class,'acquireRecoveryLock'))
            ->invokeArgs(null,[$db,'next',&$locks,&$uncertain]);
    }

    public function testKnownAcquisitionAndTimeout():void
    {
        $db=new AdvisoryRecoveryPdo('1');$locks=['first'];$uncertain=null;
        self::acquire($db,$locks,$uncertain);
        Assert::same(['first','next'],$locks);
        Assert::same(null,$uncertain);
        Assert::same(['ownership','get'],$db->reads);
        $db=new AdvisoryRecoveryPdo(0);$locks=['first'];$uncertain=null;
        Assert::throws(\RuntimeException::class,fn()=>self::acquire($db,$locks,$uncertain));
        Assert::same(['first'],$locks);
        Assert::same(null,$uncertain);
        Assert::same(['ownership','get'],$db->reads);
    }

    public function testLostOrAmbiguousReplyRequiresDiscardEvenAfterRelease():void
    {
        foreach (['execute_throw','execute_false','fetch_throw',null,false,'unexpected'] as $reply) {
            $db=new AdvisoryRecoveryPdo($reply);$web=new AdvisoryRecoveryPdo(0);
            $locks=['first'];$uncertain=null;
            $primary=Assert::throws(\Throwable::class,function() use ($db,&$locks,&$uncertain) {
                self::acquire($db,$locks,$uncertain);
            });
            Assert::same(['first'],$locks);
            Assert::same('next',$uncertain);
            $failure=Assert::throws(\RuntimeException::class,fn()=>
                (new \ReflectionMethod(Projection::class,'finishRecovery'))
                    ->invoke(null,$db,$web,$locks,$primary,$uncertain));
            Assert::same($primary,$failure->getPrevious());
            Assert::same(['next','first'],$db->released);
            Assert::stringContainsString('discard connections',$failure->getMessage());
        }
    }

    public function testExistingSessionLockAndPersistentConnectionRejected():void
    {
        foreach ([1,'1',false,null] as $owned) {
            $db=new AdvisoryRecoveryPdo(1,$owned);$locks=[];$uncertain=null;
            Assert::throws(\RuntimeException::class,fn()=>self::acquire($db,$locks,$uncertain));
            Assert::same(['ownership'],$db->reads);
            Assert::same([],$locks);
            Assert::same(null,$uncertain);
        }
        $m=new \ReflectionMethod(Projection::class,'assertDisposableConnection');
        $db=new AdvisoryRecoveryPdo(1);
        $m->invoke(null,$db);
        Assert::same([], $db->reads);
        foreach ([true,1,'1',null] as $persistent) {
            $db->persistent=$persistent;
            Assert::throws(\LogicException::class,fn()=>$m->invoke(null,$db));
        }
    }
}

final class AdvisoryRecoveryPdo extends PDO
{
    public mixed $persistent=false;
    public array $reads=[],$released=[];
    public function __construct(private mixed $reply,private mixed $owned=0) {}
    public function inTransaction():bool {return false;}
    public function getAttribute(int $attribute):mixed {return $this->persistent;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if ($query==='SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)') {
            $this->reads[]='ownership';return new AdvisoryRecoveryStatement($this->owned);
        }
        if ($query==='SELECT GET_LOCK(?, 10)') {
            $this->reads[]='get';return new AdvisoryRecoveryStatement($this->reply);
        }
        if ($query==='SELECT RELEASE_LOCK(?)') {
            return new AdvisoryRecoveryStatement(1,function(array $params):void {$this->released[]=$params[0];});
        }
        throw new \RuntimeException('Unexpected SQL');
    }
}
final class AdvisoryRecoveryStatement extends PDOStatement
{
    public function __construct(private mixed $reply,private ?\Closure $onExecute=null) {}
    public function execute(?array $params=null):bool
    {
        if ($this->onExecute!==null) ($this->onExecute)($params??[]);
        if ($this->reply==='execute_throw') throw new PDOException('Lost execute response');
        return $this->reply!=='execute_false';
    }
    public function fetchColumn(int $column=0):mixed
    {
        if ($this->reply==='fetch_throw') throw new PDOException('Lost fetch response');
        return $this->reply;
    }
}
