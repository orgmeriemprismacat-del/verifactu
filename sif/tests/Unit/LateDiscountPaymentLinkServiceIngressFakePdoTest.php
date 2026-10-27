<?php
declare(strict_types=1);

namespace Prisma\Sif\Exception {
    class SifException extends \RuntimeException {
        public static function conflict(string $s):self{return new self($s);}
        public static function validation(string $s):self{return new self($s);}
        public static function notFound(string $s):self{return new self($s);}
        public static function forbidden(string $s):self{return new self($s);}
    }
}
namespace Prisma\Sif\Domain {
    class UuidGenerator {
        public function generate():string{return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';}
    }
}
namespace Prisma\Sif\Database {
    class TransactionRunner {
        public function __construct(private \Uc090LinkIntegrationDb $db){}
        public function run(callable $work):array {
            $this->db->beginTransaction();
            try{$result=$work($this->db);$this->db->commit();return $result;}
            catch(\Throwable $error){if($this->db->inTransaction())$this->db->rollBack();throw $error;}
        }
    }
}
namespace Prisma\Sif\Repository {
    class CommercialOperationRepository {
        public function findByUuid(\PDO $db,string $uuid,bool $lock=false):?array {
            if(!$db instanceof \Uc090LinkIntegrationDb)throw new \RuntimeException('unexpected PDO');
            $db->events[]=$lock?'OP_LOCK':'OP_PREFLIGHT';
            return $lock ? $db->lockedOperation : $db->originalOperation;
        }
    }
    class PaymentLinkRepository {
        public function insert(\PDO $db,array $record):array {
            $db->events[]='LINK_INSERT';
            ++$db->inserts;
            $db->link=[
                'UUID_PAYMENT_LINK'=>$record['uuid_payment_link'],
                'UUID_OPERATION'=>$record['uuid_operation'],
                'STATUS'=>'ACTIVE','CURRENCY'=>$record['currency'],
                'EXPECTED_AMOUNT'=>$record['expected_amount'],
                'EXPIRES_AT'=>$record['expires_at'],
            ];
            return ['uuid_payment_link'=>$record['uuid_payment_link']];
        }
        public function findByTokenHash(\PDO $db,string $hash,bool $lock=false):?array {
            $db->events[]=$lock?'LINK_LOCK':'LINK_PREFLIGHT';
            if($db->link===null)return null;
            if($lock && $db->mutateLink) return $db->link+['UUID_OPERATION'=>'FOREIGN'];
            return $lock && $db->mutateLink
                ? array_replace($db->link,['UUID_OPERATION'=>'FOREIGN'])
                : $db->link;
        }
        public function markAccessed(\PDO $db,string $uuid,string $at):void {
            $db->events[]='LINK_MARK';
            ++$db->accesses;
        }
    }
    class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if(!$db->inTransaction()||$id!==71)throw new \RuntimeException('Invalid flow lock');
            $db->events[]='FLOW';
        }
    }
}
namespace Prisma\Sif\Service {
    class LateDiscountPendingReviewFence {
        public function assertReady(\PDO $db,string $uuid):void {
            $db->events[]='REVIEW_OP';
            if($db->operationPending)throw new \DomainException('Operation review unresolved');
        }
        public function assertEnrollmentReady(\PDO $db,int $id):void {
            if($id!==71)throw new \RuntimeException('Wrong enrollment');
            $db->events[]='REVIEW_ENROLLMENT';
            if($db->oldPending)throw new \DomainException('Previous discount review unresolved');
        }
    }
    class GroupSchoolPayerTakeoverGuard {
        public function assertOriginalGroupCheckoutAllowed(\PDO $db,int $idpag):void {
            throw new \LogicException('Group takeover not in COURSE test');
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountPaymentLinkReviewBoundary.php';
    require_once __DIR__.'/../../src/Service/PaymentLinkService.php';
}
namespace {
    use Prisma\Sif\Database\TransactionRunner;
    use Prisma\Sif\Repository\CommercialOperationRepository;
    use Prisma\Sif\Repository\PaymentLinkRepository;
    use Prisma\Sif\Domain\UuidGenerator;
    use Prisma\Sif\Service\PaymentLinkService;

