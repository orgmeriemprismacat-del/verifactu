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

    private static function history(bool $acknowledged,bool $overlap=false):array
    {
        $moves=[['movement_uuid'=>'00000000-0000-4000-8000-000000000002',
            'origin'=>17,'destination'=>18,'cents'=>100]];
        if ($overlap) $moves[]=['movement_uuid'=>'00000000-0000-4000-8000-000000000001',
            'origin'=>17,'destination'=>18,'cents'=>3000];
        $p=Projection::plan('TRANSFER',$moves,
            [17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]]);
        $history=[];
        foreach ($p['rows'] as $i=>$row) {
            $history[]=['UUID_EVENT'=>sprintf('00000000-0000-4000-8000-%012d',20+$i),
                'RESOURCE_TYPE'=>'TRANSITIONAL_FUND_PROJECTION','RESOURCE_ID'=>(string)$row['enrollment_id'],
                'CORRELATION_ID'=>$p['operation'],'ACTION'=>'FUND_PROJECTION_PREPARED','RESULT'=>'PENDING',
                'CAUSATION_ID'=>null,'BEFORE_HASH'=>null,'AFTER_HASH'=>$p['sha256'],
                'CHANGESET_JSON'=>json_encode($p,JSON_THROW_ON_ERROR)];
        }
        if ($acknowledged) foreach (array_values($history) as $i=>$event) {
            $event['CAUSATION_ID']=$event['UUID_EVENT'];
            $event['UUID_EVENT']=sprintf('00000000-0000-4000-8000-%012d',30+$i);
            $event['ACTION']='FUND_PROJECTION_ACK';$event['RESULT']='APPLIED';$history[]=$event;
        }
        return $history;
    }

    private static function prepareNew(PrepareReadbackPdo $db):array
    {
        $db->publicReplay=true;
        return (new Projection())->prepareTransfer($db,self::plan()['movements'],
            [17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]],
            ['request_id'=>'test-prepare-1986','source_environment'=>'DEV','source_channel'=>'CLI','actor_type'=>'SYSTEM']);
    }

    public function testNewTransferChecksHistoryAndLedgerThenPersistsExactIntent():void
    {
        foreach ([[],self::history(true)] as $history) {
            $db=new PrepareReadbackPdo();$db->journal=$history;
            $plan=self::prepareNew($db);
            Assert::same(self::plan(),$plan);
            Assert::same($history,array_slice($db->journal,0,count($history)));
            $state=Projection::decodeJournal($plan['operation'],array_slice($db->journal,count($history)));
            Assert::same($plan,$state['plan']);
            Assert::same(false,$state['acknowledged']);
            Assert::same($db->inserted,array_values($state['events']));
            Assert::same([17,18],$db->historyReads);
            Assert::same([17,18],$db->refundReads);
            Assert::same([17,18],$db->overlapReads);
            Assert::same([17,18],$db->ledgerReads);
            Assert::same(['savepoint','release'],$db->commands);
            Assert::same(true,$db->inTransaction());
            Assert::same(0,$db->commits);
        }
    }

    public function testNewTransferFailsClosedBeforeIntentWrite():void
    {
        foreach (['pending_history','incomplete_ack','reused_movement','wrong_ledger','missing_movement','scoped_movement'] as $fault) {
            $db=new PrepareReadbackPdo();
            $db->prepareFault=$fault;
            if ($fault==='pending_history') $db->journal=self::history(false);
            if ($fault==='incomplete_ack') $db->journal=array_slice(self::history(true),0,3);
            if ($fault==='reused_movement') $db->journal=self::history(true,true);
            $history=$db->journal;
            $failure=Assert::throws(\DomainException::class,fn()=>self::prepareNew($db));
            $expected=match($fault) {
                'pending_history'=>'REVIEW: earlier WEB projection pending or invalid',
                'incomplete_ack'=>'REVIEW: incomplete journal',
                'reused_movement'=>'REVIEW: movement already belongs to a projection',
                'wrong_ledger'=>'REVIEW: ledger differs from absolute target',
                'missing_movement'=>'REVIEW: missing or reversed movement',
                'scoped_movement'=>'REVIEW: incompatible projection movement',
            };
            Assert::same($expected,$failure->getMessage());
            Assert::same($history,$db->journal);
            Assert::same([],$db->inserted);
            Assert::same([],$db->commands);
            Assert::same(0,$db->commits);
            Assert::same(true,$db->inTransaction());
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
    public ?string $cleanupFault=null,$prepareFault=null;
    public array $historyReads=[],$refundReads=[],$overlapReads=[],$ledgerReads=[];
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
                if (str_contains($query,'SELECT m.* FROM enrollment_fund_movement')) {
                    if ($this->prepareFault==='missing_movement') return [];
                    return [['UUID_MOVEMENT'=>$args[0],'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','ID_INSC_ORIGEN'=>17,
                        'ID_INSC_DESTI'=>18,'IMPORT'=>'30.00','CURRENCY'=>'EUR','UUID_CREDIT'=>null,
                        'SOURCE_UUID_FACTURA'=>$this->prepareFault==='scoped_movement'?'00000000-0000-4000-8000-000000000098':null,
                        'DESTINATION_UUID_FACTURA'=>null]];
                }
                if (str_contains($query,'FROM sif_audit_event')&&str_contains($query,'CORRELATION_ID=?'))
                    return array_values(array_filter($this->journal,static fn($r)=>$r['CORRELATION_ID']===$args[1]));
                if (str_contains($query,'FROM sif_audit_event')&&str_contains($query,'JSON_CONTAINS')) {
                    $this->overlapReads[]=(int)$args[1];
                    return array_values(array_filter($this->journal,static fn($r)=>$r['RESOURCE_ID']===$args[1]
                        &&$r['ACTION']===$args[2]&&in_array($args[3],json_decode($r['CHANGESET_JSON'],true)['movements'],true)));
                }
                if (str_contains($query,'FROM sif_audit_event')&&str_contains($query,'RESOURCE_ID=?')) {
                    $this->historyReads[]=(int)$args[1];
                    return array_values(array_filter($this->journal,static fn($r)=>$r['RESOURCE_ID']===$args[1]));
                }
                if (str_contains($query,'LEFT JOIN payment_transaction')) {
                    $this->refundReads[]=(int)$args[0];return [];
                }
                if (str_contains($query,'m.ID_INSC_ORIGEN = ? OR m.ID_INSC_DESTI = ?')) {
                    $this->ledgerReads[]=$args[0];
                    return [['MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>$args[0],
                        'IMPORT'=>$args[0]===17?($this->prepareFault==='wrong_ledger'?'51.00':'50.00'):'10.00'],
                        ['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','ID_INSC_ORIGEN'=>17,'ID_INSC_DESTI'=>18,'IMPORT'=>'30.00']];
                }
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
