<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOException;
use PDOStatement;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Tests\Support\Assert;

/** Full pending projection paths on scripted transactions, not MySQL. */
final class TransitionalProjectionPendingReplayTest
{
    private static function fixture():array
    {
        $move='00000000-0000-4000-8000-000000000001';
        $p=Projection::plan('TRANSFER',[['movement_uuid'=>$move,'origin'=>17,'destination'=>18,'cents'=>3000]],
            [17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]]);
        $journal=[];$web=[];
        foreach ($p['rows'] as $i=>$row) {
            $id=$row['enrollment_id'];
            $journal[]=['UUID_EVENT'=>sprintf('00000000-0000-4000-8000-%012d',10+$i),
                'RESOURCE_TYPE'=>'TRANSITIONAL_FUND_PROJECTION','RESOURCE_ID'=>(string)$id,
                'CORRELATION_ID'=>$p['operation'],'ACTION'=>'FUND_PROJECTION_PREPARED','RESULT'=>'PENDING',
                'CAUSATION_ID'=>null,'BEFORE_HASH'=>null,'AFTER_HASH'=>$p['sha256'],
                'CHANGESET_JSON'=>json_encode($p,JSON_THROW_ON_ERROR)];
            $web[$id]=['ID'=>$id,'IDPAG'=>$row['idpag'],'TIPUS_INSC'=>'I',
                'PAGAMENT'=>$id===17?'50.00':'10.00','A_PAGAR'=>'100.00','INSC CURS'=>'1','DATA PAG'=>'2026-12-01'];
        }
        $movement=['UUID_MOVEMENT'=>$move,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','ID_INSC_ORIGEN'=>17,
            'ID_INSC_DESTI'=>18,'IMPORT'=>'30.00','CURRENCY'=>'EUR','UUID_CREDIT'=>null,
            'SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null];
        return [$p['operation'],$journal,$web,$movement];
    }

    private static function audit():array
    {
        return ['request_id'=>'test-1986-pending','source_environment'=>'DEV','source_channel'=>'CLI','actor_type'=>'SYSTEM'];
    }

    private static function run(string $op,PendingReplayPdo $sif,PendingReplayPdo $web):array
    {
        // Test-only callback; not proof of an all-channel production fence.
        return (new Projection())->recover($sif,$web,$op,self::audit(),static fn()=>true);
    }

    public function testPendingTransferAppliesAbsoluteTargetsThenConfirms():void
    {
        [$op,$journal,$rows,$movement]=self::fixture();
        $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
        Assert::same(['status'=>'ACKNOWLEDGED','operation'=>$op,'reused'=>false],self::run($op,$sif,$web));
        Assert::same(['20.00','40.00'],array_column($web->web,'PAGAMENT'));
        Assert::same(2,$web->updates);
        Assert::same(1,$web->commits);
        Assert::same(1,$sif->commits);
        Assert::same(2,$sif->appends);
        Assert::same(true,Projection::decodeJournal($op,$sif->journal)['acknowledged']);
        Assert::same(array_column($journal,'UUID_EVENT'),array_column(array_slice($sif->journal,2),'CAUSATION_ID'));
        Assert::same($rows[17]['DATA PAG'],$web->web[17]['DATA PAG']);
        Assert::same($rows[18]['A_PAGAR'],$web->web[18]['A_PAGAR']);
        Assert::same(array_reverse($sif->acquired),$sif->released);
    }

    public function testAckFailureAfterWebCommitAndUncertainWebCommitRecoverWithoutDuplicateUpdate():void
    {
        foreach (['second_ack','web_commit_reply'] as $mode) {
            [$op,$journal,$rows,$movement]=self::fixture();
            $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
            if ($mode==='second_ack') $sif->failSecondAck=true;
            else $web->loseCommitReply=true;
            $failure=Assert::throws(\RuntimeException::class,fn()=>self::run($op,$sif,$web));
            Assert::same('Projection outcome requires reconciliation; recover same durable intent',$failure->getMessage());
            Assert::same(['20.00','40.00'],array_column($web->web,'PAGAMENT'));
            Assert::same(2,$web->updates);
            Assert::same($journal,$sif->journal);
            Assert::same(1,$sif->rollbacks);
            Assert::same(0,$web->rollbacks);
            // New sessions, with only the simulated durable state copied.
            $nextSif=new PendingReplayPdo(13,$sif->journal,[],$movement);
            $nextWeb=new PendingReplayPdo(35,[],$web->web);
            Assert::same(['status'=>'ACKNOWLEDGED','operation'=>$op,'reused'=>true],self::run($op,$nextSif,$nextWeb));
            Assert::same(0,$nextWeb->updates);
            Assert::same(2,$nextSif->appends);
            Assert::same(true,Projection::decodeJournal($op,$nextSif->journal)['acknowledged']);
            Assert::same(['20.00','40.00'],array_column($nextWeb->web,'PAGAMENT'));
        }
    }

