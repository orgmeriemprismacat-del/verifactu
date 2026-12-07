<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if (!$db instanceof \Uc090IntentDb || !$db->inTransaction() || $id !== 71) {
                throw new \DomainException('UC090 bank intent enrollment lock unavailable.');
            }
            $db->steps[]='FLOW';
        }
    }
}

namespace Prisma\Sif\Service {
    final class LateDiscountPendingReviewFence {
        public function assertEnrollmentReady(\PDO $db,int $id):void {
            if (!$db instanceof \Uc090IntentDb || !$db->inTransaction()
                || $id!==71 || end($db->steps)!=='FLOW') {
                throw new \DomainException('UC090 review is not serialized by enrollment mutex.');
            }
            $db->steps[]='REVIEW';
            if($db->pending)throw new \DomainException('UC090 pending discount');
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountCourseIntentReviewBoundary.php';
}

namespace {
    use Prisma\Sif\Service\LateDiscountCourseIntentReviewBoundary;

    final class Uc090IntentDb extends \PDO {
        public bool $active=false;
        public bool $pending=false;
        public bool $unknownCommit=false;
        public bool $unknownRollback=false;
        public int $begins=0;
        public int $commits=0;
        public int $rollbacks=0;
        public array $steps=[];
        public function __construct(){}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool {
            if($this->active)throw new \LogicException('Nested transaction');
            ++$this->begins;$this->active=true;$this->steps[]='BEGIN';
            return true;
        }
        public function commit():bool {
            if($this->unknownCommit)return false;
            ++$this->commits;$this->active=false;$this->steps[]='COMMIT';return true;
        }
        public function rollBack():bool {
            if($this->unknownRollback)return false;
            ++$this->rollbacks;$this->active=false;$this->steps[]='ROLLBACK';return true;
        }
    }

    $n=0;
    $check=static function(bool $condition,string $reason)use(&$n):void {
        if(!$condition)throw new \RuntimeException('UC090 course intent boundary: '.$reason);
        ++$n;
    };
    $deny=static function(\Closure $execute,string $reason)use($check):void {
        try {$execute();}
        catch(\DomainException|\LogicException|\RuntimeException|\InvalidArgumentException $error) {
            $check(true,$reason);
            return;
        }
        throw new \RuntimeException('Expected UC090 intent rejection: '.$reason);
    };
    $gate=new LateDiscountCourseIntentReviewBoundary();
    $db=new Uc090IntentDb();
    $issued=0;
    $persist=static function()use(&$issued,$db):array {
        if(!$db->inTransaction() || end($db->steps)!=='REVIEW') {
            throw new \RuntimeException('UC090 intent persisted outside review/mutex.');
        }
        ++$issued;$db->steps[]='PERSIST';
        return ['status'=>'PENDING','ds_order'=>'0000ABCDEF','idempotency_reused'=>false];
    };
    $result=$gate->issue($db,71,$persist);
    $check($result['ds_order']==='0000ABCDEF','returns exact bank intent only after review');
    $check($db->commits===1&&!$db->active,'owns and commits standalone transaction');
    $check($db->steps===['BEGIN','FLOW','REVIEW','PERSIST','COMMIT'],'canonical lock order');
    $check($issued===1,'issues only once');
    $db->steps=[];$db->beginTransaction();
    $result=$gate->issue($db,71,$persist);
    $check($db->commits===1 && $db->inTransaction(),'borrowed transaction is not committed');
    $check($db->steps===['BEGIN','FLOW','REVIEW','PERSIST'],'nested action preserves caller lock');
    $db->rollBack();
    $db->steps=[];$db->pending=true;
    $before=$issued;
    $deny(fn()=>$gate->issue($db,71,$persist),'pending case denies fresh intent');
    $check($issued===$before,'pending denies persistence');
    $check($db->rollbacks===2 && !$db->inTransaction(),'pending rolls back standalone transaction');
    $deny(fn()=>$gate->issue($db,71,
        static fn():array=>['status'=>'PENDING','ds_order'=>'0000ABCDEF','idempotency_reused'=>true]),
        'pending review also denies idempotent DS_ORDER replay');
    $db->pending=false;
    $deny(fn()=>$gate->issue($db,0,$persist),'missing enrollment source');
    $deny(fn()=>$gate->issue($db,2147483648,$persist),'invalid enrollment scope');
    $deny(fn()=>$gate->issue($db,71,static fn():array=>['status'=>'FAILED','ds_order'=>'0000ABCDEF']),
        'nonpayable bank intent result denied');
    $deny(fn()=>$gate->issue($db,71,static fn():array=>[]),
        'missing DS_ORDER never acknowledged');
    $db->unknownCommit=true;
    $sent=$issued;
    $deny(fn()=>$gate->issue($db,71,$persist),'commit ACK ambiguous never success');
    $check($issued===$sent+1,'ambiguous commit attempted bank issuance only once');
    $check(!$db->active,'commit ACK failure attempts safe rollback');
    $db->unknownCommit=false;
    $db->pending=true;$db->unknownRollback=true;
    $deny(fn()=>$gate->issue($db,71,$persist),'unknown rollback requires reconciliation');
    $check($db->active,'uncertain database rollback never reported committed');
    echo "$n PASS / 0 FAIL\n";
}
