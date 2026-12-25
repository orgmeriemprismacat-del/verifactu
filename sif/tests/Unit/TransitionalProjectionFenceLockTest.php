<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOException;
use PDOStatement;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Tests\Support\Assert;

/** Scripted lock failures, not an actual concurrent MySQL test. */
final class TransitionalProjectionFenceLockTest
{
    private static function fixture():array
    {
        $move='00000000-0000-4000-8000-000000000001';
        $p=Projection::plan('TRANSFER',[['movement_uuid'=>$move,'origin'=>17,'destination'=>18,'cents'=>3000]],
            [17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]]);
        $make=static function(int $id,int $n,?string $cause=null) use ($p):array {
            return ['UUID_EVENT'=>sprintf('00000000-0000-4000-8000-%012d',$n),
                'RESOURCE_TYPE'=>'TRANSITIONAL_FUND_PROJECTION','RESOURCE_ID'=>(string)$id,
                'CORRELATION_ID'=>$p['operation'],'ACTION'=>$cause===null?'FUND_PROJECTION_PREPARED':'FUND_PROJECTION_ACK',
                'RESULT'=>$cause===null?'PENDING':'APPLIED','CAUSATION_ID'=>$cause,
                'BEFORE_HASH'=>null,'AFTER_HASH'=>$p['sha256'],
                'CHANGESET_JSON'=>json_encode($p,JSON_THROW_ON_ERROR)];
        };
        $a=$make(17,10);$b=$make(18,11);
        return [$p['operation'],[$a,$b,$make(17,12,$a['UUID_EVENT']),$make(18,13,$b['UUID_EVENT'])]];
    }

    public function testFenceUsesNowaitForBothDiscoveryAndWholeJournal():void
    {
        [$op,$rows]=self::fixture();
        $db=new ProjectionFenceLockPdo($rows);
        (new Projection())->assertNoPending($db,[17]);
        Assert::same([17],$db->flowLocks);
        Assert::same(['discovery','journal','refund'],$db->reads);
        Assert::same([true,true],$db->nowait);
        Assert::same(true,$db->inTransaction());
        foreach (['discovery','journal'] as $stage) {
            $db=new ProjectionFenceLockPdo($rows,$stage);
            $e=Assert::throws(PDOException::class,fn()=>(new Projection())->assertNoPending($db,[17]));
            Assert::same($db->conflict,$e);
            Assert::same($stage==='discovery'?['discovery']:['discovery','journal'],$db->reads);
            Assert::same(true,$db->inTransaction());
        }
    }

    /** Exercise the real common entry points, not a stand-in fence. */
    public function testPayAndSifIngressHonourPendingProjectionWhenOptedIn():void
    {
        $env=getenv('SIF_ENV');$flag=getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV');
        $name='SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV';
        $prerequisites=['SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'];
        $previous=[];foreach($prerequisites as $key=>$value){$previous[$key]=getenv($key);putenv($key.'='.$value);}
        [, $rows]=self::fixture();
        $pay=static fn(PDO $db)=>\Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforeIntent($db,
            ['source_type'=>'CURS','source_id'=>17,'idpag'=>11]);
        $charge=static fn(PDO $db)=>\Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforePayment($db,
            ['movement_type'=>'CHARGE','idpag'=>11,'enrollment_allocations'=>[['enrollment_id'=>17],['id_insc'=>18]]]);
        $line=static fn(PDO $db)=>\Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforePayment($db,
            ['movement_type'=>'COMPENSATION','allocations'=>[['uuid_factura'=>'example']]]);
        try {
            putenv('SIF_ENV=development');putenv($name.'=0');
            $db=new ProjectionFenceLockPdo(array_slice($rows,0,2));
            $pay($db);$charge($db);
            Assert::same([],$db->flowLocks);Assert::same([],$db->reads);
            putenv($name.'=1');
            foreach ([$pay,$charge,$line] as $entry) {
                $db=new ProjectionFenceLockPdo(array_slice($rows,0,2));
                Assert::throws(\DomainException::class,fn()=>$entry($db));
                Assert::same(true,$db->inTransaction());
                Assert::same('discovery',$db->reads[0]);
                Assert::same('journal',$db->reads[count($db->reads)-1]);
                Assert::same(false,in_array('refund',$db->reads,true));
                $db=new ProjectionFenceLockPdo($rows);
                $entry($db);
                Assert::same(true,$db->inTransaction());
                Assert::same('refund',$db->reads[count($db->reads)-1]);
            }
            // In the multi-enrollment case use the same ascending FLOW order
            // even when an invoice line or payload order differs.
            $db=new ProjectionFenceLockPdo($rows);
            $charge($db);Assert::same([17,18],$db->flowLocks);
            $db=new ProjectionFenceLockPdo($rows);
            $line($db);Assert::same([17,18],$db->flowLocks);
            putenv('SIF_ENV=production');
            $db=new ProjectionFenceLockPdo(array_slice($rows,0,2));
            $pay($db);Assert::same([],$db->flowLocks);Assert::same([],$db->reads);
        } finally {
            putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);
            putenv($flag===false?$name:$name.'='.$flag);
            foreach($previous as $key=>$value)putenv($value===false?$key:$key.'='.$value);
        }
    }

    public function testExplicitReadModePreservesOtherCallersAndRejectsUnlockedNowait():void
    {
        [$op,$rows]=self::fixture();$p=new Projection();
        $db=new ProjectionFenceLockPdo($rows);
        Assert::same(true,$p->load($db,$op)['acknowledged']);
        Assert::same(true,$p->load($db,$op,true,true)['acknowledged']);
        $db->active=false;
        Assert::same(true,$p->load($db,$op,false)['acknowledged']);
        Assert::same([false,true,false],$db->nowait);
        Assert::same([true,true,false],$db->locked);
        Assert::throws(\LogicException::class,fn()=>$p->load($db,$op,false,true));
        Assert::throws(\LogicException::class,fn()=>$p->load($db,$op,true,true));
        Assert::same(3,count($db->reads));
    }
}

