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

    public function testTransitionalPaymentEntrypointsUseSharedFenceForExplicitEnrollment():void
    {
        $oldEnv=getenv('SIF_ENV');
        $oldMode=getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY');
        try {
            [, $rows]=self::fixture();
            $pending=array_slice($rows,0,2);
            $intent=['source_type'=>'CURS','source_id'=>17];
            $payment=['movement_type'=>'CHARGE','enrollment_allocations'=>[
                ['enrollment_id'=>17]]];
            $fence=\Prisma\Sif\Service\SensitiveDiscountPaymentFence::class;
            putenv('SIF_ENV=development');
            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=0');
            $db=new ProjectionFenceLockPdo($pending);
            $fence::beforeIntent($db,$intent);
            $fence::beforePayment($db,$payment);
            Assert::same([],$db->flowLocks);
            Assert::same([],$db->reads);

            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=1');
            foreach (['intent','payment','compensation'] as $entry) {
                $run=static function(PDO $db) use ($entry,$intent,$payment,$fence):void {
                    if ($entry==='intent') $fence::beforeIntent($db,$intent);
                    else $fence::beforePayment($db,array_replace($payment,[
                        'movement_type'=>$entry==='compensation'?'COMPENSATION':'CHARGE']));
                };
                $db=new ProjectionFenceLockPdo($pending);
                Assert::throws(\DomainException::class,fn()=>$run($db));
                Assert::same([17],$db->flowLocks);
                Assert::same(['discovery','journal'],$db->reads);
                Assert::same(true,$db->inTransaction());

                $db=new ProjectionFenceLockPdo($rows);
                $run($db);
                Assert::same([17],$db->flowLocks);
                Assert::same(['discovery','journal','refund'],$db->reads);
            }
            // An IDPAG without an authoritative enrollment mapping is not
            // covered by this candidate; no inferred matrícula or new lock.
            $db=new ProjectionFenceLockPdo($pending);
            $fence::beforeIntent($db,['source_type'=>'PACK','idpag'=>11]);
            Assert::same([],$db->flowLocks);
            Assert::same([],$db->reads);

            putenv('SIF_ENV=production');
            $db=new ProjectionFenceLockPdo($pending);
            $fence::beforePayment($db,$payment);
            Assert::same([],$db->flowLocks);
            Assert::same([],$db->reads);
        } finally {
            putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
            putenv($oldMode===false?'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY':
                'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY='.$oldMode);
        }
    }

    public function testOrdinaryProjectionRejectsPendingBeforeOpeningWebTransaction():void
    {
        $oldEnv=getenv('SIF_ENV');
        $oldMode=getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY');
        try {
            putenv('SIF_ENV=development');
            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=1');
            [, $rows]=self::fixture();
            $sif=new ProjectionFenceLockPdo(array_slice($rows,0,2));
            $web=new ProjectionFenceLockPdo([]);
            $sif->active=false;
            $web->active=false;
            $service=new \Prisma\Sif\Service\OrdinaryEnrollmentPaymentProjection();
            Assert::throws(\DomainException::class,fn()=>$service->sync(
                $sif,$web,'00000000-0000-4000-8000-000000000001',[17=>11]));
            Assert::same([17],$sif->flowLocks);
            Assert::same(['discovery','journal'],$sif->reads);
            Assert::same(['SET TRANSACTION ISOLATION LEVEL READ COMMITTED'],$sif->commands);
            Assert::same(1,$sif->begins);
            Assert::same(1,$sif->rollbacks);
            Assert::same(0,$web->begins);
            Assert::same(false,$sif->inTransaction());
            Assert::same(false,$web->inTransaction());
        } finally {
            putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
            putenv($oldMode===false?'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY':
                'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY='.$oldMode);
        }
    }

    public function testCourseLegacyProjectionRejectsPendingBeforeOpeningWebTransaction():void
    {
        $oldEnv=getenv('SIF_ENV');
        $oldMode=getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY');
        try {
            putenv('SIF_ENV=development');
            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=1');
            [, $rows]=self::fixture();
            $sif=new ProjectionFenceLockPdo(array_slice($rows,0,2));
            $web=new ProjectionFenceLockPdo([]);
            $sif->active=false;
            $web->active=false;
            $service=new \Prisma\Sif\Service\CourseLegacyPaymentSyncService();
            Assert::throws(\DomainException::class,fn()=>$service->sync(
                $sif,$web,11,17,'00000000-0000-4000-8000-000000000001','A2026/1'));
            Assert::same([17],$sif->flowLocks);
            Assert::same(['discovery','journal'],$sif->reads);
            Assert::same(['SET TRANSACTION ISOLATION LEVEL READ COMMITTED'],$sif->commands);
            Assert::same(1,$sif->begins);
            Assert::same(1,$sif->rollbacks);
            Assert::same(0,$web->begins);
            Assert::same(false,$sif->inTransaction());
            Assert::same(false,$web->inTransaction());
        } finally {
            putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
            putenv($oldMode===false?'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY':
                'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY='.$oldMode);
        }
    }

    public function testPackAndGroupLegacyProjectionRejectPendingBeforeWebBegin():void
    {
        $oldEnv=getenv('SIF_ENV');
        $oldMode=getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY');
        try {
            putenv('SIF_ENV=development');
            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=1');
            [, $rows]=self::fixture();
            $relations=[['source_type'=>'INSCRIPCIO','source_id'=>18],
                ['source_type'=>'INSCRIPCIO','source_id'=>17]];
            $service=new \Prisma\Sif\Service\LegacySyncService(new \Prisma\Sif\Repository\LegacySyncRepository());
            foreach (['PACK','GRUP'] as $type) {
                $sif=new ProjectionFenceLockPdo(array_slice($rows,0,2));
                $web=new ProjectionFenceLockPdo([]);
                $sif->active=false;$web->active=false;
                Assert::throws(\DomainException::class,function()use($service,$type,$sif,$web,$relations):void {
                    if ($type==='PACK') $service->syncPackFullPayment($sif,$web,$relations,'2026-12-17','invoice','payment');
                    else $service->syncGroupPaymentProjection($sif,$web,$relations,'10.00','2026-12-17',11,'invoice');
                });
                Assert::same([17,18],$sif->flowLocks);
                Assert::same(1,$sif->begins);
                Assert::same(1,$sif->rollbacks);
                Assert::same(0,$web->begins);
                Assert::same(false,$sif->inTransaction());
            }
        } finally {
            putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
            putenv($oldMode===false?'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY':
                'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY='.$oldMode);
        }
    }

    public function testSharedReceiptDiscoversWholeFamilyBeforeCheckingPending():void
    {
        $oldEnv=getenv('SIF_ENV');
        $oldMode=getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY');
        try {
            putenv('SIF_ENV=development');
            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=1');
            [, $rows]=self::fixture();
            $sif=new ProjectionFenceLockPdo(array_slice($rows,0,2));
            $web=new ProjectionFenceLockPdo([]);
            $sif->active=false;$web->active=false;
            $service=new \Prisma\Sif\Service\SharedReceiptLegacyProjectionService();
            Assert::throws(\DomainException::class,fn()=>$service->sync($sif,$web,[
                'uuid_operation'=>'00000000-0000-4000-8000-000000000001',
                'source_type'=>'PACK','idpag'=>11,'ds_order'=>'ORDER',
                'movement_date'=>'2026-12-17',
                'recipient_scoped_protocol'=>\Prisma\Sif\Service\RecipientScopedReceiptContract::PROTOCOL,
                'selected_inscription_ids'=>[18]
            ]));
            Assert::same([17,18],$sif->flowLocks);
            Assert::same(1,$sif->begins);
            Assert::same(1,$sif->rollbacks);
            Assert::same(0,$web->begins);
            Assert::same(false,$sif->inTransaction());
        } finally {
            putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
            putenv($oldMode===false?'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY':
                'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY='.$oldMode);
        }
    }

    public function testFamilyBoundaryRejectsScopeAliasesAndUnorderedLocks():void
    {
        $oldEnv=getenv('SIF_ENV');
        $oldMode=getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY');
        try {
            putenv('SIF_ENV=development');
            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=1');
            $boundary=new \Prisma\Sif\Service\TransitionalLegacyFamilyProjectionBoundary();
            $sif=new ProjectionFenceLockPdo([]);$web=new ProjectionFenceLockPdo([]);
            $sif->active=false;$web->active=false;
            foreach ([[18,17],[17,17],[],['17'],[2147483648]] as $ids) {
                Assert::throws(\Prisma\Sif\Exception\SifException::class,fn()=>$boundary->run(
                    $sif,$web,$ids,static fn(bool $fenced)=>throw new \LogicException('Unexpected writer')));
            }
            Assert::same(0,$sif->begins);
            Assert::same(0,$web->begins);
            Assert::same([],$sif->flowLocks);
            $boundary->assertExactIds(['18','17'],[17,18]);
            foreach ([['017',18],[17,17],[17,18,19],[18]] as $found) {
                Assert::throws(\Prisma\Sif\Exception\SifException::class,
                    fn()=>$boundary->assertExactIds($found,[17,18]));
            }
        } finally {
            putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
            putenv($oldMode===false?'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY':
                'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY='.$oldMode);
        }
    }

    public function testWithdrawnDebtProjectionRejectsPendingBeforeWebBegin():void
    {
        $oldEnv=getenv('SIF_ENV');
        $oldMode=getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY');
        try {
            putenv('SIF_ENV=development');
            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=1');
            [, $rows]=self::fixture();
            $sif=new ProjectionFenceLockPdo(array_slice($rows,0,2));
            $web=new ProjectionFenceLockPdo([]);
            $sif->active=false;$web->active=false;
            $service=new \Prisma\Sif\Service\WithdrawnDebtLegacyPaymentSyncService();
            Assert::throws(\DomainException::class,fn()=>$service->sync(
                $sif,$web,17,11,'invoice','payment','10.00'));
            Assert::same([17],$sif->flowLocks);
            Assert::same(1,$sif->begins);
            Assert::same(1,$sif->rollbacks);
            Assert::same(0,$web->begins);
            Assert::same(false,$sif->inTransaction());
        } finally {
            putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
            putenv($oldMode===false?'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY':
                'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY='.$oldMode);
        }
    }

    public function testUsocStudentProjectionRejectsPendingBeforeAcademicLock():void
    {
        $oldEnv=getenv('SIF_ENV');
        $oldMode=getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY');
        try {
            putenv('SIF_ENV=development');
            putenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY=1');
            [, $rows]=self::fixture();
            $sif=new ProjectionFenceLockPdo(array_slice($rows,0,2));
            $web=new ProjectionFenceLockPdo([]);
            $sif->active=false;$web->active=false;
            $snapshot=[
                'inscription'=>['ID'=>17,'IDPAG'=>11,'ANY'=>2026,'MES'=>'DEC','CURS'=>'TEST',
                    'NOM'=>'Fixture','DNI'=>'TEST','TIPUS_DESC'=>4,'VALID_DESC'=>1,
                    'A_PAGAR'=>'10.00','USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'],
                'course'=>['NOM_CURS'=>'Fixture','ID_PREU'=>7],
                'payment'=>['idpag'=>11,'amount'=>'10.00'],
                'usoc_checkout_model'=>'ENTITY_FINANCING',
                'usoc'=>['tipus_desc'=>4,'valid_desc'=>1,'price_id'=>7,
                    'contract_ref'=>'CONTRACT','approval_ref'=>'APPROVAL','base_amount'=>'100.00',
                    'discount_amount'=>'20.00','contract_amount'=>'80.00',
                    'student_amount'=>'10.00','entity_amount'=>'70.00']
            ];
            $service=new \Prisma\Sif\Service\UsocStudentLegacyPaymentSyncService();
            Assert::throws(\DomainException::class,fn()=>$service->sync($sif,$web,'ORDER',$snapshot,[
                'uuid_factura'=>'00000000-0000-4000-8000-000000000001',
                'uuid_payment'=>'00000000-0000-4000-8000-000000000002'
            ]));
            Assert::same([17],$sif->flowLocks);
            Assert::same(1,$sif->begins);
            Assert::same(1,$sif->rollbacks);
            Assert::same(0,$web->begins);
            Assert::same(false,$sif->inTransaction());
        } finally {
            putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);
            putenv($oldMode===false?'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY':
                'SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY='.$oldMode);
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
    public int $begins=0,$rollbacks=0;
    public array $commands=[];
    public array $flowLocks=[],$reads=[],$nowait=[],$locked=[];
    public PDOException $conflict;

    public function __construct(private array $journal,private ?string $failStage=null)
    {
        $this->conflict=new PDOException('Simulated MySQL NOWAIT row conflict');
        $this->conflict->errorInfo=['HY000',3572,'Simulated lock conflict'];
    }

    public function inTransaction():bool {return $this->active;}
    public function beginTransaction():bool {$this->begins++;$this->active=true;return true;}
    public function rollBack():bool {$this->rollbacks++;$this->active=false;return true;}
    public function exec(string $statement):int|false {$this->commands[]=$statement;return 0;}
    public function getAttribute(int $attribute):mixed {return PDO::ERRMODE_EXCEPTION;}

    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new ProjectionFenceLockStatement(function(array $args) use ($query):array {
            if (str_contains($query,'FROM commercial_operation_line')) return [
                ['SNAPSHOT_JSON'=>'{"source_type":"INSCRIPCIO","source_id":18}'],
                ['SNAPSHOT_JSON'=>'{"source_type":"INSCRIPCIO","source_id":17}']];
            if (str_contains($query,'FROM commercial_operation')) return [];
            if (str_contains($query,'information_schema.TABLES')) return [['ENGINE'=>'InnoDB']];
            if (str_contains($query,'FROM factura_linia')) return [['SOURCE_ID'=>'17']];
            if (str_contains($query,'GET_LOCK(')||str_contains($query,'RELEASE_LOCK(')) return [['lock'=>'1']];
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
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
    public function errorCode():?string {return '00000';}
}
