<?php
declare(strict_types=1);

// Contract regression only: repository, trace verifier and PDO are doubles.
namespace Prisma\Sif\Domain { final class UuidGenerator {} }
namespace Prisma\Sif\Repository {
    final class EnrollmentCancellationCaseRepository {
        public static ?array $row=null;
        public function __construct(\Prisma\Sif\Domain\UuidGenerator $uuids) {}
        public function findByRequestId(\PDO $db,string $request,bool $locked=false):?array {
            if (!$locked||!$db->inTransaction()) throw new \LogicException('Original case must be locked');
            return self::$row;
        }
    }
}
namespace Prisma\Sif\Service {
    final class EnrollmentCancellationReservation {
        public static bool $valid=true,$loseTransaction=false;
        public static function traceMatches(\PDO $db,array $case,array $decision,array $result):bool {
            if (self::$loseTransaction) $db->active=false;
            return self::$valid;
        }
    }
}
namespace {
    use Prisma\Sif\Service\PendingRefundCases as Cases;
    use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository as Repo;
    use Prisma\Sif\Service\EnrollmentCancellationReservation as Trace;
    require dirname(__DIR__).'/src/Domain/PendingRefundCasePolicy.php';
    require dirname(__DIR__).'/src/Service/PendingRefundCases.php';
    final class RetentionPdo extends PDO {
        public bool $active=true;
        public function __construct() {}
        public function getAttribute(int $attribute):mixed { return PDO::ERRMODE_EXCEPTION; }
        public function inTransaction():bool { return $this->active; }
    }
    function check(bool $ok):void { if (!$ok) throw new LogicException('Unexpected retention result'); }
    function reject(callable $fn):void {
        try { $fn(); } catch (DomainException) { return; }
        throw new RuntimeException('Unsafe retention accepted');
    }
    $id='11111111-1111-4111-8111-111111111111';
    $one='22222222-2222-4222-8222-222222222222';
    $two='33333333-3333-4333-8333-333333333333';
    $ref=['request_id'=>'CANCEL-'.str_repeat('a',32),'decision_hash'=>str_repeat('b',64)];
    $old=['origin'=>'Baixa','enrollment_ids'=>[42],'course_code'=>'CURS42',
        'charges'=>[],'invoices'=>[],'kept_at_origin_cents'=>5000];
    $display=array_replace($old,['origin'=>'Anul·lació de curs','fiscal_status'=>'NOT_REQUIRED']);
    $row=['case_id'=>$id,'display_json'=>json_encode($old,JSON_THROW_ON_ERROR),'state'=>'AUTHORIZED','version'=>'3',
        'requested_cents'=>'10000','authorized_cents'=>'10000','confirmed_cents'=>'0','reserved_cents'=>'10000'];
    $parts=[$one=>['enrollment_id'=>42,'cents'=>6000],$two=>['enrollment_id'=>42,'cents'=>4000]];
    $lots=[['enrollment_id'=>42,'lot_uuid'=>$one,'reserved_cents'=>'6000'],
        ['enrollment_id'=>42,'lot_uuid'=>$two,'reserved_cents'=>'4000']];
    $decision=['mode'=>'INTRA_2008','economic_action'=>'REFUND_PARTIAL','paid'=>15000,
        'refund'=>10000,'hold'=>0,'keep'=>5000,'parts_hash'=>hash('sha256',json_encode([$one=>6000,$two=>4000],JSON_THROW_ON_ERROR))];
    $result=['reservation_id'=>$id,'refund_confirmed'=>false];
    $original=['UUID_CASE'=>$id,'REQUEST_ID'=>$ref['request_id'],'DECISION_HASH'=>$ref['decision_hash'],
        'ENROLLMENT_ID'=>'42','STATE'=>'ACADEMIC_APPLIED','DECISION_JSON'=>json_encode($decision),
        'RESULT_JSON'=>json_encode($result)];
    $db=new RetentionPdo();$cases=new Cases($db);$method=new ReflectionMethod(Cases::class,'verifiedReuseRetention');
    $read=fn(array $r,?array $proof,array $p,array $used)=>$method->invoke($cases,$r,42,$id,$proof,$p,$used);
    $reset=static function()use($original,$db):void {
        Repo::$row=$original;Trace::$valid=true;Trace::$loseTransaction=false;$db->active=true;
    };
    $reset();$count=0;
    $kept=$read($row,$ref,$parts,[]);check($kept===5000);++$count;
    check(Cases::validateCancellationReuse($row,$lots,42,3,10000,$parts,$display,[],$kept)===[$one=>6000,$two=>4000]);++$count;
    $partial=array_replace($row,['state'=>'PARTIAL','confirmed_cents'=>'6000','reserved_cents'=>'4000']);
    $residual=[$two=>$parts[$two]];$remaining=[array_replace($lots[0],['reserved_cents'=>'0']),$lots[1]];$used=[$one=>6000];
    $kept=$read($partial,$ref,$residual,$used);check($kept===5000);++$count;
    check(Cases::validateCancellationReuse($partial,$remaining,42,3,4000,$residual,$display,$used,$kept)===[$two=>4000]);++$count;
    check($read($row,null,$parts,[])===0);++$count;
    reject(fn()=>Cases::validateCancellationReuse($row,$lots,42,3,10000,$parts,$display));++$count;
    foreach ([
        fn()=>Repo::$row=null,
        fn()=>Repo::$row['UUID_CASE']='foreign',
        fn()=>Repo::$row['REQUEST_ID']='foreign',
        fn()=>Repo::$row['DECISION_HASH']=str_repeat('c',64),
        fn()=>Repo::$row['ENROLLMENT_ID']='43',
        fn()=>Repo::$row['STATE']='ECONOMIC_FISCAL_APPLIED',
        fn()=>Trace::$valid=false,
        fn()=>Trace::$loseTransaction=true,
        fn()=>$db->active=false,
    ] as $mutate) {
        $reset();$mutate();reject(fn()=>$read($row,$ref,$parts,[]));++$count;
    }
    $reset();
    foreach (['mode'=>'OTHER','economic_action'=>'REVIEW','paid'=>15001,'refund'=>9999,'hold'=>1,
        'keep'=>4999,'parts_hash'=>str_repeat('d',64)] as $field=>$value) {
        Repo::$row=$original;Repo::$row['DECISION_JSON']=json_encode(array_replace($decision,[$field=>$value]));
        reject(fn()=>$read($row,$ref,$parts,[]));++$count;
    }
    foreach (['reservation_id'=>'foreign','refund_confirmed'=>true] as $field=>$value) {
        Repo::$row=$original;Repo::$row['RESULT_JSON']=json_encode(array_replace($result,[$field=>$value]));
        reject(fn()=>$read($row,$ref,$parts,[]));++$count;
    }
    $reset();
    reject(fn()=>$read($partial,$ref,$residual,[$two=>6000]));++$count;
    reject(fn()=>$read($partial,$ref,$residual,[$one=>5999]));++$count;
    reject(fn()=>$read($row,$ref,[$one=>['cents'=>10000]],[]));++$count;
    reject(fn()=>$read(array_replace($row,['authorized_cents'=>'9999']),$ref,$parts,[]));++$count;
    reject(fn()=>Cases::validateCancellationReuse($row,$lots,42,3,10000,$parts,$display,[],4999));++$count;
    reject(fn()=>Cases::validateCancellationReuse($row,$lots,42,3,10000,$parts,
        array_replace($display,['fiscal_status'=>'PENDING_REVIEW']),[],5000));++$count;
    echo "PASS FAC044 mixed retention reuse: $count scenarios\n";
}
