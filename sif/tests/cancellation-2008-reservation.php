<?php
declare(strict_types=1);

// Standalone integration fixture. Run with the #2181 and #2182 source files
// available. SQLite models neither the MySQL locks nor commercial evidence.
namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id): void {
            if (!$db->inTransaction() || $id!==5) throw new \RuntimeException('Lock scope');
        }
    }
}
namespace Prisma\Sif\Service {
    final class TransitionalEnrollmentFundSnapshot {
        public function read(\PDO $db,int $id,callable $read): array { return $read($db,$id); }
    }
}
namespace {
    use Prisma\Sif\Service\EnrollmentCancellationReservation;
    require __DIR__.'/../src/Service/EnrollmentCancellationReservation.php';
    foreach (['Service/PendingRefundCases','Domain/PendingRefundCasePolicy','Domain/TransitionalEnrollmentFundAvailability'] as $name) {
        $file=__DIR__.'/../src/'.$name.'.php';
        if (!is_file($file)) { echo "SKIP missing $name (#2181/#2182)\n"; exit(0); }
        require $file;
    }
    function checkReservation(bool $ok): void {
        if (!$ok) throw new RuntimeException('Reservation invariant failed');
    }
    putenv('SIF_ENV=development');
    $db=new class('sqlite::memory:') extends PDO {
        public function prepare(string $query,array $options=[]): PDOStatement|false {
            return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
        }
    };
    $db->exec('CREATE TABLE pending_refund_case(case_id PRIMARY KEY,origin_key UNIQUE,input_hash,display_json,state,requested_cents,authorized_cents,reserved_cents);
        CREATE TABLE pending_refund_lot(case_id,enrollment_id INTEGER,lot_uuid,reserved_cents INTEGER);
        CREATE TABLE pending_refund_access(case_id,actor_id,can_manage,can_decide);
        CREATE TABLE pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json)');
    require __DIR__.'/../src/Domain/UuidGenerator.php';
    require __DIR__.'/../src/Repository/EnrollmentCancellationCaseRepository.php';
    $producer=new EnrollmentCancellationReservation($db,
        new Prisma\Sif\Repository\EnrollmentCancellationCaseRepository(new Prisma\Sif\Domain\UuidGenerator()));
    $lot='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $case=['REQUEST_ID'=>'CANCEL-'.str_repeat('a',32),'UUID_CASE'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        'SNAPSHOT_HASH'=>str_repeat('f',64),'ACTOR_ID'=>'qa','ENROLLMENT_ID'=>5,'STATE'=>'DECISION_REQUIRED'];
    $db->exec('CREATE TABLE enrollment_cancellation_case(REQUEST_ID,UUID_CASE,SNAPSHOT_HASH,ACTOR_ID,ENROLLMENT_ID,STATE)');
    $db->prepare('INSERT INTO enrollment_cancellation_case VALUES (?,?,?,?,?,?)')->execute(array_values($case));
    $base=['request_id'=>$case['REQUEST_ID'],'snapshot_hash'=>$case['SNAPSHOT_HASH'],'enrollment_id'=>5,'paid'=>9000,
        'choice'=>'REFUND_PARTIAL','refund'=>3000,'keep'=>6000,'hold'=>0];
    $call=fn(array $change=[],int $amount=3000)=>$producer->reserveApproved($case['REQUEST_ID'],'qa','QA',$change+$base,
        ['student'=>'Example','dni'=>'QA','course'=>'Course','course_code'=>'C','invoices'=>[],'charges'=>[],'notes'=>'private'],
        $amount ? [$lot=>$amount] : [],[['actor_id'=>'qa','manage'=>true,'decide'=>false]],
        fn()=>['ledger_cents'=>9000,'web_cents'=>9000,'protected_cents'=>0,'receipts_verified'=>true,
            'owner_verified'=>true,'eligible_lots'=>[$lot=>9000]]);
    try { $call(); throw new RuntimeException('Missing transaction'); } catch (LogicException) {}
    foreach ([['KEEP',0,9000,0],['NO_PAYMENT',0,0,0],['REFUND_PARTIAL',3000,6000,0],
              ['REFUND_TOTAL',9000,0,0],['REVIEW',0,0,9000]] as [$choice,$refund,$keep,$hold]) {
        $db->beginTransaction();
        $change=compact('choice','refund','keep','hold')+['paid'=>$refund+$keep+$hold];
        $id=$call($change,$refund+$hold);
        checkReservation($id===($refund+$hold ? $case['UUID_CASE'] : null));
        checkReservation($call($change,$refund+$hold)===$id);
        $rows=$db->query('SELECT * FROM pending_refund_case')->fetchAll(PDO::FETCH_ASSOC);
        checkReservation(count($rows)===($id ? 1 : 0));
        if ($id) {
            checkReservation((int)$rows[0]['reserved_cents']===$refund+$hold && (int)$rows[0]['authorized_cents']===$refund
                && $rows[0]['state']===($hold ? 'DECISION_REQUIRED':'AUTHORIZED')
                && !str_contains($rows[0]['display_json'],'private')
                && (int)$db->query('SELECT COUNT(*) FROM pending_refund_event')->fetchColumn()===1);
        }
        $db->rollBack();
    }
    foreach ([[['keep'=>5999],3000],[['snapshot_hash'=>'stale'],3000],[['enrollment_id'=>6],3000],
              [[],3001],[['refund'=>10000,'paid'=>11000,'keep'=>1000],10000]] as [$change,$amount]) {
        $db->beginTransaction();
        try { $call($change,$amount); throw new RuntimeException('Invalid approval accepted'); }
        catch (DomainException) {} finally { $db->rollBack(); }
    }
    echo "OK cancellation reservation and replay\n";
}
