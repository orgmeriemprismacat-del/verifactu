<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOException;
use PDOStatement;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalProjectionSessionIdentityTest
{
    private static function identity(PDO $db):string
    {
        return (new \ReflectionMethod(Projection::class,'sessionIdentity'))->invoke(null,$db);
    }

    private static function verify(PDO $sif,PDO $web,array $sessions,array $locks):void
    {
        (new \ReflectionMethod(Projection::class,'assertRecoverySessions'))->invoke(null,$sif,$web,$sessions,$locks);
    }

    public function testSessionIdentityRequiresCanonicalPositiveServerId():void
    {
        Assert::same('12',self::identity(new SessionIdentityPdo(12)));
        Assert::same('18446744073709551615',self::identity(new SessionIdentityPdo('18446744073709551615')));
        foreach ([null,false,true,0,-1,'0','01','1.0','1e2',' 1','123456789012345678901'] as $value) {
            Assert::throws(\RuntimeException::class,fn()=>self::identity(new SessionIdentityPdo($value)));
        }
        foreach (['execute_false','execute_throw','fetch_throw'] as $failure) {
            Assert::throws(\RuntimeException::class,fn()=>self::identity(new SessionIdentityPdo(12,[],$failure)));
        }
    }

    public function testRecoveryChecksBothSessionsAndEveryOwnedLock():void
    {
        $sif=new SessionIdentityPdo(12,['first'=>12,'second'=>'12']);
        $web=new SessionIdentityPdo(34);
        $sessions=['sif'=>'12','web'=>'34'];
        self::verify($sif,$web,$sessions,['first','second']);
        Assert::same(['session','first','second'],$sif->reads);
        Assert::same(['session'],$web->reads);
        self::verify(new SessionIdentityPdo(12),new SessionIdentityPdo(12),['sif'=>'12','web'=>'12'],[]);
        Assert::same('12',self::identity(new SessionIdentityPdo(12)));
        foreach ([['sif'=>'13','web'=>'34'],['sif'=>'12','web'=>'35'],['sif'=>'12']] as $changed) {
            $sif->reads=$web->reads=[];
            Assert::throws(\RuntimeException::class,fn()=>self::verify($sif,$web,$changed,['first','second']));
            Assert::same(false,in_array('first',$sif->reads,true));
        }
    }

    public function testLostOrChangedLockOwnershipStopsFurtherChecks():void
    {
        foreach ([null,false,0,'13',13,true] as $owner) {
            $sif=new SessionIdentityPdo(12,['first'=>$owner,'second'=>12]);
            $web=new SessionIdentityPdo(34);
            Assert::throws(\RuntimeException::class,fn()=>self::verify($sif,$web,['sif'=>'12','web'=>'34'],['first','second']));
            Assert::same(['session','first'],$sif->reads);
        }
        foreach (['execute_false','execute_throw','fetch_throw'] as $failure) {
            $sif=new SessionIdentityPdo(12,['first'=>12,'second'=>12],null,$failure);
            $web=new SessionIdentityPdo(34);
            Assert::throws(\RuntimeException::class,fn()=>self::verify($sif,$web,['sif'=>'12','web'=>'34'],['first','second']));
            Assert::same(['session','first'],$sif->reads);
        }
    }
}

final class SessionIdentityPdo extends PDO
{
    public array $reads=[];
    public function __construct(private mixed $session,private array $owners=[],
        private ?string $sessionFailure=null,private ?string $lockFailure=null) {}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if ($query==='SELECT CONNECTION_ID()') {
            $this->reads[]='session';
            return new SessionIdentityStatement(fn(array $args):mixed=>$this->session,$this->sessionFailure);
        }
        if ($query==='SELECT IS_USED_LOCK(?)') {
            return new SessionIdentityStatement(function(array $args):mixed {
                $name=$args[0];$this->reads[]=$name;
                return $this->owners[$name]??null;
            },$this->lockFailure);
        }
        throw new \LogicException('Unexpected SQL');
    }
}
final class SessionIdentityStatement extends PDOStatement
{
    private mixed $value=null;
    public function __construct(private \Closure $read,private ?string $failure) {}
    public function execute(?array $params=null):bool
    {
        $this->value=($this->read)($params??[]);
        if ($this->failure==='execute_throw') throw new PDOException('Session execute failed');
        return $this->failure!=='execute_false';
    }
    public function fetchColumn(int $column=0):mixed
    {
        if ($this->failure==='fetch_throw') throw new PDOException('Session fetch failed');
        return $this->value;
    }
}