    public function testUncertainSifCommitReconcilesBothDurableOutcomes():void
    {
        foreach (['persisted_reply_lost','not_persisted'] as $mode) {
            [$op,$journal,$rows,$movement]=self::fixture();
            $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
            $persisted=$mode==='persisted_reply_lost';
            $sif->loseCommitReply=$persisted;
            $sif->failCommitBeforePersistence=!$persisted;
            $failure=Assert::throws(\RuntimeException::class,fn()=>self::run($op,$sif,$web));
            Assert::same('Projection outcome requires reconciliation; recover same durable intent',$failure->getMessage());
            Assert::same(['20.00','40.00'],array_column($web->web,'PAGAMENT'));
            Assert::same(2,$web->updates);
            Assert::same(2,$sif->appends);
            Assert::same($persisted?0:1,$sif->rollbacks);
            Assert::same($persisted,Projection::decodeJournal($op,$sif->journal)['acknowledged']);
            Assert::same(array_reverse($sif->acquired),$sif->released);
            $nextSif=new PendingReplayPdo(13,$sif->journal,[],$movement);
            $nextWeb=new PendingReplayPdo(35,[],$web->web);
            Assert::same(['status'=>'ACKNOWLEDGED','operation'=>$op,'reused'=>true],self::run($op,$nextSif,$nextWeb));
            Assert::same(0,$nextWeb->updates);
            Assert::same($persisted?0:2,$nextSif->appends);
            Assert::same(true,Projection::decodeJournal($op,$nextSif->journal)['acknowledged']);
            Assert::same(4,count($nextSif->journal));
            Assert::same(['20.00','40.00'],array_column($nextWeb->web,'PAGAMENT'));
        }
    }

    public function testFenceLossAfterCasRollsBackBeforeAck():void
    {
        [$op,$journal,$rows,$movement]=self::fixture();
        $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
        $calls=0;
        $fence=static function()use(&$calls):bool{return ++$calls===1;};
        Assert::throws(\DomainException::class,fn()=>(new Projection())->recover($sif,$web,$op,self::audit(),$fence));
        Assert::same(2,$calls);
        Assert::same(2,$web->updates);
        Assert::same(0,$web->commits);
        Assert::same($rows,$web->web);
        Assert::same(0,$sif->appends);
        Assert::same($journal,$sif->journal);
        Assert::same(1,$sif->rollbacks);
        Assert::same(1,$web->rollbacks);
    }

    public function testSecondWebUpdateFailureRollsBackFirstUpdate():void
    {
        foreach (['zero_rows','exception','changed_idpag'] as $mode) {
            [$op,$journal,$rows,$movement]=self::fixture();
            $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
            $web->secondUpdateFailure=$mode;
            $failure=Assert::throws($mode==='exception'?PDOException::class:\DomainException::class,
                fn()=>self::run($op,$sif,$web));
            Assert::same($mode==='exception'?'Simulated second WEB update failure':'REVIEW: WEB CAS failed',$failure->getMessage());
            Assert::same(1,$web->updates);
            Assert::same($rows,$web->web);
            Assert::same($journal,$sif->journal);
            Assert::same(0,$sif->appends);
            Assert::same(0,$web->commits);
            Assert::same(0,$sif->commits);
            Assert::same(1,$web->rollbacks);
            Assert::same(1,$sif->rollbacks);
            $nextSif=new PendingReplayPdo(13,$sif->journal,[],$movement);
            $nextWeb=new PendingReplayPdo(35,[],$web->web);
            Assert::same(['status'=>'ACKNOWLEDGED','operation'=>$op,'reused'=>false],self::run($op,$nextSif,$nextWeb));
            Assert::same(2,$nextWeb->updates);
            Assert::same(['20.00','40.00'],array_column($nextWeb->web,'PAGAMENT'));
            Assert::same(true,Projection::decodeJournal($op,$nextSif->journal)['acknowledged']);
        }
    }

    public function testChangedOrSharedIdpagBlocksPendingRecovery():void
    {
        foreach (['changed','shared'] as $mode) {
            [$op,$journal,$rows,$movement]=self::fixture();
            if ($mode==='changed') $rows[18]['IDPAG']=99;
            else $rows[19]=['ID'=>19,'IDPAG'=>12]+$rows[18];
            $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
            $failure=Assert::throws(\DomainException::class,fn()=>self::run($op,$sif,$web));
            Assert::same($mode==='changed'?'REVIEW: changed or unsupported WEB enrollment':'REVIEW: shared or changed IDPAG',$failure->getMessage());
            Assert::same($rows,$web->web);
            Assert::same($journal,$sif->journal);
            Assert::same(0,$web->updates);
            Assert::same(0,$sif->appends);
            Assert::same(0,$web->commits);
            Assert::same(0,$sif->commits);
            Assert::same(1,$web->rollbacks);
            Assert::same(1,$sif->rollbacks);
        }
    }

