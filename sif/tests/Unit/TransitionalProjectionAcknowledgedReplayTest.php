<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Tests\Support\Assert;

/** Full recover() ACK replay path, scripted PDO, not a MySQL integration test. */
final class TransitionalProjectionAcknowledgedReplayTest
{
    private static function fixture():array
    {
        $p=Projection::plan('TRANSFER',[
            ['movement_uuid'=>'00000000-0000-4000-8000-000000000001','origin'=>17,'destination'=>18,'cents'=>3000]],
            [17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]]);
        $rows=[];
        foreach (['FUND_PROJECTION_PREPARED','FUND_PROJECTION_ACK'] as $action) {
            foreach ([17,18] as $i=>$id) {
                $ack=$action==='FUND_PROJECTION_ACK';
                $rows[]=['UUID_EVENT'=>sprintf('00000000-0000-4000-8000-%012d',10+$i+($ack?2:0)),
                    'RESOURCE_TYPE'=>'TRANSITIONAL_FUND_PROJECTION','RESOURCE_ID'=>(string)$id,
                    'CORRELATION_ID'=>$p['operation'],'ACTION'=>$action,'RESULT'=>$ack?'APPLIED':'PENDING',
                    'CAUSATION_ID'=>$ack?$rows[$i]['UUID_EVENT']:null,'BEFORE_HASH'=>null,
                    'AFTER_HASH'=>$p['sha256'],'CHANGESET_JSON'=>json_encode($p,JSON_THROW_ON_ERROR)];
            }
        }
        return [$p['operation'],$rows];
    }

    public function testAcknowledgedIntentNeverWritesWebOrRepeatsMovement():void
    {
        [$op,$rows]=self::fixture();
        $sif=new AcknowledgedReplayPdo(12,$rows);$web=new AcknowledgedReplayPdo(34,[]);
        $p=new Projection();
        $fence=static function():bool {throw new \LogicException('ACK replay must not invoke mutation fence');};
        Assert::same(['status'=>'ACKNOWLEDGED','operation'=>$op,'reused'=>true],$p->recover($sif,$web,$op,[],$fence));
        Assert::same([17,18],$sif->flow);
        Assert::same([false,true],$sif->journalReads);
        Assert::same(1,$sif->commits);
        Assert::same(0,$web->begins);
        Assert::same(0,$web->commits);
        Assert::same(array_reverse($sif->acquired),$sif->released);
        Assert::same([],$sif->owned);
        Assert::same(false,$sif->active);
        Assert::same(['session','session','session'],$web->reads);
    }

    public function testChangedJournalAfterFlowDoesNotConfirmOrWrite():void
    {
        [$op,$rows]=self::fixture();
        $sif=new AcknowledgedReplayPdo(12,$rows);$web=new AcknowledgedReplayPdo(34,[]);
        $sif->lockedJournal=array_slice($rows,0,3);
        Assert::throws(\DomainException::class,fn()=>(new Projection())->recover($sif,$web,$op,[],static fn()=>false));
        Assert::same(0,$sif->commits);
        Assert::same(1,$sif->rollbacks);
        Assert::same(0,$web->begins);
        Assert::same(array_reverse($sif->acquired),$sif->released);
        Assert::same([],$sif->owned);
        Assert::same(false,$sif->active);
    }
}

final class AcknowledgedReplayPdo extends PDO
{
    public bool $active=false;
    public int $begins=0,$commits=0,$rollbacks=0;
    public array $reads=[],$acquired=[],$released=[],$owned=[],$flow=[],$journalReads=[];
    public ?array $lockedJournal=null;
    public function __construct(private int $session,private array $journal) {}
    public function getAttribute(int $attribute):mixed
    {
        return match($attribute) {PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
            default=>throw new \LogicException('Unexpected attribute')};
    }
    public function inTransaction():bool {return $this->active;}
    public function beginTransaction():bool {$this->begins++;$this->active=true;return true;}
    public function commit():bool {$this->commits++;$this->active=false;return true;}
    public function rollBack():bool {$this->rollbacks++;$this->active=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new AcknowledgedReplayStatement(function(array $args) use ($query):array {
            if ($query==='SELECT CONNECTION_ID()') {$this->reads[]='session';return [[$this->session]];}
            if ($query==='SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)') return [[isset($this->owned[$args[0]])?1:0]];
            if ($query==='SELECT GET_LOCK(?, 10)') {$this->acquired[]=$args[0];$this->owned[$args[0]]=true;return [[1]];}
            if ($query==='SELECT IS_USED_LOCK(?)') return [[isset($this->owned[$args[0]])?$this->session:null]];
            if ($query==='SELECT RELEASE_LOCK(?)') {$this->released[]=$args[0];unset($this->owned[$args[0]]);return [[1]];}
            if (str_contains($query,'FROM sif_audit_event')) {
                $locked=str_contains($query,'FOR UPDATE');$this->journalReads[]=$locked;
                return $locked?($this->lockedJournal??$this->journal):$this->journal;
            }
            if (str_contains($query,'FROM commercial_operation')) return [];
            if (str_contains($query,'INSERT IGNORE INTO enrollment_payment_flow_lock')) {$this->flow[]=(int)$args[1];return [];}
            if (str_contains($query,'FROM enrollment_payment_flow_lock')) return [[$args[1]]];
            throw new \LogicException('Unexpected query in ACK replay: '.$query);
        });
    }
}
final class AcknowledgedReplayStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private \Closure $read) {}
    public function execute(?array $params=null):bool {$this->rows=($this->read)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
    public function errorCode():?string {return '00000';}
}
