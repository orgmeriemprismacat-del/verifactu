<?php
declare(strict_types=1);

// Standalone integration fixture. Run with the #2181 and #2182 source files
// available. SQLite models neither the MySQL locks nor commercial evidence.
namespace Prisma\Sif\Repository {
    final class EnrollmentFundMovementRepository {
        public function availableAmountForInscription(): string { return '90.00'; }
    }
    final class InvoiceReadRepository {
        public string $total='-90.00';
        public string $original='90.00';
        public function search(): array {
            return [['UUID_FACTURA'=>'F','TOTAL'=>$this->original],['UUID_FACTURA'=>'R','TOTAL'=>$this->total]];
        }
        public function findRectifications(): array {
            return [['UUID_FACTURA_RECTIFICADA'=>'F','UUID_FACTURA_RECTIFICATIVA'=>'R','MODE_RECTIFICACIO'=>'DIFERENCIES']];
        }
        public function findPayments(\PDO $db,string $id): array {
            return $id==='F'?[['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'90.00']]:[];
        }
        public function findByUuid(): array { return ['TIPUS_FACTURA'=>'R1','TIPUS_SERIE'=>'R']; }
    }
    final class FiscalCorrectionDecisionRepository {
        public function findApprovedByUuid(\PDO $db,string $event): ?array {
            return $event!=='approved'?null:['ACTION'=>'FISCAL_CORRECTION_CLASSIFIED','RESULT'=>'SUCCEEDED',
                'RESOURCE_TYPE'=>'FACTURA','RESOURCE_ID'=>'F','CHANGESET_JSON'=>json_encode([
                    'source_fingerprint'=>'test','classification'=>['decision'=>'RECTIFICATION','source_uc'=>'UC-74',
                    'reason_code'=>'test','policy_version'=>'1','invoice_type'=>'R1','rectification_mode'=>'DIFERENCIES']])];
        }
    }
    final class OperationalEventRepository {}
    final class EnrollmentCancellationEventRepository {}
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id): void {
            if (!$db->inTransaction() || $id!==5) throw new \RuntimeException('Lock scope');
        }
    }
}
namespace Prisma\Sif\Service {
    final class EnrollmentCancellationFundReconciliationService {}
    final class ManualRefundService {}
    final class CreditBalanceService {}
    final class TransitionalEnrollmentFundSnapshot {
        public static string $invoice='F';
        public function read(\PDO $db,int $id,callable $read): array {
            $lot='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
            return $read($db,$id,[$lot=>['uuid_factura'=>self::$invoice,'root_enrollment_id'=>$id,
                'root_movement_uuid'=>$lot]],null);
        }
    }
}
namespace {
    use Prisma\Sif\Service\EnrollmentCancellationReservation;
    use Prisma\Sif\Service as Service;
    use Prisma\Sif\Repository as Repo;
    use Prisma\Sif\Exception\SifException;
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
    $db->exec('CREATE TABLE pending_refund_case(case_id PRIMARY KEY,origin_key UNIQUE,input_hash,display_json,state,requested_cents,authorized_cents,reserved_cents,confirmed_cents INTEGER DEFAULT 0);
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
    $call=fn(array $change=[],int $amount=3000,array $evidence=[])=>$producer->reserveApproved($case['REQUEST_ID'],'qa','QA',$change+$base,
        ['student'=>'Example','dni'=>'QA','course'=>'Course','course_code'=>'C','invoices'=>[],'charges'=>[],'notes'=>'private'],
        $amount ? [$lot=>$amount] : [],[['actor_id'=>'qa','manage'=>true,'decide'=>false]],
        fn()=>$evidence+['ledger_cents'=>9000,'web_cents'=>9000,'protected_cents'=>0,'receipts_verified'=>true,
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
    foreach ([['protected_cents'=>500],['eligible_lots'=>[$lot=>4000]],['owner_verified'=>false],
              ['web_cents'=>8000],['ledger_cents'=>10000,'web_cents'=>10000],['receipts_verified'=>false]] as $proof) {
        foreach ([false,true] as $keepOnly) {
            $db->beginTransaction();
            try {
                $call($keepOnly ? ['choice'=>'KEEP','keep'=>9000,'refund'=>0] : [],$keepOnly ? 0 : 3000,$proof);
                throw new RuntimeException('Unverified remainder accepted');
            } catch (DomainException) {} finally { $db->rollBack(); }
            checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
        }
    }
    $db->beginTransaction();
    $db->prepare('INSERT INTO pending_refund_lot VALUES(?,?,?,?)')->execute(['other',5,$lot,100]);
    try { $call(); throw new RuntimeException('Concurrent hold ignored'); }
    catch (DomainException) {} finally { $db->rollBack(); }
    foreach (['Exception/SifException','Service/EnrollmentCancellationSnapshotService',
        'Service/EnrollmentCancellationExecutionService','Service/EnrollmentCancellationDecisionValidator',
        'Service/CancellationRectificationEvidenceGuard'] as $name) require_once __DIR__.'/../src/'.$name.'.php';
    $db->exec("CREATE TABLE factura_linia(UUID_FACTURA,SOURCE_TYPE,SOURCE_ID INTEGER);
        INSERT INTO factura_linia VALUES ('F','INSCRIPCIO',5),('R','INSCRIPCIO',5);
        CREATE TABLE enrollment_fund_movement(ID_INSC_ORIGEN INTEGER,ID_INSC_DESTI INTEGER);
        INSERT INTO enrollment_fund_movement VALUES(NULL,5)");
    $invoices=new Repo\InvoiceReadRepository();
    $funds=new Repo\EnrollmentFundMovementRepository();
    $snapshots=new Service\EnrollmentCancellationSnapshotService($db,$invoices,$funds);
    $execution=new Service\EnrollmentCancellationExecutionService($db,
        new Repo\EnrollmentCancellationCaseRepository(new Prisma\Sif\Domain\UuidGenerator()),
        $invoices,$funds,new Service\EnrollmentCancellationDecisionValidator(),$snapshots,
        new Service\EnrollmentCancellationFundReconciliationService(),new Service\ManualRefundService(),
        new Service\CreditBalanceService(),new Repo\FiscalCorrectionDecisionRepository(),
        new Repo\OperationalEventRepository(),new Repo\EnrollmentCancellationEventRepository());
    $invoices->original='-90.00';
    try { $snapshots->resolve(5); throw new RuntimeException('Negative original accepted'); }
    catch (SifException) {}
    $invoices->original='90.00';
    foreach (['-0.01','-30.00','-90.00'] as $total) {
        $invoices->total=$total;
        $live=$snapshots->resolve(5);
        checkReservation($live['invoices'][1]['total']===$total);
        $hash=hash('sha256',json_encode($live,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $db->prepare('UPDATE enrollment_cancellation_case SET SNAPSHOT_HASH=?')->execute([$hash]);
        foreach (['missing','other-invoice','approved'] as $event) {
            Service\TransitionalEnrollmentFundSnapshot::$invoice=$event==='other-invoice'?'OTHER':'F';
            $db->beginTransaction();
            $allowed=$event==='approved' && $total==='-90.00';
            try {
                $reserved=$execution->reserveTransitionalInTransaction($case['REQUEST_ID'],'qa','QA',
                    fn()=>['decision'=>['snapshot_hash'=>$hash]+$base,
                        'fiscal'=>['fiscal_action'=>'RECTIFICATION_COMPLETED','request_id'=>$case['REQUEST_ID'],
                            'uuid_original'=>'F','uuid_rectifying_invoice'=>'R','classification_event_uuid'=>$event==='missing'?'missing':'approved'],
                        'parts'=>[$lot=>3000],'grants'=>[['actor_id'=>'qa','manage'=>true,'decide'=>false]],
                        'display'=>['student'=>'Example','dni'=>'QA','course'=>'Course','course_code'=>'C','invoices'=>[],'charges'=>[]]],
                    fn()=>['ledger_cents'=>9000,'web_cents'=>9000,'protected_cents'=>0,'receipts_verified'=>true,
                        'owner_verified'=>true,'eligible_lots'=>[$lot=>9000]]);
                checkReservation($allowed && $reserved===$case['UUID_CASE']);
            } catch (SifException $error) {
                if ($allowed) throw $error;
                checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
            } finally { $db->rollBack(); }
        }
    }
    echo "OK cancellation reservation and replay\n";
    require_once __DIR__.'/../src/Database/TransactionRunner.php';
    $db->exec("ALTER TABLE enrollment_cancellation_case ADD DECISION_HASH;
        ALTER TABLE enrollment_cancellation_case ADD DECISION_JSON;
        ALTER TABLE enrollment_cancellation_case ADD RESULT_JSON;
        ALTER TABLE enrollment_cancellation_case ADD REVIEW_REASON;
        CREATE TABLE enrollment_cancellation_case_revision(UUID_REVISION,REQUEST_ID,REVISION_NO,
            DECISION_HASH,DECISION_JSON,RESULT_JSON,REVIEW_REQUIRED,REVIEW_REASON,ACTOR_ID)");
    $approved=['decision'=>['snapshot_hash'=>$hash,'reason'=>'Baixa','skip'=>false,'tutor_hash'=>null,
            'input_hash'=>str_repeat('a',64),'source_hash'=>str_repeat('b',64)]+$base,
        'fiscal'=>['fiscal_action'=>'RECTIFICATION_COMPLETED','request_id'=>$case['REQUEST_ID'],
            'uuid_original'=>'F','uuid_rectifying_invoice'=>'R','classification_event_uuid'=>'approved'],
        'parts'=>[$lot=>3000],'grants'=>[['actor_id'=>'qa','manage'=>true,'decide'=>false]],
        'display'=>['student'=>'Example','dni'=>'QA','course'=>'Course','course_code'=>'C','invoices'=>[],'charges'=>[]]];
    $apply=fn(array $approval)=>$execution->applyTransitional($case['REQUEST_ID'],'qa','QA',fn()=>$approval,
        fn()=>['ledger_cents'=>9000,'web_cents'=>9000,'protected_cents'=>0,'receipts_verified'=>true,
            'owner_verified'=>true,'eligible_lots'=>[$lot=>9000]]);
    putenv('SIF_CANCELLATION_2008_PAID=1');
    $db->exec("CREATE TRIGGER reject_revision BEFORE INSERT ON enrollment_cancellation_case_revision
        BEGIN SELECT RAISE(ABORT,'revision rejected'); END");
    try { $apply($approved); throw new RuntimeException('Failed revision committed'); }
    catch (PDOException $e) { checkReservation(str_contains($e->getMessage(),'revision rejected')); }
    checkReservation(!$db->inTransaction() && (int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
    $db->exec('DROP TRIGGER reject_revision');
    checkReservation($apply($approved)['reused']===false);
    checkReservation($apply($approved)['reused']===true);
    $approved['decision']['refund']=2500;
    try { $apply($approved); throw new RuntimeException('Changed replay accepted'); } catch (SifException) {}
    checkReservation((int)$db->query('SELECT COUNT(*) FROM enrollment_cancellation_case_revision')->fetchColumn()===1);
    checkReservation((int)$db->query('SELECT reserved_cents FROM pending_refund_case')->fetchColumn()===3000);
    echo "OK atomic decision, rollback and replay\n";
    $db->beginTransaction();
    $saved=$db->query('SELECT * FROM enrollment_cancellation_case')->fetch(PDO::FETCH_ASSOC);
    checkReservation(EnrollmentCancellationReservation::current($db,$saved,$live));
    checkReservation(!EnrollmentCancellationReservation::current($db,$saved,['available_funds'=>'60.00']+$live));
    $db->exec("UPDATE pending_refund_case SET state='IN_PROGRESS'");
    checkReservation(!EnrollmentCancellationReservation::current($db,$saved,$live));
    $db->rollBack();
    echo "OK current reservation and changed status\n";
}
