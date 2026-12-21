<?php
declare(strict_types=1);

// Standalone orchestration regression. Deliberate doubles for PDO, UC028
// journal/proof and #2182; does not certify real monetary effects or ACKs.
namespace Prisma\Sif\Service {
    final class RefundRegistrationWorkflow {
        public static array $plans=[],$handoffs=[];
        public static bool $owns=true;
        public function __construct(private \PDO $db,array $config) {}
        public function usesTransitionalProjectionConnection(\PDO $db):bool {
            return self::$owns && $db===$this->db && $db->inTransaction();
        }
        public function verifiedSettledTransitionalProjectionPlan(string $id):array { return self::$plans[$id]; }
        public function verifiedTransitionalSettlementHandoff(string $id):array { return self::$handoffs[$id]; }
    }
    final class TransitionalEnrollmentPaymentProjection {
        public static array $states=[];
        public static function normalizeStored(array $plan):array { return $plan; }
        public function load(\PDO $db,string $operation,bool $locked=true,bool $noWait=false):?array {
            if (!$locked||!$noWait||!$db->inTransaction()) throw new \LogicException('Projection must be locked');
            return self::$states[$operation]??null;
        }
    }
    final class RefundRegistrationJournal {
        public static array $cases=[];
        public function load(\PDO $db,string $id,bool $locked=true):?array {
            if (!$locked||!$db->inTransaction()) throw new \LogicException('Journal must be locked');
            return self::$cases[$id]??null;
        }
    }
    final class RefundRegistrationSourceResolver {
        public static function cents(string $amount):int {
            if (!preg_match('/^[0-9]+\.[0-9]{2}$/D',$amount)) throw new \DomainException('Invalid fixture amount');
            return (int)str_replace('.','',$amount);
        }
    }
    final class RefundRegistrationSettlementProof {
        public static function assertMatches(?array $row,string $case,string $payment,int $cents,?int $version):void {
            if (!$row||$row['case_id']!==$case||$row['uuid_payment']!==$payment
                ||(int)$row['cents']!==$cents||(int)$row['version']<=$version||$row['action_name']!=='PARTIAL')
                throw new \DomainException('Settlement mismatch');
        }
    }
}
namespace {
    use Prisma\Sif\Service\PendingRefundCases as Cases;
    use Prisma\Sif\Service\RefundRegistrationWorkflow as Workflow;
    use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
    use Prisma\Sif\Service\RefundRegistrationJournal as Journal;
    require dirname(__DIR__).'/src/Service/PendingRefundCases.php';
    final class ReuseStatement extends PDOStatement {
        public function __construct(private mixed $value,private array $expected) {}
        public function execute(?array $params=null):bool {
            if ($params!==$this->expected) throw new LogicException('Unexpected SQL parameters');
            return true;
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array { return $this->value; }
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed { return $this->value; }
    }
    final class ReusePdo extends PDO {
        public bool $active=true;
        public array $settlements=[],$operations=[],$binding=[];
        public function __construct(private string $id) {}
        public function getAttribute(int $attribute):mixed { return PDO::ERRMODE_EXCEPTION; }
        public function inTransaction():bool { return $this->active; }
        public function prepare(string $sql,array $options=[]):PDOStatement|false {
            if (str_starts_with($sql,'SELECT registration_id,uuid_payment,cents,version')) {
                if (!str_ends_with($sql,'FOR UPDATE NOWAIT')) throw new LogicException('Settlement read must be locked');
                return new ReuseStatement($this->settlements,[$this->id]);
            }
            if (str_starts_with($sql,'SELECT DISTINCT CORRELATION_ID')) {
                if (!str_ends_with($sql,'FOR UPDATE NOWAIT')) throw new LogicException('Projection read must be locked');
                $reg=array_key_first($this->operations);
                // The fixture uses one historical registration at a time.
                return new ReuseStatement($this->operations[$reg],[$reg]);
            }
            if (str_starts_with($sql,'SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name')) {
                if (!str_ends_with($sql,'FOR UPDATE')) throw new LogicException('Binding read must be locked');
                $reg=array_key_first($this->binding);
                return new ReuseStatement($this->binding[$reg],[$reg,$this->id,'actor']);
            }
            throw new LogicException('Unexpected SQL or mutation: '.$sql);
        }
    }
    function check(bool $ok):void { if (!$ok) throw new LogicException('Unexpected partial reuse proof'); }
    function reject(callable $fn):void {
        try { $fn(); } catch (DomainException) { return; }
        throw new RuntimeException('Unsafe partial proof accepted');
    }
    $id='11111111-1111-4111-8111-111111111111';
    $payment='22222222-2222-4222-8222-222222222222';
    $lot='33333333-3333-4333-8333-333333333333';
    $move='44444444-4444-4444-8444-444444444444';
    $reg=str_repeat('a',64);$op=str_repeat('b',64);$other=str_repeat('c',64);
    $row=['case_id'=>$id,'state'=>'PARTIAL','confirmed_cents'=>'3000','version'=>'3'];
    $cfg=['refund_registration'=>['enabled'=>true,'transitional_only'=>true]];
    $settlement=['registration_id'=>$reg,'uuid_payment'=>$payment,'cents'=>'3000','version'=>'2'];
    $plan=['case_id'=>$reg,'uuid_payment'=>$payment,'currency'=>'EUR','refund_cents'=>3000,
        'enrollments'=>[['enrollment_id'=>42,'refund_cents'=>3000,'movement_uuids'=>[$move]]]];
    $handoff=['plan'=>$plan,'pending_case_id'=>$id,'reserved_selection'=>[42=>[$lot=>3000]],
        'baseline'=>[42=>['idpag'=>43,'before_cents'=>5000]]];
    $manifest=['kind'=>'REFUND','refund_case_id'=>$reg,'operation'=>$op,'movements'=>[$move],
        'rows'=>[['enrollment_id'=>42,'idpag'=>43,'before_cents'=>5000,'after_cents'=>2000]]];
    $journal=['case_id'=>$reg,'state'=>'COMPLETED','input'=>['decision_ref'=>'FAC044:'.$id],
        'reservation_proof'=>['case_id'=>$id,'version'=>1],'result'=>['uuid_payment'=>$payment],'evidence'=>['amount'=>'30.00']];
    $db=new ReusePdo($id);$cases=new Cases($db);
    $read=new ReflectionMethod(Cases::class,'verifiedReuseConsumption');
    $reset=static function()use($db,$settlement,$reg,$op,$plan,$id,$handoff,$manifest,$journal):void {
        $db->active=true;$db->settlements=[$settlement];$db->operations=[$reg=>[$op]];
        $db->binding=[$reg=>$settlement+['case_id'=>$id,'action_name'=>'PARTIAL']];
        Workflow::$owns=true;Workflow::$plans=[$reg=>$plan+['pending_case_id'=>$id]];
        Workflow::$handoffs=[$reg=>$handoff];Projection::$states=[$op=>['plan'=>$manifest,'acknowledged'=>true]];
        Journal::$cases=[$reg=>$journal];
    };
    $run=fn(array $r,array $registrations,?array $config)=>$read->invoke($cases,$r,42,$registrations,'actor',$config);
    $reset();check($run($row,[$reg],$cfg)===[$lot=>3000]);$count=1;
    $db->settlements=[];check($run(array_replace($row,['confirmed_cents'=>'0','state'=>'AUTHORIZED']),[],null)===[]);++$count;
    foreach ([
        fn()=>$db->settlements=[],
        fn()=>$db->settlements[0]['cents']='2999',
        fn()=>$db->settlements[0]['version']='4',
        fn()=>Workflow::$owns=false,
        fn()=>Workflow::$plans[$reg]['pending_case_id']='foreign',
        fn()=>Workflow::$handoffs[$reg]['reserved_selection']=[43=>[$lot=>3000]],
        fn()=>Workflow::$handoffs[$reg]['reserved_selection']=[42=>[$lot=>2999]],
        fn()=>Workflow::$handoffs[$reg]['plan']['refund_cents']=2999,
        fn()=>Workflow::$handoffs[$reg]['baseline'][42]['idpag']=44,
        fn()=>Workflow::$handoffs[$reg]['baseline'][42]['before_cents']=6000,
        fn()=>Projection::$states[$op]['acknowledged']=false,
        fn()=>Projection::$states[$op]['plan']['movements']=['other'],
        fn()=>$db->operations[$reg]=[],
        fn()=>$db->operations[$reg]=[$op,$other],
        fn()=>$db->binding[$reg]=false,
        fn()=>Journal::$cases[$reg]['state']='PREVIEWED',
        fn()=>$db->active=false,
    ] as $mutate) {
        $reset();$mutate();reject(fn()=>$run($row,[$reg],$cfg));++$count;
    }
    $reset();reject(fn()=>$run($row,[], $cfg));++$count;
    $reset();reject(fn()=>$run($row,[$other],$cfg));++$count;
    $reset();reject(fn()=>$run($row,[$reg],null));++$count;
    $reset();reject(fn()=>$run($row,[$reg],['refund_registration'=>['enabled'=>true,'transitional_only'=>false]]));++$count;
    echo "PASS FAC044 historical partial reuse proof: $count scenarios\n";
}
