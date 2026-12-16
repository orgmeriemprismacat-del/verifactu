<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Tests\Support\Assert;

/** Scripted savepoint and audit repository; not a MySQL transaction test. */
final class TransitionalProjectionPrepareReadbackTest
{
    private static function plan():array
    {
        return Projection::plan('TRANSFER',[
            ['movement_uuid'=>'00000000-0000-4000-8000-000000000001','origin'=>17,'destination'=>18,'cents'=>3000]],
            [17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]]);
    }

    private static function persist(PDO $db,array $plan):void
    {
        (new \ReflectionMethod(Projection::class,'persistPreparedIntent'))->invoke(new Projection(),$db,$plan,
            ['request_id'=>'test-prepare-1986','source_environment'=>'DEV','source_channel'=>'CLI','actor_type'=>'SYSTEM']);
    }

    public function testCompletePrepareRetainsOwningTransaction():void
    {
        $db=new PrepareReadbackPdo();$plan=self::plan();
        self::persist($db,$plan);
        $state=Projection::decodeJournal($plan['operation'],$db->journal);
        Assert::same($plan,$state['plan']);
        Assert::same(false,$state['acknowledged']);
        Assert::same([17,18],array_keys($state['events']));
        Assert::same($db->inserted,array_values($state['events']));
        Assert::same(['savepoint','release'],$db->commands);
        Assert::same(true,$db->inTransaction());
        Assert::same(0,$db->commits);
    }

    public function testMissingOrChangedPrepareRollsBackOnlySavepoint():void
    {
        foreach (['missing_second','changed_identity','wrong_cause','unexpected_ack'] as $fault) {
            $db=new PrepareReadbackPdo($fault);$plan=self::plan();
            Assert::throws(\DomainException::class,fn()=>self::persist($db,$plan));
            Assert::same([],$db->journal);
            Assert::same(['savepoint','rollback','release'],$db->commands);
            Assert::same(true,$db->inTransaction());
            Assert::same(0,$db->commits);
            Assert::same(2,count($db->inserted));
            // Represents unrelated work already present in the owning transaction.
            Assert::same('preserved',$db->outerWork);
        }
    }

    public function testReplayReusesExactIntentAndRejectsChangedOrMissingIntent():void
    {
        $db=new PrepareReadbackPdo();$plan=self::plan();self::persist($db,$plan);
        $db->publicReplay=true;
        $projection=new Projection();$baseline=[17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]];
        $journal=$db->journal;
        Assert::same($plan,$projection->prepareTransfer($db,$plan['movements'],$baseline,[],true));
        Assert::same($journal,$db->journal);
        Assert::same(['savepoint','release'],$db->commands);
        Assert::same(2,count($db->inserted));
        $changed=$baseline;$changed[17]['before_cents']=6000;
        Assert::throws(\DomainException::class,fn()=>$projection->prepareTransfer($db,$plan['movements'],$changed,[],true));
        Assert::same($journal,$db->journal);
        $db->journal=[];
        Assert::throws(\DomainException::class,fn()=>$projection->prepareTransfer($db,$plan['movements'],$baseline,[],true));
        Assert::same([],$db->journal);
        Assert::same(2,count($db->inserted));
        Assert::same(true,$db->inTransaction());
    }

    public function testSavepointCleanupFailurePreservesPrimaryAndRequiresOwnerRollback():void
    {
        foreach (['rollback_false','rollback_throw','release_throw'] as $failure) {
            $db=new PrepareReadbackPdo('missing_second');$db->cleanupFault=$failure;
            $e=Assert::throws(\RuntimeException::class,fn()=>self::persist($db,self::plan()));
            Assert::same('Intent rollback failed; rollback owning transaction',$e->getMessage());
            Assert::same(true,$e->getPrevious() instanceof \DomainException);
            Assert::same(true,$db->inTransaction());
            Assert::same(0,$db->commits);
        }
    }

    public function testPrepareRequiresOwningTransaction():void
    {
        $db=new PrepareReadbackPdo();$db->active=false;
        Assert::throws(\LogicException::class,fn()=>self::persist($db,self::plan()));
        Assert::same([],$db->commands);
        Assert::same([],$db->journal);
    }
}

