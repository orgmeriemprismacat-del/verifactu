<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    class CommercialOperationRepository {
        public array $before=[];
        public array $after=[];
        public function findByUuid(\PDO $db,string $uuid,bool $locked=false):?array {
            if(!$db instanceof \Uc090LinkDb)throw new \DomainException('Fake PDO required.');
            $db->steps[]=$locked?'OP_LOCK':'OP_PREFLIGHT';
            return $locked?($this->after?:null):($this->before?:null);
        }
    }
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if(!$db instanceof \Uc090LinkDb || !$db->inTransaction() || $id!==71)
                throw new \DomainException('Wrong enrollment lock.');
            $db->steps[]='FLOW';
        }
    }
}

namespace Prisma\Sif\Service {
    final class LateDiscountPendingReviewFence {
        public function assertReady(\PDO $db,string $uuid):void {
            if(!$db instanceof \Uc090LinkDb || !$db->inTransaction())throw new \DomainException('Wrong review lock.');
            $db->steps[]='REVIEW_OPERATION';
            if($db->pending)throw new \DomainException('Pending local review');
        }
        public function assertEnrollmentReady(\PDO $db,int $id):void {
            if($id!==71 || !$db instanceof \Uc090LinkDb || !$db->inTransaction())
                throw new \DomainException('Wrong linked enrollment review');
            $db->steps[]='REVIEW_ENROLLMENT';
            if($db->oldPending)throw new \DomainException('Old UC116 source pending');
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountPaymentLinkReviewBoundary.php';
}

namespace {
    use Prisma\Sif\Service\LateDiscountPaymentLinkReviewBoundary as Link;
    use Prisma\Sif\Repository\CommercialOperationRepository as Repository;

    final class Uc090LinkDb extends \PDO {
        public bool $active=true;
        public bool $pending=false;
        public bool $oldPending=false;
        public array $steps=[];
        public function __construct(){}
        public function inTransaction():bool {return $this->active;}
    }

    $count=0;
    $check=static function(bool $ok,string $name)use(&$count):void {
        if(!$ok)throw new \RuntimeException('UC090 payment link '.$name);
        ++$count;
    };
    $reject=static function(\Closure $call,string $name)use($check):void {
        try{$call();}catch(\DomainException|\LogicException|\InvalidArgumentException $e){
            $check(true,$name);return;
        }
        throw new \RuntimeException('Expected link guard rejection '.$name);
    };

    $boundary=new Link();
    foreach(['INSCRIPCIO','CURS','USOC_ALUMNE','UC116_DOC'] as $type){
        $check(Link::enrollmentScope(['SOURCE_TYPE'=>$type,'SOURCE_ID'=>'71'])===71,
            $type.' direct enrollment');
    }
    $check(Link::enrollmentScope(['SOURCE_TYPE'=>'CURS_PAYMENT',
        'SOURCE_ID'=>'ID_INSC:71|IDPAG:101|PAID_BEFORE:2000'])===71,
        'fractional course enrollment');
    $check(Link::enrollmentScope(['SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'71'])===null,
        'PACK ID is not individual enrollment');
    $check(Link::enrollmentScope(['SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>'71'])===null,
        'GROUP ID is not individual enrollment');
    $reject(fn()=>Link::enrollmentScope(['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'071']),
        'noncanonical enrollment');
    $reject(fn()=>Link::enrollmentScope(['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'2147483648']),
        'oversized enrollment');
    $reject(fn()=>Link::enrollmentScope(['SOURCE_TYPE'=>'CURS_PAYMENT',
        'SOURCE_ID'=>'ID_INSC:71|IDPAG:0|PAID_BEFORE:1']),
        'fractional source missing valid IDPAG');
    $reject(fn()=>Link::enrollmentScope(['SOURCE_TYPE'=>'CURS_PAYMENT',
        'SOURCE_ID'=>'ID_INSC:71|IDPAG:101|PAID_BEFORE:-3']),
        'fractional source with negative prior payment');
    $reject(fn()=>Link::enrollmentScope(['SOURCE_TYPE'=>'CURS']),
        'missing immutable SOURCE_ID');
    $uuid='11111111-1111-4111-8111-111111111111';
    $repo=new Repository();
    $repo->before=['UUID_OPERATION'=>$uuid,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'71'];
    $repo->after=$repo->before;
    $db=new Uc090LinkDb();
    $result=$boundary->lockAndAssert($db,$repo,$uuid);
    $check($result===$repo->after,'locked operation result returned');
    $check($db->steps===['OP_PREFLIGHT','FLOW','OP_LOCK','REVIEW_OPERATION','REVIEW_ENROLLMENT'],
        'flow lock before operation and old pending review');
    $db->steps=[];$db->oldPending=true;
    $reject(fn()=>$boundary->lockAndAssert($db,$repo,$uuid),
        'old documentary review blocks fresh bearer link');
    $check($db->steps===['OP_PREFLIGHT','FLOW','OP_LOCK','REVIEW_OPERATION','REVIEW_ENROLLMENT'],
        'old review checked while mutex held');
    $db->oldPending=false;
    $db->steps=[];$db->pending=true;
    $reject(fn()=>$boundary->lockAndAssert($db,$repo,$uuid),
        'pending local operation review blocks link');
    $db->pending=false;
    $repo->after=['UUID_OPERATION'=>$uuid,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'72'];
    $reject(fn()=>$boundary->lockAndAssert($db,$repo,$uuid),
        'source rebinding after optimistic preflight');
    $repo->after=$repo->before;
    $db->active=false;
    $reject(fn()=>$boundary->lockAndAssert($db,$repo,$uuid),
        'payment link requires transaction');
    $db->active=true;
    $reject(fn()=>$boundary->lockAndAssert($db,$repo,'bad'),
        'missing canonical commercial UUID');
    $repo->before=[];
    $reject(fn()=>$boundary->lockAndAssert($db,$repo,$uuid),
        'no operation source');
    $repo->before=['UUID_OPERATION'=>$uuid,'SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'shared'];
    $repo->after=$repo->before;
    $db->steps=[];
    $boundary->lockAndAssert($db,$repo,$uuid);
    $check($db->steps===['OP_PREFLIGHT','OP_LOCK','REVIEW_OPERATION'],
        'PACK stays with specialized participant gate, not imaginary enrollment lock');
    echo "$count PASS / 0 FAIL\n";
}