    final class Uc090LinkIntegrationDb extends \PDO {
        public bool $active=false;
        public bool $operationPending=false;
        public bool $oldPending=false;
        public bool $mutateLink=false;
        public int $inserts=0;
        public int $accesses=0;
        public int $rollbacks=0;
        public array $events=[];
        public ?array $link=null;
        public array $originalOperation=[];
        public array $lockedOperation=[];
        public function __construct(){}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool{$this->active=true;$this->events[]='BEGIN';return true;}
        public function commit():bool{$this->active=false;$this->events[]='COMMIT';return true;}
        public function rollBack():bool{$this->active=false;$this->events[]='ROLLBACK';++$this->rollbacks;return true;}
    }

    $count=0;
    $check=static function(bool $pass,string $reason)use(&$count):void{
        if(!$pass)throw new \RuntimeException('UC090 payment link integration: '.$reason);
        ++$count;
    };
    $deny=static function(\Closure $action,string $reason)use($check):void{
        try{$action();}catch(\Throwable $e){$check(true,$reason);return;}
        throw new \RuntimeException('Expected payment-link deny: '.$reason);
    };
    $db=new Uc090LinkIntegrationDb();
    $uuid='11111111-1111-4111-8111-111111111111';
    $db->originalOperation=$db->lockedOperation=[
        'UUID_OPERATION'=>$uuid,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'71',
        'CLASSIFICATION'=>'BILLABLE','STATUS'=>'READY_FOR_PAYMENT',
        'CURRENCY'=>'EUR','NET_AMOUNT'=>'100.00','EXPIRES_AT'=>'2027-12-01 12:00:00'
    ];
    $repo=new CommercialOperationRepository();
    $links=new PaymentLinkRepository();
    $app=new PaymentLinkService(new TransactionRunner($db),$repo,$links,
        new UuidGenerator(),static fn():string=>'uc090-known-test-token');
    $payload=['uuid_operation'=>$uuid,'expected_amount'=>'80.00',
        'currency'=>'EUR','expires_at'=>'2027-10-01 12:00:00'];
    $first=$app->issue($payload);
    $check(($first['status']??null)==='ACTIVE','trusted issued bearer link');
    $check(($first['token']??null)==='uc090-known-test-token','server-owned token');
    $check($db->events===['BEGIN','OP_PREFLIGHT','FLOW','OP_LOCK','REVIEW_OP','REVIEW_ENROLLMENT',
        'LINK_INSERT','COMMIT'],'new token locked before persistence');
    $check($db->inserts===1,'one link insert');
    $db->events=[];
    $opened=$app->resolve($first['token'],'2026-10-27 12:00:00');
    $check(($opened['status']??null)==='ACTIVE','current bearer link can resolve');
    $check($db->events===['BEGIN','LINK_PREFLIGHT','OP_PREFLIGHT','FLOW','OP_LOCK',
        'REVIEW_OP','REVIEW_ENROLLMENT','LINK_LOCK','LINK_MARK','COMMIT'],
        'bearer token read lock order avoids FLOW inversion');
    $check($db->accesses===1,'single recorded link access');
    $db->events=[];$db->oldPending=true;
    $deny(fn()=>$app->issue($payload),'older discount review prevents another link');
    $check($db->inserts===1 && $db->rollbacks===1,
        'unresolved older case prevents link insertion with rollback');
    $deny(fn()=>$app->resolve($first['token'],'2026-10-27 12:00:00'),
        'older review prevents reuse of existing bearer link');
    $check($db->accesses===1,'blocked existing token not marked used');
    $db->oldPending=false;$db->operationPending=true;
    $deny(fn()=>$app->issue($payload),'current operation pending prevents link issue');
    $db->operationPending=false;$db->mutateLink=true;
    $deny(fn()=>$app->resolve($first['token'],'2026-10-27 12:00:00'),
        'link operation swapped after preflight');
    $check($db->accesses===1,'operation substitution cannot consume link');
    $db->mutateLink=false;
    $db->lockedOperation['SOURCE_ID']='72';
    $deny(fn()=>$app->issue($payload),'concurrent enrollment source substitution');
    $check($db->inserts===1,'swapped commercial enrollment cannot receive link');
    echo "$count PASS / 0 FAIL\n";
}
