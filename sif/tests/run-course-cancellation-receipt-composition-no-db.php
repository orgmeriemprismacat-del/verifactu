<?php
declare(strict_types=1);

// Producer contract only; explicit doubles for FAC044 and shared snapshot.
namespace Prisma\Sif\Service {
    final class PendingRefundCases {
        public static array $calls=[];
        public static ?string $caseId='case-fixture';
        public function __construct(private \PDO $db) {}
        public function receiptCommercialEvidence(\PDO $web,\Closure $protection,\Closure $approval):\Closure {
            self::$calls[]=['compose',$this->db,$web,$protection,$approval];
            if (!$web->inTransaction()||$web===$this->db) throw new \LogicException('Invalid WEB session');
            return static fn()=>['owner_verified'=>$approval()];
        }
        public function reservations(int $id):array { self::$calls[]=['held',$id];return ['lot'=>100]; }
        public static function availabilityForLots(array $source,array $held):array {
            self::$calls[]=['availability',$source,$held];
            return ['status'=>$source['owner_verified']?'CALCULATED':'REVIEW'];
        }
        public function reserveCourseCancellationWithReceiptEvidence(\PDO $web,int $id,string $edition,string $actor,
            string $name,callable $read,\Closure $protection,\Closure $approval,?array $refundConfig=null):?string {
            $this->receiptCommercialEvidence($web,$protection,$approval);
            $manifest=$read($this->db,$id,$edition);
            self::$calls[]=['reserve',$id,$edition,$actor,$name,$manifest,$refundConfig];
            return self::$caseId;
        }
    }
    final class TransitionalEnrollmentFundSnapshot {
        public static string $mode='ok';
        public function inspectInvoiceReceipts(\PDO $db,int $id):array {
            PendingRefundCases::$calls[]=['fiscal',$id];return ['invoice-fixture'];
        }
        public function read(\PDO $db,int $id,callable $evidence):array {
            PendingRefundCases::$calls[]=['read',$id];
            if (self::$mode==='review') throw new \DomainException('Unverified funds');
            if (self::$mode==='lost') { $db->active=false;throw new \DomainException('Lost transaction'); }
            return $evidence();
        }
    }
}
namespace {
    use Prisma\Sif\Service\CourseCancellationPendingDecision as Producer;
    use Prisma\Sif\Service\PendingRefundCases as Queue;
    use Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot as Snapshot;
    require dirname(__DIR__).'/src/Service/CourseCancellationPendingDecision.php';
    final class CancellationPdo extends PDO {
        public bool $active=true;
        public function __construct() {}
        public function inTransaction():bool { return $this->active; }
        public function getAttribute(int $attribute):mixed { return PDO::ERRMODE_EXCEPTION; }
    }
    function check(bool $ok):void { if (!$ok) throw new LogicException('Unexpected producer result'); }
    function reject(callable $fn):void {
        try { $fn(); } catch (DomainException|LogicException) { return; }
        throw new RuntimeException('Unexpected acceptance');
    }
    $previous=getenv('SIF_ENV');putenv('SIF_ENV=development');
    try {
        $sif=new CancellationPdo();$web=new CancellationPdo();$producer=new Producer($sif);
        $protection=static fn()=>[];$verified=static fn()=>true;$unverified=static fn()=>false;
        $event='c11a0000-0000-4000-8000-000000000001';$edition='2026ABC12';
        $manifest=['approved'=>true,'cancellation_event'=>$event,'enrollment_id'=>42,'edition'=>$edition];
        $count=0;
        foreach ([$verified,$unverified] as $approval) {
            Queue::$calls=[];
            $view=$producer->inspect($web,42,$protection,$approval);
            check($view['availability']['status']===($approval()?'CALCULATED':'REVIEW')
                && $view['fiscal_review_required']===true && $view['existing_reserved_by_lot']===['lot'=>100]
                && Queue::$calls[0]===['compose',$sif,$web,$protection,$approval]
                && array_column(Queue::$calls,0)===['compose','held','fiscal','read','availability']);++$count;
        }
        Snapshot::$mode='review';
        $view=$producer->inspect($web,42,$protection,$unverified);
        check($view['availability']['status']==='REVIEW' && $view['invoice_diagnostics']===['invoice-fixture']);++$count;
        Snapshot::$mode='lost';reject(fn()=>$producer->inspect($web,42,$protection,$unverified));++$count;
        $sif->active=true;Snapshot::$mode='ok';
        $reserve=fn($proof)=>$producer->reserve($web,$event,$edition,42,'actor','Fixture',static fn()=>$proof,$protection,$verified);
        Queue::$calls=[];
        check($reserve($manifest)==='case-fixture'
            && Queue::$calls===[['compose',$sif,$web,$protection,$verified],['reserve',42,$edition,'actor','Fixture',$manifest,null]]);++$count;
        Queue::$calls=[];
        $serverConfig=['refund_registration'=>['enabled'=>true,'transitional_only'=>true]];
        $partial=$manifest+['reuse'=>['case_id'=>'fixture','settlements'=>[str_repeat('a',64)]],
            'refundConfig'=>['untrusted'=>true]];
        check($producer->reserve($web,$event,$edition,42,'actor','Fixture',static fn()=>$partial,
            $protection,$verified,$serverConfig)==='case-fixture'
            && Queue::$calls===[['compose',$sif,$web,$protection,$verified],
                ['reserve',42,$edition,'actor','Fixture',$partial,$serverConfig]]);++$count;
        Queue::$caseId=null;check($reserve($manifest)===null);++$count;
        foreach (['approved'=>false,'cancellation_event'=>'foreign','enrollment_id'=>43,'edition'=>'foreign'] as $field=>$value) {
            Queue::$calls=[];reject(fn()=>$reserve(array_replace($manifest,[$field=>$value])));
            check(array_column(Queue::$calls,0)===['compose']);++$count;
        }
        $web->active=false;reject(fn()=>$reserve($manifest));++$count;$web->active=true;
        putenv('SIF_ENV=production');reject(fn()=>$reserve($manifest));++$count;
        echo "PASS course cancellation FAC044 receipt composition: $count scenarios\n";
    } finally { putenv($previous===false?'SIF_ENV':'SIF_ENV='.$previous); }
}