    public function testFinalWebPostconditionCoversEveryEnrollment():void
    {
        foreach (['PAGAMENT'=>'21.00','A_PAGAR'=>'99.00','DATA PAG'=>'2026-12-02',
            'INSC CURS'=>'X','TIPUS_INSC'=>'','IDPAG'=>99] as $field=>$value) {
            [$op,$journal,$rows,$movement]=self::fixture();
            $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
            // Fault injection inside the simulated transaction, not real concurrency.
            $web->afterSecondUpdate=[$field=>$value];
            Assert::throws(\DomainException::class,fn()=>self::run($op,$sif,$web));
            Assert::same(2,$web->updates);
            Assert::same($rows,$web->web);
            Assert::same($journal,$sif->journal);
            Assert::same(0,$web->commits);
            Assert::same(0,$sif->commits);
            Assert::same(0,$sif->appends);
            Assert::same(1,$web->rollbacks);
            Assert::same(1,$sif->rollbacks);
        }
    }

    public function testFinalAckReadbackRequiresExactPersistedEvents():void
    {
        foreach (['missing_second','wrong_cause','changed_prepare_identity','changed_ack_identity'] as $mode) {
            [$op,$journal,$rows,$movement]=self::fixture();
            $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
            $sif->ackReadbackFault=$mode;
            $failure=Assert::throws(\RuntimeException::class,fn()=>self::run($op,$sif,$web));
            Assert::same('Projection outcome requires reconciliation; recover same durable intent',$failure->getMessage());
            Assert::same(true,$failure->getPrevious() instanceof \DomainException);
            Assert::same(['20.00','40.00'],array_column($web->web,'PAGAMENT'));
            Assert::same(1,$web->commits);
            Assert::same(2,$web->updates);
            Assert::same($journal,$sif->journal);
            Assert::same(2,$sif->appends);
            Assert::same(0,$sif->commits);
            Assert::same(1,$sif->rollbacks);
            $nextSif=new PendingReplayPdo(13,$sif->journal,[],$movement);
            $nextWeb=new PendingReplayPdo(35,[],$web->web);
            Assert::same(['status'=>'ACKNOWLEDGED','operation'=>$op,'reused'=>true],self::run($op,$nextSif,$nextWeb));
            Assert::same(0,$nextWeb->updates);
            Assert::same(2,$nextSif->appends);
            Assert::same(true,Projection::decodeJournal($op,$nextSif->journal)['acknowledged']);
        }
    }

    public function testMixedWebStateIsRejectedBeforeMutation():void
    {
        [$op,$journal,$rows,$movement]=self::fixture();$rows[17]['PAGAMENT']='20.00';
        $sif=new PendingReplayPdo(12,$journal,[],$movement);$web=new PendingReplayPdo(34,[],$rows);
        Assert::throws(\DomainException::class,fn()=>self::run($op,$sif,$web));
        Assert::same($rows,$web->web);
        Assert::same($journal,$sif->journal);
        Assert::same(0,$web->updates);
        Assert::same(0,$sif->appends);
        Assert::same(1,$web->rollbacks);
        Assert::same(1,$sif->rollbacks);
    }
}