final class ProjectionFenceLockPdo extends PDO
{
    public bool $active=true;
    public array $flowLocks=[],$reads=[],$nowait=[],$locked=[];
    public PDOException $conflict;

    public function __construct(private array $journal,private ?string $failStage=null)
    {
        $this->conflict=new PDOException('Simulated MySQL NOWAIT row conflict');
        $this->conflict->errorInfo=['HY000',3572,'Simulated lock conflict'];
    }

    public function inTransaction():bool {return $this->active;}
    public function getAttribute(int $attribute):mixed {
        return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':PDO::ERRMODE_EXCEPTION;
    }

    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        $stmt=$this->prepare($query);$stmt->execute();return $stmt;
    }

    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new ProjectionFenceLockStatement(function(array $args) use ($query):array {
            // The common gate now verifies the same native CURS session.
            if ($query==='SELECT DATABASE()') return [['value'=>'sif_dev']];
            if ($query==='SELECT CONNECTION_ID()') return [['value'=>'17']];
            if ($query==='SELECT IS_USED_LOCK(?)') return [['value'=>null]];
            if (str_contains($query,"e.RESOURCE_TYPE='UC023_WORKSPACE_COMMAND'")||str_contains($query,"e.RESOURCE_TYPE='UC004_WORKSPACE_COMMAND'")) return [];
            if (str_contains($query,'FROM commercial_operation')) return [];
            if (str_contains($query,'FROM fact_rels')) return [];
            if (str_contains($query,'FROM factura_linia')) return [['SOURCE_ID'=>'18'],['SOURCE_ID'=>'17']];
            if (str_contains($query,'INSERT IGNORE INTO enrollment_payment_flow_lock')) {
                $this->flowLocks[]=(int)$args[1];return [];
            }
            if (str_contains($query,'FROM enrollment_payment_flow_lock')) return [['SOURCE_ID'=>$args[1]]];
            if (str_contains($query,'FROM enrollment_fund_movement m LEFT JOIN')) {
                $this->reads[]='refund';return [];
            }
            if (!str_contains($query,'FROM sif_audit_event')) throw new \RuntimeException('Unexpected SQL: '.$query);
            $stage=str_contains($query,'AND RESOURCE_ID=?')?'discovery':'journal';
            $this->reads[]=$stage;
            $this->nowait[]=str_contains($query,'FOR UPDATE NOWAIT');
            $this->locked[]=str_contains($query,'FOR UPDATE');
            if ($stage===$this->failStage) throw $this->conflict;
            if ($stage==='discovery') {
                return array_values(array_filter($this->journal,static fn(array $r):bool=>$r['RESOURCE_ID']===$args[1]));
            }
            return $this->journal;
        });
    }
}

final class ProjectionFenceLockStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private \Closure $read) {}
    public function execute(?array $params=null):bool {$this->rows=($this->read)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    public function fetchColumn(int $column=0):mixed {
        $values=array_values($this->rows[0]??[]);
        return array_key_exists($column,$values)?$values[$column]:false;
    }
    public function closeCursor():bool{return true;}
    public function errorCode():?string {return '00000';}
}
