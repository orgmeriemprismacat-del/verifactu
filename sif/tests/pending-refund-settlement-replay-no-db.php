<?php
declare(strict_types=1);

// Standalone adapter orchestration test. Deliberate doubles for UC028,
// #2182, FLOW and PDO; does not certify their real journals or effects.
namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if (!$db->inTransaction() || $id!==123) throw new \LogicException('Unexpected FLOW scope');
        }
    }
}
namespace Prisma\Sif\Service {
    final class RefundRegistrationWorkflow {
        public static array $settled=[];
        public static array $manifest=[];
        public static int $prepared=0;
        public static int $handoffs=0;
        public function __construct(private \PDO $db,array $config) {}
        public function usesTransitionalProjectionConnection(\PDO $db):bool {
            return $this->db===$db && $db->inTransaction();
        }
        public function verifiedSettledTransitionalProjectionPlan(string $registration):array { return self::$settled; }
        public function verifiedTransitionalSettlementHandoff(string $registration):array {
            ++self::$handoffs;
            throw new \LogicException('Fixture must stop before new monetary settlement');
        }
        public function prepareSettledTransitionalProjection(string $registration,array $audit):array {
            ++self::$prepared;
            return self::$manifest;
        }
    }
    final class TransitionalEnrollmentPaymentProjection {
        public static ?array $state=null;
        public static array $loads=[];
        public static function normalizeStored(array $manifest):array { return $manifest; }
        public function load(\PDO $db,string $operation,bool $locked=true,bool $noWait=false):?array {
            self::$loads[]=[$operation,$locked,$noWait];
            return self::$state;
        }
    }
    final class RefundRegistrationJournal {
        public function load(...$args):?array { return null; }
    }
    final class PaymentAuditContextFactory {
        public function build(...$args):array { return []; }
    }
}
namespace {
    use Prisma\Sif\Service\PendingRefundCases as Cases;
    use Prisma\Sif\Service\RefundRegistrationWorkflow as Workflow;
    use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
    require dirname(__DIR__).'/src/autoload.php';