final class PendingReplayPdo extends PDO
{
    public bool $active=false,$failSecondAck=false,$loseCommitReply=false,$failCommitBeforePersistence=false;
    public ?string $secondUpdateFailure=null;
    public array $afterSecondUpdate=[];
    public ?string $ackReadbackFault=null;
    public int $updates=0,$appends=0,$commits=0,$rollbacks=0;
    public array $acquired=[],$released=[],$owned=[];
    private array $backup=[];
    public function __construct(private int $session,public array $journal,public array $web,private array $movement=[]) {}
    public function getAttribute(int $attribute):mixed
    {
        return match($attribute) {PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
            default=>throw new \LogicException('Unexpected attribute')};
    }
    public function inTransaction():bool {return $this->active;}
    public function beginTransaction():bool {$this->backup=[$this->journal,$this->web];$this->active=true;return true;}
    public function commit():bool
    {
        $this->commits++;
        if ($this->failCommitBeforePersistence) return false;
        $this->active=false;$this->backup=[];
        if ($this->loseCommitReply) throw new PDOException('Simulated lost commit reply after persistence');
        return true;
    }
    public function rollBack():bool
    {
        $this->rollbacks++;[$this->journal,$this->web]=$this->backup;$this->active=false;return true;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new PendingReplayStatement(function(array $args) use ($query):array {
            if ($query==='SELECT CONNECTION_ID()') return [[$this->session]];
            if ($query==='SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)') return [[isset($this->owned[$args[0]])?1:0]];
            if ($query==='SELECT GET_LOCK(?, 10)') {$this->acquired[]=$args[0];$this->owned[$args[0]]=true;return [[1]];}
            if ($query==='SELECT IS_USED_LOCK(?)') return [[isset($this->owned[$args[0]])?$this->session:null]];
            if ($query==='SELECT RELEASE_LOCK(?)') {$this->released[]=$args[0];unset($this->owned[$args[0]]);return [[1]];}
            if (str_contains($query,'FROM sif_audit_event')) return $this->journal;
            if (str_contains($query,'FROM commercial_operation')) return [];
            if (str_contains($query,'INSERT IGNORE INTO enrollment_payment_flow_lock')) return [];
            if (str_contains($query,'FROM enrollment_payment_flow_lock')) return [[$args[1]]];
            if (str_contains($query,'FROM information_schema.TABLES')) return [['ENGINE'=>'InnoDB']];
            if (str_contains($query,'FROM inscripcions WHERE ID=?')) return isset($this->web[$args[0]])?[$this->web[$args[0]]]:[];
            if (str_contains($query,'FROM inscripcions WHERE IDPAG=?')) {
                return array_values(array_map(static fn($r)=>['ID'=>$r['ID']],array_filter($this->web,static fn($r)=>$r['IDPAG']===$args[0])));
            }
            if (str_contains($query,'SELECT m.* FROM enrollment_fund_movement')) return $args[0]===$this->movement['UUID_MOVEMENT']?[$this->movement]:[];
            if (str_contains($query,'FROM enrollment_fund_movement m')&&str_contains($query,'m.ID_INSC_ORIGEN = ? OR m.ID_INSC_DESTI = ?')) {
                return [['MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>$args[0],
                    'IMPORT'=>$args[0]===17?'50.00':'10.00'],$this->movement];
            }
            if (str_starts_with($query,'UPDATE inscripcions SET PAGAMENT=')) {
                [$after,$id,$idpag,$before]=$args;
                if ($this->updates===1&&$this->secondUpdateFailure==='zero_rows') return [];
                if ($this->updates===1&&$this->secondUpdateFailure==='exception')
                    throw new PDOException('Simulated second WEB update failure');
                if (!$this->active||($this->web[$id]['IDPAG']??null)!==$idpag||$this->web[$id]['PAGAMENT']!==$before) return [];
                $this->updates++;$this->web[$id]['PAGAMENT']=$after;
                if ($this->updates===1&&$this->secondUpdateFailure==='changed_idpag')
                    $this->web[18]['IDPAG']=99;
                if ($this->updates===2&&$this->afterSecondUpdate!==[])
                    $this->web[17]=array_replace($this->web[17],$this->afterSecondUpdate);
                return [[1]];
            }
            if (str_starts_with($query,'INSERT INTO sif_audit_event')) {
                if (!$this->active||$args[4]!=='FUND_PROJECTION_ACK') throw new \LogicException('Unexpected audit write');
                $this->appends++;
                if ($this->failSecondAck&&$this->appends===2) throw new PDOException('Simulated second ACK insert failure');
                $this->journal[]=['UUID_EVENT'=>$args[0],'CORRELATION_ID'=>$args[2],'CAUSATION_ID'=>$args[3],
                    'ACTION'=>$args[4],'RESULT'=>$args[5],'RESOURCE_TYPE'=>$args[6],'RESOURCE_ID'=>$args[7],
                    'BEFORE_HASH'=>$args[14],'AFTER_HASH'=>$args[15],'CHANGESET_JSON'=>$args[16]];
                if ($this->appends===2) {
                    $last=count($this->journal)-1;
                    $replacement='00000000-0000-4000-8000-000000000099';
                    switch ($this->ackReadbackFault) {
                        case 'missing_second': array_pop($this->journal);break;
                        case 'wrong_cause': $this->journal[$last]['CAUSATION_ID']=$replacement;break;
                        case 'changed_prepare_identity':
                            $this->journal[0]['UUID_EVENT']=$replacement;
                            $this->journal[2]['CAUSATION_ID']=$replacement;break;
                        case 'changed_ack_identity': $this->journal[$last]['UUID_EVENT']=$replacement;break;
                    }
                }
                return [[1]];
            }
            throw new \LogicException('Unexpected projection query: '.$query);
        });
    }
}
final class PendingReplayStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private \Closure $read) {}
    public function execute(?array $params=null):bool {$this->rows=($this->read)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
    public function rowCount():int {return count($this->rows);}
    public function errorCode():?string {return '00000';}
}