final class PrepareReadbackPdo extends PDO
{
    public bool $active=true,$publicReplay=false;
    public ?string $cleanupFault=null;
    public int $commits=0;
    public string $outerWork='preserved';
    public array $journal=[],$inserted=[],$commands=[];
    private ?array $backup=null;
    private ?string $savepoint=null;
    public function __construct(private ?string $fault=null) {}
    public function inTransaction():bool {return $this->active;}
    public function getAttribute(int $attribute):mixed {return PDO::ERRMODE_EXCEPTION;}
    public function commit():bool {$this->commits++;throw new \LogicException('Owner commits only');}
    public function exec(string $statement):int|false
    {
        if (str_starts_with($statement,'SAVEPOINT ')&&$this->savepoint===null) {
            $this->savepoint=substr($statement,10);$this->backup=$this->journal;$this->commands[]='savepoint';return 0;
        }
        if ($this->savepoint!==null&&$statement==='ROLLBACK TO SAVEPOINT '.$this->savepoint) {
            if ($this->cleanupFault==='rollback_false') return false;
            if ($this->cleanupFault==='rollback_throw') throw new \PDOException('Simulated rollback failure');
            $this->journal=$this->backup;$this->commands[]='rollback';return 0;
        }
        if ($this->savepoint!==null&&$statement==='RELEASE SAVEPOINT '.$this->savepoint) {
            if ($this->cleanupFault==='release_throw') throw new \PDOException('Simulated release failure');
            $this->savepoint=null;$this->backup=null;$this->commands[]='release';return 0;
        }
        throw new \LogicException('Unexpected savepoint command');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new PrepareReadbackStatement(function(array $args) use ($query):array {
            if ($this->publicReplay) {
                if (str_contains($query,'FROM commercial_operation')) return [];
                if (str_contains($query,'INSERT IGNORE INTO enrollment_payment_flow_lock')) return [];
                if (str_contains($query,'FROM enrollment_payment_flow_lock')) return [[$args[1]]];
                if (str_contains($query,'SELECT m.* FROM enrollment_fund_movement')) return [[
                    'UUID_MOVEMENT'=>$args[0],'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','ID_INSC_ORIGEN'=>17,
                    'ID_INSC_DESTI'=>18,'IMPORT'=>'30.00','CURRENCY'=>'EUR','UUID_CREDIT'=>null,
                    'SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null]];
                if (str_contains($query,'FROM sif_audit_event')&&str_contains($query,'CORRELATION_ID=?')) return $this->journal;
            }
            if (str_starts_with($query,'INSERT INTO sif_audit_event')) {
                if (!$this->active||$this->savepoint===null||$args[4]!=='FUND_PROJECTION_PREPARED')
                    throw new \LogicException('Unexpected audit write');
                $this->inserted[]=$args[0];
                $this->journal[]=['UUID_EVENT'=>$args[0],'CORRELATION_ID'=>$args[2],'CAUSATION_ID'=>$args[3],
                    'ACTION'=>$args[4],'RESULT'=>$args[5],'RESOURCE_TYPE'=>$args[6],'RESOURCE_ID'=>$args[7],
                    'BEFORE_HASH'=>$args[14],'AFTER_HASH'=>$args[15],'CHANGESET_JSON'=>$args[16]];
                if (count($this->inserted)===2) {
                    $replacement='00000000-0000-4000-8000-000000000099';
                    switch ($this->fault) {
                        case 'missing_second': array_pop($this->journal);break;
                        case 'changed_identity': $this->journal[1]['UUID_EVENT']=$replacement;break;
                        case 'wrong_cause': $this->journal[1]['CAUSATION_ID']=$replacement;break;
                        case 'unexpected_ack':
                            foreach (array_values($this->journal) as $i=>$event) {
                                $event['CAUSATION_ID']=$event['UUID_EVENT'];
                                $event['UUID_EVENT']=sprintf('00000000-0000-4000-8000-%012d',90+$i);
                                $event['ACTION']='FUND_PROJECTION_ACK';$event['RESULT']='APPLIED';
                                $this->journal[]=$event;
                            }
                            break;
                    }
                }
                return [];
            }
            if (str_contains($query,'FROM sif_audit_event')&&str_contains($query,'FOR UPDATE')) {
                if ($this->savepoint===null||!$this->active) throw new \LogicException('Readback must precede savepoint release');
                return $this->journal;
            }
            throw new \LogicException('Unexpected query');
        });
    }
}
final class PrepareReadbackStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private \Closure $read) {}
    public function execute(?array $params=null):bool {$this->rows=($this->read)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
    public function errorCode():?string {return '00000';}
}