    final class SettlementReplayStatement extends PDOStatement {
        public function __construct(private mixed $value,private array $expected) {}
        public function execute(?array $params=null):bool {
            if ($params!==$this->expected) throw new LogicException('Unexpected SQL parameters');
            return true;
        }
        public function fetchColumn(int $column=0):mixed { return $this->value; }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array { return $this->value; }
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed { return $this->value; }
    }
    final class SettlementReplayPdo extends PDO {
        public const CASE_ID='cae00001-1234-4234-8234-012345678901';
        public const ACTOR='fixture';
        public bool $active=true;
        public mixed $prior=self::CASE_ID;
        public bool $grant=true;
        public array $operations=[];
        public array $unlinked=[];
        public int $gapReads=0;
        public function __construct(private string $registration) {}
        public function getAttribute(int $attribute):mixed { return PDO::ERRMODE_EXCEPTION; }
        public function inTransaction():bool { return $this->active; }
        public function prepare(string $query,array $options=[]):PDOStatement|false {
            $case=self::CASE_ID;
            $actor=self::ACTOR;
            if (str_starts_with($query,'SELECT DISTINCT enrollment_id'))
                return new SettlementReplayStatement(['123'],[$case]);
            if (str_starts_with($query,'SELECT c.* FROM pending_refund_case'))
                return new SettlementReplayStatement($this->grant?['state'=>'AUTHORIZED']:false,[$case,$actor]);
            if (str_starts_with($query,'SELECT case_id FROM pending_refund_settlement'))
                return new SettlementReplayStatement($this->prior,[$this->registration]);
            if (str_starts_with($query,'SELECT c.case_id FROM pending_refund_case'))
                return new SettlementReplayStatement($this->grant?$case:false,[$case,$actor]);
            if (str_starts_with($query,'SELECT DISTINCT a.RESOURCE_ID')) {
                ++$this->gapReads;
                if (!str_ends_with($query,'FOR UPDATE NOWAIT')) throw new LogicException('Gap read not locked');
                return new SettlementReplayStatement($this->unlinked,['FAC044:'.$case,'$.case.reservation_proof.cases."'.$case.'"',$case]);
            }
            if (str_starts_with($query,'SELECT DISTINCT CORRELATION_ID')) {
                if (!str_ends_with($query,'FOR UPDATE NOWAIT')) throw new LogicException('Replay read not locked');
                return new SettlementReplayStatement($this->operations,[$this->registration]);
            }
            throw new LogicException('Unexpected SQL or mutation: '.$query);
        }
    }
    function replayCheck(bool $ok):void { if (!$ok) throw new LogicException('Unexpected replay result'); }
    function replayReject(callable $fn):void {
        try { $fn(); } catch (DomainException) { return; }
        throw new LogicException('Unsafe replay accepted');
    }
    $reg=str_repeat('a',64);$op=str_repeat('b',64);$foreign=str_repeat('c',64);
    $case=SettlementReplayPdo::CASE_ID;$actor=SettlementReplayPdo::ACTOR;
    $identity=['actor_id'=>$actor,'roles'=>['GESTIO']];
    $config=['refund_registration'=>['enabled'=>true,'transitional_only'=>true,'write_roles'=>['GESTIO']]];
    $plan=['kind'=>'REFUND','refund_case_id'=>$reg,'operation'=>$op];
    $env=['SIF_ENV'=>'development','SIF_PENDING_REFUNDS_DEV'=>'1','SIF_PENDING_REFUNDS_WRITE_DEV'=>'1','SIF_PENDING_REFUNDS_RECONCILE_DEV'=>'1'];
    $old=[];
    foreach ($env as $key=>$value) { $old[$key]=getenv($key); putenv($key.'='.$value); }
    try {
        $db=new SettlementReplayPdo($reg);$queue=new Cases($db);
        Workflow::$settled=['pending_case_id'=>$case,'uuid_payment'=>'payment'];
        Workflow::$manifest=$plan;
        $run=fn()=>$queue->reconcileUnlinkedRegistration($case,$reg,$identity,'Fixture',$config);
        $count=0;
        foreach ([[],[$op,$foreign],['bad']] as $matches) {
            $db->operations=$matches;replayReject($run);
            replayCheck(Workflow::$prepared===0);++$count;
        }
        $db->operations=[$op];
        foreach ([null,['plan'=>$plan,'acknowledged'=>'yes'],['plan'=>array_replace($plan,['refund_case_id'=>$foreign]),'acknowledged'=>false]] as $state) {
            Projection::$state=$state;replayReject($run);
            replayCheck(Workflow::$prepared===0);++$count;
        }
        foreach ([false,true] as $ack) {
            Projection::$state=['plan'=>$plan,'acknowledged'=>$ack];
            replayCheck($run()===$op && end(Projection::$loads)===[$op,true,true]);++$count;
        }
        replayCheck(Workflow::$prepared===2 && $db->gapReads===0);
        Workflow::$manifest=array_replace($plan,['operation'=>$foreign]);
        replayReject($run);replayCheck(Workflow::$prepared===3);++$count;
        Workflow::$manifest=$plan;
        $db->grant=false;replayReject($run);$db->grant=true;++$count;
        $db->prior='foreign-case';replayReject($run);++$count;
        $db->prior=false;
        foreach ([[],[$foreign],[$reg,$foreign]] as $candidates) {
            $db->unlinked=$candidates;replayReject($run);
            replayCheck(Workflow::$handoffs===0 && Workflow::$prepared===3);++$count;
        }
        echo "PASS FAC044 settlement replay orchestration: $count scenarios\n";
    } finally {
        foreach ($old as $key=>$value) putenv($value===false?$key:$key.'='.$value);
    }
}
