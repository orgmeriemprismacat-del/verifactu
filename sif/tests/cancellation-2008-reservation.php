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
        public bool $multiple=false;
        public bool $unpaid=false;
        public bool $rectified=true;
        public const SECOND='ffffffff-ffff-4fff-9fff-ffffffffffff';
        public function search(): array {
            if (!$this->rectified) return [['UUID_FACTURA'=>'ffffffff-ffff-4fff-8fff-ffffffffffff','TOTAL'=>$this->original]];
            if ($this->multiple) return [
                ['UUID_FACTURA'=>'ffffffff-ffff-4fff-8fff-ffffffffffff','TOTAL'=>'50.00'],['UUID_FACTURA'=>'R','TOTAL'=>'-50.00'],
                ['UUID_FACTURA'=>self::SECOND,'TOTAL'=>'40.00'],['UUID_FACTURA'=>'R2','TOTAL'=>'-40.00']];
            return [['UUID_FACTURA'=>'ffffffff-ffff-4fff-8fff-ffffffffffff','TOTAL'=>$this->original],['UUID_FACTURA'=>'R','TOTAL'=>$this->total]];
        }
        public function findRectifications(): array {
            if (!$this->rectified) return [];
            $rows=[['UUID_FACTURA_RECTIFICADA'=>'ffffffff-ffff-4fff-8fff-ffffffffffff','UUID_FACTURA_RECTIFICATIVA'=>'R','MODE_RECTIFICACIO'=>'DIFERENCIES']];
            if ($this->multiple) $rows[]=['UUID_FACTURA_RECTIFICADA'=>self::SECOND,'UUID_FACTURA_RECTIFICATIVA'=>'R2','MODE_RECTIFICACIO'=>'DIFERENCIES'];
            return $rows;
        }
        public function findPayments(\PDO $db,string $id): array {
            if ($this->unpaid) return [];
            $amount=$id==='ffffffff-ffff-4fff-8fff-ffffffffffff'?($this->multiple?'50.00':'90.00')
                :($this->multiple && $id===self::SECOND?'40.00':null);
            return $amount!==null?[['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>$amount]]:[];
        }
        public function findByUuid(): array { return ['TIPUS_FACTURA'=>'R1','TIPUS_SERIE'=>'R']; }
    }
    final class FiscalCorrectionDecisionRepository {
        public function findApprovedByUuid(\PDO $db,string $event): ?array {
            if ($event==='no-effect') return ['ACTION'=>'FISCAL_CORRECTION_CLASSIFIED','RESULT'=>'SUCCEEDED',
                'RESOURCE_TYPE'=>'FACTURA','RESOURCE_ID'=>'ffffffff-ffff-4fff-8fff-ffffffffffff',
                'CHANGESET_JSON'=>json_encode(['source_fingerprint'=>'test','classification'=>[
                    'decision'=>'NO_FISCAL_EFFECT','source_uc'=>'UC-74','reason_code'=>'test','policy_version'=>'1']])];
            return !in_array($event,['approved','approved-2'],true)?null:['ACTION'=>'FISCAL_CORRECTION_CLASSIFIED','RESULT'=>'SUCCEEDED',
                'RESOURCE_TYPE'=>'FACTURA','RESOURCE_ID'=>$event==='approved'?'ffffffff-ffff-4fff-8fff-ffffffffffff':InvoiceReadRepository::SECOND,'CHANGESET_JSON'=>json_encode([
                    'source_fingerprint'=>'test','classification'=>['decision'=>'RECTIFICATION','source_uc'=>'UC-74',
                    'reason_code'=>'test','policy_version'=>'1','invoice_type'=>'R1','rectification_mode'=>'DIFERENCIES']])];
        }
    }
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
        public static string $invoice='ffffffff-ffff-4fff-8fff-ffffffffffff';
        public static bool $multiple=false;
        public static int $firstCents=5000;
        public const LOT2='aaaaaaaa-aaaa-4aaa-9aaa-aaaaaaaaaaaa';
        public function read(\PDO $db,int $id,callable $read): array {
            $lot='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
            $lots=[$lot=>self::$multiple?self::$firstCents:9000];
            $roots=[$lot=>['uuid_factura'=>self::$invoice,'root_enrollment_id'=>$id,
                'uuid_payment'=>'cccccccc-cccc-4ccc-8ccc-cccccccccccc','line_id'=>8,'remaining_cents'=>$lots[$lot],
                'root_movement_uuid'=>$lot]];
            if (self::$multiple) {
                $lots[self::LOT2]=9000-self::$firstCents;
                $roots[self::LOT2]=['uuid_factura'=>\Prisma\Sif\Repository\InvoiceReadRepository::SECOND,
                    'root_enrollment_id'=>$id,'uuid_payment'=>'cccccccc-cccc-4ccc-9ccc-cccccccccccc',
                    'line_id'=>9,'remaining_cents'=>$lots[self::LOT2],'root_movement_uuid'=>self::LOT2];
            }
            $source=$read($db,$id,$roots,null);
            // The producer now checks exact physical receipt attribution
            // before inserting a case, including previously exhausted holds.
            $source+=['receipt_attributions_by_lot'=>$roots];
            if (isset($source['verified_lots'])) {
                return $source+['ledger_cents'=>9000,'receipts_verified'=>true,
                    'owner_verified'=>count($source['verified_lots'])===count($lots) && !in_array(false,$source['verified_lots'],true),
                    'eligible_lots'=>$lots];
            }
            return $source;
        }
    }
}
namespace {
    use Prisma\Sif\Service\EnrollmentCancellationReservation;
    use Prisma\Sif\Service as Service;
    use Prisma\Sif\Repository as Repo;
    use Prisma\Sif\Exception\SifException;
    require_once __DIR__.'/../src/autoload.php';
    require_once __DIR__.'/../src/Service/EnrollmentCancellationReservation.php';
    require_once __DIR__.'/../src/Service/EnrollmentCancellationWebApproval.php';
    foreach (['Service/TransitionalEnrollmentCommercialEvidence','Service/PendingRefundCases','Domain/PendingRefundCasePolicy','Domain/TransitionalEnrollmentFundAvailability'] as $name) {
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
            return parent::prepare(str_replace([' FOR UPDATE NOWAIT',' FOR UPDATE'],['',''],$query),$options);
        }
    };
    // Empty local projection and documentary-fence fixtures; the real
    // shared guard remains in use, including its locked pending checks.
    $db->sqliteCreateFunction('JSON_UNQUOTE', static fn($value)=>$value, 1);
    $db->exec('CREATE TABLE commercial_operation(UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,PRICE_SNAPSHOT_JSON);
        CREATE TABLE discount_validation(UUID_OPERATION,DISCOUNT_TYPE);
        CREATE TABLE sif_audit_event(ID INTEGER,UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,CHANGESET_JSON);
        CREATE TABLE enrollment_fund_movement(ID INTEGER,UUID_MOVEMENT,UUID_PAYMENT,CORRELATION_ID,IDEMPOTENCY_KEY,MOVEMENT_TYPE,ID_INSC_ORIGEN INTEGER,ID_INSC_DESTI INTEGER);
        CREATE TABLE payment_transaction(UUID_PAYMENT,IDEMPOTENCY_KEY,ESTAT,TIPUS_MOVIMENT)');
    $db->exec('CREATE TABLE pending_refund_case(case_id PRIMARY KEY,origin_key UNIQUE,input_hash,display_json,state,requested_cents,authorized_cents,reserved_cents,confirmed_cents INTEGER DEFAULT 0);
        CREATE TABLE pending_refund_lot(case_id,enrollment_id INTEGER,lot_uuid,reserved_cents INTEGER);
        CREATE TABLE pending_refund_access(case_id,actor_id,can_manage,can_decide);
        CREATE TABLE pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json);
        CREATE TABLE notification_outbox(UUID_NOTIFICATION,IDEMPOTENCY_KEY UNIQUE,TEMPLATE_CODE,TEMPLATE_VERSION,
            RECIPIENT_TYPE,RECIPIENT_HASH,PAYLOAD_JSON,UUID_FACTURA,UUID_PAYMENT,STATUS,CORRELATION_ID,CANCEL_REASON)');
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
    foreach (['Repository/OperationalEventRepository','Repository/EnrollmentCancellationEventRepository','Exception/SifException','Service/EnrollmentCancellationSnapshotService',
        'Service/EnrollmentCancellationExecutionService','Service/EnrollmentCancellationDecisionValidator',
        'Service/CancellationRectificationEvidenceGuard'] as $name) require_once __DIR__.'/../src/'.$name.'.php';
    $db->exec("CREATE TABLE factura_linia(UUID_FACTURA,SOURCE_TYPE,SOURCE_ID INTEGER);
        INSERT INTO factura_linia VALUES ('ffffffff-ffff-4fff-8fff-ffffffffffff','INSCRIPCIO',5),('R','INSCRIPCIO',5);
        INSERT INTO enrollment_fund_movement(ID_INSC_ORIGEN,ID_INSC_DESTI) VALUES(NULL,5)");
    $invoices=new Repo\InvoiceReadRepository();
    $funds=new Repo\EnrollmentFundMovementRepository();
    $snapshots=new Service\EnrollmentCancellationSnapshotService($db,$invoices,$funds);
    $execution=new Service\EnrollmentCancellationExecutionService($db,
        new Repo\EnrollmentCancellationCaseRepository(new Prisma\Sif\Domain\UuidGenerator()),
        $invoices,$funds,new Service\EnrollmentCancellationDecisionValidator(),$snapshots,
        new Service\EnrollmentCancellationFundReconciliationService(),new Service\ManualRefundService(),
        new Service\CreditBalanceService(),new Repo\FiscalCorrectionDecisionRepository(),
        new Repo\OperationalEventRepository(new Prisma\Sif\Domain\UuidGenerator()),new Repo\EnrollmentCancellationEventRepository(new Prisma\Sif\Domain\UuidGenerator()));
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
            Service\TransitionalEnrollmentFundSnapshot::$invoice=$event==='other-invoice'?'OTHER':'ffffffff-ffff-4fff-8fff-ffffffffffff';
            $db->beginTransaction();
            $allowed=$event==='approved' && $total==='-90.00';
            try {
                $reserved=(new ReflectionMethod($execution,'reserveTransitionalInTransaction'))->invoke($execution,$case['REQUEST_ID'],'qa','QA',
                    fn()=>['price_cents'=>9000,'decision'=>['snapshot_hash'=>$hash]+$base,
                        'fiscal'=>['fiscal_action'=>'RECTIFICATION_COMPLETED','request_id'=>$case['REQUEST_ID'],
                            'uuid_original'=>'ffffffff-ffff-4fff-8fff-ffffffffffff','uuid_rectifying_invoice'=>'R','classification_event_uuid'=>$event==='missing'?'missing':'approved'],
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
    $db->exec("ALTER TABLE enrollment_cancellation_case ADD ACTOR_ROLES;
        ALTER TABLE enrollment_cancellation_case ADD REASON_CODE;
        ALTER TABLE enrollment_cancellation_case ADD CORRELATION_ID;
        UPDATE enrollment_cancellation_case SET ACTOR_ROLES='QA',REASON_CODE='ADMIN_CANCELLATION',
            CORRELATION_ID='CANCELLATION|'||REQUEST_ID;
        CREATE TABLE operational_event(UUID_OPERATIONAL_EVENT TEXT PRIMARY KEY,OPERATION_TYPE,SOURCE_TYPE,SOURCE_ID TEXT,
            UUID_FACTURA,UUID_PAYMENT,FISCAL_IMPACT,ECONOMIC_IMPACT,STATUS,REASON_CODE,
            BEFORE_SNAPSHOT_JSON,AFTER_SNAPSHOT_JSON,BEFORE_HASH,AFTER_HASH,ACTOR_TYPE,ACTOR_ID,
            ACTOR_ROLE,SOURCE_CHANNEL,CORRELATION_ID,OCCURRED_AT);
        CREATE TABLE enrollment_cancellation_event(UUID_CANCELLATION TEXT PRIMARY KEY,UUID_OPERATIONAL_EVENT TEXT UNIQUE,
            ENROLLMENT_ID INTEGER,CANCELLATION_REASON,EFFECTIVE_AT,ECONOMIC_DECISION,RETURN_AMOUNT NUMERIC,
            CREDIT_AMOUNT NUMERIC,NON_RETURN_REASON,FISCAL_DECISION,UUID_RECTIFYING_INVOICE,UUID_REFUND_PAYMENT,UUID_CREDIT)");
    $approved=['decision'=>['snapshot_hash'=>$hash,'reason'=>'Baixa','skip'=>false,'tutor_hash'=>null,
            'input_hash'=>str_repeat('a',64),'source_hash'=>str_repeat('b',64)]+$base,
        'fiscal'=>['fiscal_action'=>'RECTIFICATION_COMPLETED','request_id'=>$case['REQUEST_ID'],
            'uuid_original'=>'ffffffff-ffff-4fff-8fff-ffffffffffff','uuid_rectifying_invoice'=>'R','classification_event_uuid'=>'approved'],
        'parts'=>[$lot=>3000],'grants'=>[['actor_id'=>'qa','manage'=>true,'decide'=>false]],
        'display'=>['student'=>'Example','dni'=>'QA','course'=>'Course','course_code'=>'C','invoices'=>[],'charges'=>[]]];
    $web=new class('sqlite::memory:') extends PDO {
        public function prepare(string $query,array $options=[]): PDOStatement|false {
            return parent::prepare(str_replace([' FOR UPDATE NOWAIT',' FOR UPDATE'],['',''],$query),$options);
        }
    };
    $locked=false;
    $web->sqliteCreateFunction('GET_LOCK',static function ($key,$seconds) use (&$locked) {
        if ($locked || $key!=='intra-cancel-2008:5') return 0;
        $locked=true;
        return 1;
    });
    $web->sqliteCreateFunction('RELEASE_LOCK',static function ($key) use (&$locked) {
        $locked=false;
        return 1;
    });
    $web->exec("CREATE TABLE intra_course_cancellation_2008(actor,request_id,input_hash,source_hash,decision_json,
        enrollment_id INTEGER,phase);
        CREATE TABLE inscripcions(ID INTEGER,IDPAG INTEGER,PAGAMENT,A_PAGAR,`INSC CURS`,TIPUS_INSC,
            TIPUS_DESC INTEGER,USOC_PAYMENT_MODEL,FRACCIONAT INTEGER,FRACCIO INTEGER,GENERAT TEXT,DATA_BAIXA);
        CREATE TABLE regal(USAT);
        INSERT INTO inscripcions VALUES(5,12,'90.00','90.00','1','I',1,NULL,0,0,0,NULL);
        ALTER TABLE inscripcions ADD DNI TEXT DEFAULT 'QA';
        ALTER TABLE inscripcions ADD `ANY` TEXT DEFAULT '2026';
        ALTER TABLE inscripcions ADD MES TEXT DEFAULT '12';
        ALTER TABLE inscripcions ADD CURS TEXT DEFAULT 'EE';
        ALTER TABLE inscripcions ADD Grup TEXT DEFAULT 'A';
        ALTER TABLE inscripcions ADD usuari TEXT DEFAULT 'qa';
        ALTER TABLE inscripcions ADD CORREU TEXT DEFAULT 'qa@example.invalid';
        ALTER TABLE inscripcions ADD FACTURA_RELACIONADA TEXT;
        ALTER TABLE inscripcions ADD `DATA PAG` TEXT;
        ALTER TABLE inscripcions ADD PERENNE TEXT DEFAULT '0';
        ALTER TABLE inscripcions ADD MOTIU_BAIXA TEXT");
    $owner=str_repeat('c',64);
    $approved+=['actor_id'=>'qa','accredited_by'=>'fixture-accreditor','approved'=>true,'idpag'=>12,'state'=>'1','price_cents'=>9000,'owner_key'=>$owner];
    $d=$approved['decision'];
    $intent=['reason'=>$d['reason'],'notes'=>'Acord QA amb referència de prova','skip'=>$d['skip'],
        'choice'=>$d['choice'],'paid'=>$d['paid'],'refund'=>$d['refund'],'keep'=>$d['keep'],'hold'=>$d['hold'],
        'notices'=>['tutor_hash'=>null],'mail'=>['student_hash'=>str_repeat('c',64),'author'=>'QA','department'=>'Secretaria',
            'course'=>['TITOL'=>'Prova','DATAI'=>'2026-01-08'],'more'=>false]];
    $digest=hash('sha256',json_encode($intent,JSON_THROW_ON_ERROR));
    $approved['decision']['input_hash']=$digest;
    $web->beginTransaction();
    $sourceHash=Service\EnrollmentCancellationWebApproval::lockedSourceDigest($web,5);
    $web->rollBack();
    $approved['decision']['source_hash']=$sourceHash;
    $web->prepare("INSERT INTO intra_course_cancellation_2008 VALUES('qa',?,?,?,?,5,'REVIEW')")
        ->execute([$case['REQUEST_ID'],$digest,$sourceHash,json_encode($intent)]);
    $apply=fn(array $approval,int $protected=9000)=>$execution->applyTransitional($case['REQUEST_ID'],'qa','QA',$web,5,
        fn()=>$approval,
        fn()=>['approved'=>true,'basis'=>'VERIFIED_ACTIVE_OBLIGATION','protected_cents'=>$protected,
            'evidence_ref'=>'quote','enrollment_id'=>5,'idpag'=>12,'state'=>'1'],
        fn($s,$w,$lot,$root)=>$root+['verified'=>true,'lot_uuid'=>$lot,'current_enrollment_id'=>5,
            'current_idpag'=>12,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'receipt','owner_key'=>$owner]);
    putenv('SIF_CANCELLATION_2008_PAID=1');
    foreach ([0,9000] as $protected) {
        try { $apply($approved,$protected); throw new RuntimeException('Active price released'); }
        catch (DomainException) {}
        checkReservation(!$locked && !$web->inTransaction() && !$db->inTransaction());
    }
    // No WEB price or status mutation. Independent release for this case only.
    $approved['release']=['approved'=>true,'basis'=>'APPROVED_CANCELLATION_RELEASE',
        'evidence_ref'=>'approval:2008','obligation_ref'=>'quote','released_cents'=>9000,'protected_cents'=>0,
        'payment_cents'=>9000,'price_cents'=>9000,'state'=>'1','idpag'=>12,'actor_id'=>'qa',
        'enrollment_id'=>5,'request_id'=>$case['REQUEST_ID'],'input_hash'=>$digest,
        'source_hash'=>$sourceHash,'snapshot_hash'=>$hash,
        'uuid_original'=>$approved['fiscal']['uuid_original'],'uuid_rectifying_invoice'=>'R',
        'classification_event_uuid'=>'approved'];
    foreach (['input_hash'=>'stale','uuid_rectifying_invoice'=>'other','actor_id'=>'other','idpag'=>99,
        'approved'=>false,'protected_cents'=>1,'released_cents'=>8999] as $key=>$value) {
        $bad=$approved;
        $bad['release'][$key]=$value;
        try { $apply($bad); throw new RuntimeException('Invalid cancellation release accepted'); }
        catch (DomainException) {}
    }
    try { $apply($approved,0); throw new RuntimeException('False quote accepted'); } catch (DomainException) {}
    $web->exec("UPDATE inscripcions SET A_PAGAR='89.00'");
    try { $apply($approved); throw new RuntimeException('Stale approved price accepted'); } catch (DomainException) {}
    $web->exec("UPDATE inscripcions SET A_PAGAR='90.00'");
    foreach (['idpag'=>13,'approved'=>false,'actor_id'=>'other','owner_key'=>str_repeat('d',64),'grants'=>[]] as $k=>$v) {
        try { $apply([$k=>$v]+$approved); throw new RuntimeException('Bad evidence accepted'); }
        catch (DomainException) {}
        checkReservation(!$locked && !$web->inTransaction() && !$db->inTransaction());
    }
    foreach (['GENERAT'=>1,'FRACCIONAT'=>1,'TIPUS_DESC'=>4,'PAGAMENT'=>'89.00','TIPUS_INSC'=>'P','DATA_BAIXA'=>'2026-12-14','CORREU'=>'other@example.invalid','Grup'=>'B','DNI'=>'OTHER','PERENNE'=>'1','MOTIU_BAIXA'=>'changed'] as $field=>$value) {
        $old=$web->query("SELECT $field FROM inscripcions")->fetchColumn();
        $web->prepare("UPDATE inscripcions SET $field=?")->execute([$value]);
        try { $apply($approved); throw new RuntimeException("Changed WEB $field accepted"); }
        catch (DomainException) {}
        $web->prepare("UPDATE inscripcions SET $field=?")->execute([$old]);
        checkReservation(!$locked && !$web->inTransaction() && !$db->inTransaction());
    }
    $web->exec('INSERT INTO inscripcions(ID,IDPAG) VALUES (6,12)');
    try { $apply($approved); throw new RuntimeException('Shared IDPAG accepted'); } catch (DomainException) {}
    $web->exec('DELETE FROM inscripcions WHERE ID=6');
    // The ordinary API must supply the original enrollment before taking
    // FLOW; it cannot establish a stale consistent read via a case probe.
    try {
        $execution->execute($case['REQUEST_ID'],'qa',['GESTIO'],[]);
        throw new RuntimeException('Missing enrollment scope accepted');
    } catch (SifException $err) {checkReservation($err->getCode()===409);}
    checkReservation(!$db->inTransaction());
    // A distinct request already applied to the same enrollment blocks
    // this case under FLOW before consuming any independent approval.
    foreach (['ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED','ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'] as $state) {
        $db->prepare('INSERT INTO enrollment_cancellation_case(REQUEST_ID,UUID_CASE,SNAPSHOT_HASH,ACTOR_ID,ENROLLMENT_ID,STATE)
            VALUES (?,?,?,?,?,?)')->execute(['CANCEL-'.str_repeat('c',32),'other',$hash,'other',5,$state]);
        try { $apply($approved); throw new RuntimeException('Duplicate applied cancellation accepted'); }
        catch (SifException $err) { checkReservation($err->getCode()===409); }
        checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0
            && !$db->inTransaction() && !$web->inTransaction() && !$locked);
        $db->prepare('DELETE FROM enrollment_cancellation_case WHERE REQUEST_ID=?')->execute(['CANCEL-'.str_repeat('c',32)]);
    }
    $db->exec("CREATE TRIGGER reject_revision BEFORE INSERT ON enrollment_cancellation_case_revision
        BEGIN SELECT RAISE(ABORT,'revision rejected'); END");
    try { $apply($approved); throw new RuntimeException('Failed revision committed'); }
    catch (PDOException $e) { checkReservation(str_contains($e->getMessage(),'revision rejected')); }
    checkReservation(!$db->inTransaction() && (int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
    foreach (['operational_event','enrollment_cancellation_event'] as $table) {
        checkReservation((int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn()===0);
    }
    $db->exec('DROP TRIGGER reject_revision');
    checkReservation($apply($approved)['reused']===false);
    checkReservation($apply($approved)['reused']===true);
    foreach (['operational_event','enrollment_cancellation_event'] as $table) {
        checkReservation((int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn()===1);
    }
    $trace=$db->query('SELECT * FROM operational_event')->fetch(PDO::FETCH_ASSOC);
    $audit=json_decode($trace['AFTER_SNAPSHOT_JSON'],true,16,JSON_THROW_ON_ERROR);
    checkReservation($audit['refund_requested_cents']===3000 && $audit['kept_cents']===6000
        && $audit['reservation_id']===$case['UUID_CASE'] && $audit['refund_confirmed']===false
        && $audit['accredited_by']==='fixture-accreditor' && $trace['ACTOR_ID']==='qa'
        && $trace['UUID_PAYMENT']===null && !str_contains($trace['AFTER_SNAPSHOT_JSON'],'Baixa'));
    $db->exec("UPDATE operational_event SET AFTER_SNAPSHOT_JSON='{}'");
    try { $apply($approved); throw new RuntimeException('Corrupt trace replayed'); } catch (SifException) {}
    $db->prepare('UPDATE operational_event SET AFTER_SNAPSHOT_JSON=?')->execute([$trace['AFTER_SNAPSHOT_JSON']]);
    echo "OK audit rollback, single event pair and corrupt replay rejected\n";
    $stored=json_decode($db->query('SELECT DECISION_JSON FROM enrollment_cancellation_case')->fetchColumn(),true);
    checkReservation($stored['accredited_by']==='fixture-accreditor');
    $changed=$approved;
    $changed['accredited_by']='another-accreditor';
    try { $apply($changed); throw new RuntimeException('Accreditor substitution accepted'); } catch (SifException) {}
    $changed=$approved;
    $changed['release']['evidence_ref']='other-release';
    try { $apply($changed); throw new RuntimeException('Release substitution accepted'); } catch (SifException) {}
    $sourceAfter=$web->query('SELECT A_PAGAR,PAGAMENT,`INSC CURS` FROM inscripcions')->fetch(PDO::FETCH_NUM);
    checkReservation($sourceAfter===['90.00','90.00','1']);
    $approved['decision']['refund']=2500;
    try { $apply($approved); throw new RuntimeException('Changed replay accepted'); } catch (SifException|DomainException) {}
    checkReservation((int)$db->query('SELECT COUNT(*) FROM enrollment_cancellation_case_revision')->fetchColumn()===1);
    checkReservation((int)$db->query('SELECT reserved_cents FROM pending_refund_case')->fetchColumn()===3000);
    $display=json_decode($db->query('SELECT display_json FROM pending_refund_case')->fetchColumn(),true);
    checkReservation($display['kept_at_origin_cents']===6000);
    echo "OK WEB evidence, active protection, owner, grants and kept amount\n";
    echo "OK atomic decision, rollback and replay\n";
    $db->beginTransaction();
    $saved=$db->query('SELECT * FROM enrollment_cancellation_case')->fetch(PDO::FETCH_ASSOC);
    checkReservation(EnrollmentCancellationReservation::current($db,$saved,$live));
    checkReservation(!EnrollmentCancellationReservation::current($db,$saved,['available_funds'=>'60.00']+$live));
    $db->exec("UPDATE pending_refund_case SET state='IN_PROGRESS'");
    checkReservation(!EnrollmentCancellationReservation::current($db,$saved,$live));
    $db->rollBack();
    foreach (["UPDATE operational_event SET BEFORE_HASH='bad'",
        "UPDATE enrollment_cancellation_event SET RETURN_AMOUNT=30",
        "DELETE FROM enrollment_cancellation_event"] as $change) {
        $db->beginTransaction();
        $db->exec($change);
        checkReservation(!EnrollmentCancellationReservation::current($db,$saved,$live));
        $db->rollBack();
    }
    echo "OK current reservation and changed status\n";
    // Exercise other treatments with the same positive quote and a fresh
    // approved intent per scenario. Reset only the isolated SQLite fixture.
    foreach (['KEEP'=>[0,9000,0],'REFUND_TOTAL'=>[9000,0,0],'REVIEW'=>[0,0,9000]] as $choice=>$split) {
        $db->exec("DELETE FROM enrollment_cancellation_event; DELETE FROM operational_event;
            DELETE FROM pending_refund_event; DELETE FROM pending_refund_access;
            DELETE FROM pending_refund_lot; DELETE FROM pending_refund_case;
            DELETE FROM enrollment_cancellation_case_revision;
            UPDATE enrollment_cancellation_case SET STATE='DECISION_REQUIRED',
            DECISION_JSON=NULL,RESULT_JSON=NULL,DECISION_HASH=NULL");
        [$refund,$keep,$hold]=$split;
        $next=$approved;
        $next['decision']=compact('choice','refund','keep','hold')+$approved['decision'];
        $next['parts']=$keep===9000?[]:[$lot=>9000];
        $next['grants'][0]['decide']=$choice==='REVIEW';
        $nextIntent=array_replace($intent,compact('choice','refund','keep','hold'));
        $digest=hash('sha256',json_encode($nextIntent));
        $next['decision']['input_hash']=$next['release']['input_hash']=$digest;
        $web->prepare('UPDATE intra_course_cancellation_2008 SET input_hash=?,decision_json=?')
            ->execute([$digest,json_encode($nextIntent)]);
        $first=$apply($next);
        checkReservation(!$first['reused'] && $apply($next)['reused']);
        $pending=$db->query('SELECT * FROM pending_refund_case')->fetchAll(PDO::FETCH_ASSOC);
        if ($choice==='KEEP') {
            checkReservation($pending===[] && $first['reservation_id']===null);
        } else {
            checkReservation(count($pending)===1 && (int)$pending[0]['reserved_cents']===9000
                && (int)$pending[0]['authorized_cents']===$refund
                && $pending[0]['state']===($hold?'DECISION_REQUIRED':'AUTHORIZED'));
        }
        checkReservation($web->query('SELECT A_PAGAR,PAGAMENT,`INSC CURS` FROM inscripcions')->fetch(PDO::FETCH_NUM)===$sourceAfter);
    }
    echo "OK all four approved choices, active price and payment unchanged\n";
    // Actual partial payment: the receipt is 90 EUR against a price of
    // 120 EUR. The independent approval explicitly releases the whole
    // obligation. Exercise both invoice-on-receipt and invoice-before-payment,
    // as approved by DEC-FRAC; never invent a rectification or derive debt.
    $web->exec("UPDATE inscripcions SET A_PAGAR='120.00',FRACCIONAT=1,FRACCIO='90 ara, 30 pendents'");
    $nextIntent=array_replace($intent,['choice'=>'REFUND_PARTIAL','refund'=>3000,'keep'=>6000,'hold'=>0]);
    $digest=hash('sha256',json_encode($nextIntent,JSON_THROW_ON_ERROR));
    $web->beginTransaction();
    $partialSource=Service\EnrollmentCancellationWebApproval::lockedSourceDigest($web,5);
    $web->rollBack();
    $web->prepare('UPDATE intra_course_cancellation_2008 SET input_hash=?,source_hash=?,decision_json=?')
        ->execute([$digest,$partialSource,json_encode($nextIntent)]);
    foreach (['90.00'=>true,'120.00'=>true,'100.00'=>false] as $original=>$supported) {
        $db->exec("DELETE FROM enrollment_cancellation_event; DELETE FROM operational_event;
            DELETE FROM pending_refund_event; DELETE FROM pending_refund_access;
            DELETE FROM pending_refund_lot; DELETE FROM pending_refund_case;
            DELETE FROM enrollment_cancellation_case_revision;
            UPDATE enrollment_cancellation_case SET STATE='DECISION_REQUIRED',
            DECISION_JSON=NULL,RESULT_JSON=NULL,DECISION_HASH=NULL");
        $invoices->original=$original;
        $invoices->total='-'.$original;
        $live=$snapshots->resolve(5);
        $hash=hash('sha256',json_encode($live,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
        $db->prepare('UPDATE enrollment_cancellation_case SET SNAPSHOT_HASH=?')->execute([$hash]);
        $next=$approved;
        $next['price_cents']=12000;
        $next['decision']=array_replace($next['decision'],['choice'=>'REFUND_PARTIAL','refund'=>3000,'keep'=>6000,'hold'=>0,
            'input_hash'=>$digest,'source_hash'=>$partialSource,'snapshot_hash'=>$hash]);
        $next['release']=array_replace($next['release'],['input_hash'=>$digest,'source_hash'=>$partialSource,
            'snapshot_hash'=>$hash,'released_cents'=>12000,'price_cents'=>12000]);
        $next['parts']=[$lot=>3000];
        $bad=$next;
        $bad['release']['released_cents']=9000;
        try { $apply($bad,12000); throw new RuntimeException('Partial debt inferred as released'); } catch (DomainException) {}
        try {
            $result=$apply($next,12000);
            checkReservation($supported && !$result['reused']);
            checkReservation($apply($next,12000)['reused']);
            checkReservation((int)$db->query('SELECT reserved_cents FROM pending_refund_case')->fetchColumn()===3000);
        } catch (SifException $err) {
            if ($supported) throw $err;
            checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
        }
        checkReservation($web->query('SELECT A_PAGAR,PAGAMENT,`INSC CURS` FROM inscripcions')->fetch(PDO::FETCH_NUM)===['120.00','90.00','1']);
    }
    echo "OK partial payment, approved full release, reconciled fiscal coverage and unchanged WEB\n";

    // DEC-FRAC: two independently issued fractions, every original and
    // rectification independently approved, one economic owner, exact lots.
    $db->exec("DELETE FROM enrollment_cancellation_event; DELETE FROM operational_event;
        DELETE FROM pending_refund_event; DELETE FROM pending_refund_access;
        DELETE FROM pending_refund_lot; DELETE FROM pending_refund_case;
        DELETE FROM enrollment_cancellation_case_revision;
        UPDATE enrollment_cancellation_case SET STATE='DECISION_REQUIRED',
        DECISION_JSON=NULL,RESULT_JSON=NULL,DECISION_HASH=NULL");
    $invoices->multiple=true;
    Service\TransitionalEnrollmentFundSnapshot::$multiple=true;
    $second=Repo\InvoiceReadRepository::SECOND;
    $db->prepare("INSERT INTO factura_linia VALUES (?,'INSCRIPCIO',5),('R2','INSCRIPCIO',5)")->execute([$second]);
    $live=$snapshots->resolve(5);
    $hash=hash('sha256',json_encode($live,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
    $db->prepare('UPDATE enrollment_cancellation_case SET SNAPSHOT_HASH=?')->execute([$hash]);
    $next['decision']['snapshot_hash']=$next['release']['snapshot_hash']=$hash;
    $coverage=[[$approved['fiscal']['uuid_original'],'R','approved'],[$second,'R2','approved-2']];
    $next['fiscal']['coverage']=$coverage;
    $next['release']['fiscal_coverage_hash']=hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR));
    $next['parts']=[$lot=>2000,Service\TransitionalEnrollmentFundSnapshot::LOT2=>1000];
    $invalid=[];
    $bad=$next; unset($bad['fiscal']['coverage']); $invalid[]=$bad;
    $bad=$next; $bad['release']['fiscal_coverage_hash']=str_repeat('f',64); $invalid[]=$bad;
    $bad=$next; $bad['fiscal']['coverage'][1][2]='missing';
    $bad['release']['fiscal_coverage_hash']=hash('sha256',json_encode($bad['fiscal']['coverage'],JSON_THROW_ON_ERROR)); $invalid[]=$bad;
    $bad=$next; $bad['fiscal']['coverage'][1][1]='R';
    $bad['release']['fiscal_coverage_hash']=hash('sha256',json_encode($bad['fiscal']['coverage'],JSON_THROW_ON_ERROR)); $invalid[]=$bad;
    foreach ($invalid as $bad) {
        try { $apply($bad,12000); throw new RuntimeException('Invalid multi-invoice proof accepted'); }
        catch (SifException|DomainException) {}
        checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
    }
    // The existing projection sees only enrollment lines; another source
    // must not be silently included in a fully reversed original.
    $db->exec("INSERT INTO factura_linia VALUES ('R2','OTHER',99)");
    try { $apply($next,12000); throw new RuntimeException('Mixed fiscal document accepted'); }
    catch (SifException|DomainException) {}
    $db->exec("DELETE FROM factura_linia WHERE SOURCE_TYPE='OTHER'");
    checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
    // A total of 90 is not enough: each receipt must match its own root.
    Service\TransitionalEnrollmentFundSnapshot::$firstCents=4900;
    try { $apply($next,12000); throw new RuntimeException('Cross-invoice allocation accepted'); }
    catch (SifException|DomainException) {}
    Service\TransitionalEnrollmentFundSnapshot::$firstCents=5000;
    checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
    $result=$apply($next,12000);
    checkReservation(!$result['reused'] && $apply($next,12000)['reused']);
    checkReservation((int)$db->query('SELECT reserved_cents FROM pending_refund_case')->fetchColumn()===3000);
    checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_lot')->fetchColumn()===2);
    $saved=$db->query('SELECT * FROM enrollment_cancellation_case')->fetch(PDO::FETCH_ASSOC);
    checkReservation(json_decode($saved['DECISION_JSON'],true)['fiscal_coverage']===$coverage);
    $audit=json_decode($db->query('SELECT AFTER_SNAPSHOT_JSON FROM operational_event')->fetchColumn(),true);
    checkReservation($audit['fiscal_coverage']===$coverage);
    $db->beginTransaction();
    checkReservation(EnrollmentCancellationReservation::current($db,$saved,$live));
    $db->rollBack();
    checkReservation($web->query('SELECT A_PAGAR,PAGAMENT,`INSC CURS` FROM inscripcions')->fetch(PDO::FETCH_NUM)===['120.00','90.00','1']);
    echo "OK multi-invoice fractional cancellation, causal coverage, exact lots, idempotency and audit\n";

    // The independently approved retained obligation may be greater than
    // the receipts. No balance is exported, no WEB price or payment changed.
    // The original fiscal cause still needs a separate approved classification.
    $invoices->multiple=false;
    Service\TransitionalEnrollmentFundSnapshot::$multiple=false;
    $invoices->original='120.00';$invoices->total='-120.00';
    foreach ([
        ['REFUND_PARTIAL',3000,6000,0,5000,true],
        ['REFUND_PARTIAL',3000,6000,0,7000,false],
        ['KEEP',0,9000,0,12000,true],
        ['REFUND_TOTAL',9000,0,0,1000,false],
        ['REVIEW',0,0,9000,1000,false],
    ] as [$choice,$refund,$keep,$hold,$retain,$supported]) {
        $db->exec("DELETE FROM enrollment_cancellation_event; DELETE FROM operational_event;
            DELETE FROM pending_refund_event; DELETE FROM pending_refund_access;
            DELETE FROM pending_refund_lot; DELETE FROM pending_refund_case;
            DELETE FROM enrollment_cancellation_case_revision;
            UPDATE enrollment_cancellation_case SET STATE='DECISION_REQUIRED',
            DECISION_JSON=NULL,RESULT_JSON=NULL,DECISION_HASH=NULL");
        // KEEP without a rectification is admitted only by a real NO_FISCAL_EFFECT
        // classification and preservation of the entire verified original obligation.
        $noEffect=$choice==='KEEP';
        $invoices->rectified=!$noEffect;
        $live=$snapshots->resolve(5);
        $hash=hash('sha256',json_encode($live,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
        $db->prepare('UPDATE enrollment_cancellation_case SET SNAPSHOT_HASH=?')->execute([$hash]);
        $nextIntent=array_replace($intent,compact('choice','refund','keep','hold'));
        $digest=hash('sha256',json_encode($nextIntent,JSON_THROW_ON_ERROR));
        $web->prepare('UPDATE intra_course_cancellation_2008 SET input_hash=?,decision_json=?')
            ->execute([$digest,json_encode($nextIntent)]);
        $retention=$approved;
        $retention['price_cents']=12000;
        $retention['decision']=array_replace($approved['decision'],compact('choice','refund','keep','hold')+[
            'snapshot_hash'=>$hash,'source_hash'=>$partialSource,'input_hash'=>$digest]);
        $retention['fiscal']=array_replace($approved['fiscal'],[
            'fiscal_action'=>$noEffect?'NO_FISCAL_EFFECT':'RECTIFICATION_COMPLETED',
            'uuid_rectifying_invoice'=>$noEffect?null:'R','classification_event_uuid'=>$noEffect?'no-effect':'approved']);
        $retention['parts']=$refund+$hold>0?[$lot=>$refund+$hold]:[];
        $retention['grants'][0]['decide']=$choice==='REVIEW';
        $retention['release']=array_replace($approved['release'],[
            'basis'=>'APPROVED_CANCELLATION_RETENTION','released_cents'=>12000-$retain,'protected_cents'=>$retain,
            'price_cents'=>12000,'snapshot_hash'=>$hash,'source_hash'=>$partialSource,'input_hash'=>$digest,
            'uuid_rectifying_invoice'=>$retention['fiscal']['uuid_rectifying_invoice'],
            'classification_event_uuid'=>$retention['fiscal']['classification_event_uuid']]);
        // Tampering with the exact approval or with the independently
        // verified quote cannot release a protected amount.
        foreach (['released_cents'=>12000,'obligation_ref'=>'other','source_hash'=>str_repeat('e',64),
            'approved'=>false,'protected_cents'=>0] as $field=>$value) {
            $bad=$retention;$bad['release'][$field]=$value;
            try { $apply($bad,12000); throw new RuntimeException('Invalid retained obligation accepted'); }
            catch (DomainException|SifException) {}
            checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
        }
        if ($noEffect) {
            $bad=$retention;
            $bad['fiscal']['classification_event_uuid']=$bad['release']['classification_event_uuid']='approved';
            try { $apply($bad,12000); throw new RuntimeException('Wrong fiscal classification accepted'); }
            catch (SifException) {}
        }
        try {
            $result=$apply($retention,12000);
            checkReservation($supported && !$result['reused'] && $apply($retention,12000)['reused']);
            checkReservation($result['reservation_id']===($refund?$case['UUID_CASE']:null));
            checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===($refund?1:0));
            $saved=$db->query('SELECT * FROM enrollment_cancellation_case')->fetch(PDO::FETCH_ASSOC);
            $decision=json_decode($saved['DECISION_JSON'],true);
            checkReservation($decision['obligation_disposition']==='RETAINED' && $decision['protected_cents']===$retain);
            $audit=json_decode($db->query('SELECT AFTER_SNAPSHOT_JSON FROM operational_event')->fetchColumn(),true);
            checkReservation($audit['protected_cents']===$retain);
            $db->beginTransaction();
            checkReservation(EnrollmentCancellationReservation::current($db,$saved,$live));
            $db->rollBack();
        } catch (DomainException|SifException $err) {
            if ($supported) throw $err;
            checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
            checkReservation((int)$db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn()===0);
        }
        checkReservation($web->query('SELECT A_PAGAR,PAGAMENT,`INSC CURS` FROM inscripcions')->fetch(PDO::FETCH_NUM)===['120.00','90.00','1']);
    }
    echo "OK explicit retained obligation, partial returns within protection, KEEP without fiscal effect and replay\\n";

    // A partial fiscal correction is neither a refund amount nor a new rule:
    // the existing classification, actual linked document and explicit signed
    // fiscal amount have to agree even if the approved refund differs.
    $invoices->rectified=true;
    $invoices->original='120.00';$invoices->total='-30.00';
    $db->exec("DELETE FROM enrollment_cancellation_event; DELETE FROM operational_event;
        DELETE FROM pending_refund_event; DELETE FROM pending_refund_access;
        DELETE FROM pending_refund_lot; DELETE FROM pending_refund_case;
        DELETE FROM enrollment_cancellation_case_revision;
        UPDATE enrollment_cancellation_case SET STATE='DECISION_REQUIRED',
        DECISION_JSON=NULL,RESULT_JSON=NULL,DECISION_HASH=NULL");
    $live=$snapshots->resolve(5);
    $hash=hash('sha256',json_encode($live,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
    $db->prepare('UPDATE enrollment_cancellation_case SET SNAPSHOT_HASH=?')->execute([$hash]);
    $nextIntent=array_replace($intent,['choice'=>'REFUND_PARTIAL','refund'=>2000,'keep'=>7000,'hold'=>0]);
    $digest=hash('sha256',json_encode($nextIntent,JSON_THROW_ON_ERROR));
    $web->prepare('UPDATE intra_course_cancellation_2008 SET input_hash=?,decision_json=?')
        ->execute([$digest,json_encode($nextIntent)]);
    $partialFiscal=$approved;
    $partialFiscal['price_cents']=12000;
    $partialFiscal['decision']=array_replace($approved['decision'],['choice'=>'REFUND_PARTIAL','refund'=>2000,'keep'=>7000,'hold'=>0,
        'snapshot_hash'=>$hash,'source_hash'=>$partialSource,'input_hash'=>$digest]);
    $partialFiscal['parts']=[$lot=>2000];
    $partialFiscal['release']=array_replace($approved['release'],['price_cents'=>12000,'released_cents'=>12000,
        'snapshot_hash'=>$hash,'source_hash'=>$partialSource,'input_hash'=>$digest]);
    try { $apply($partialFiscal,12000); throw new RuntimeException('Partial fiscal correction inferred'); }
    catch (SifException) {}
    $amounts=[[$approved['fiscal']['uuid_original'],3000]];
    $partialFiscal['fiscal']['rectification_amounts']=$amounts;
    $partialFiscal['release']['rectification_amounts_hash']=hash('sha256',json_encode($amounts,JSON_THROW_ON_ERROR));
    $bad=$partialFiscal;
    $bad['release']['rectification_amounts_hash']=str_repeat('f',64);
    try { $apply($bad,12000); throw new RuntimeException('Wrong fiscal amount digest accepted'); }
    catch (SifException) {}
    foreach ([[['other',3000]],[[$amounts[0][0],2000]],[[$amounts[0][0],13000]],
        [[$amounts[0][0],0]],[$amounts[0],$amounts[0]]] as $wrong) {
        $bad=$partialFiscal;
        $bad['fiscal']['rectification_amounts']=$wrong;
        $bad['release']['rectification_amounts_hash']=hash('sha256',json_encode($wrong,JSON_THROW_ON_ERROR));
        try { $apply($bad,12000); throw new RuntimeException('Wrong fiscal amount accepted'); }
        catch (SifException) {}
        checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
    }
    $result=$apply($partialFiscal,12000);
    checkReservation(!$result['reused'] && $apply($partialFiscal,12000)['reused']);
    checkReservation((int)$db->query('SELECT reserved_cents FROM pending_refund_case')->fetchColumn()===2000);
    $saved=$db->query('SELECT * FROM enrollment_cancellation_case')->fetch(PDO::FETCH_ASSOC);
    checkReservation(json_decode($saved['DECISION_JSON'],true)['rectification_amounts']===$amounts);
    checkReservation(json_decode($saved['RESULT_JSON'],true)['fiscal']['rectification_amounts']===$amounts);
    $audit=json_decode($db->query('SELECT AFTER_SNAPSHOT_JSON FROM operational_event')->fetchColumn(),true);
    checkReservation($audit['rectification_amounts']===$amounts);
    $db->beginTransaction();
    checkReservation(EnrollmentCancellationReservation::current($db,$saved,$live));
    $db->rollBack();
    checkReservation($web->query('SELECT A_PAGAR,PAGAMENT,`INSC CURS` FROM inscripcions')->fetch(PDO::FETCH_NUM)===['120.00','90.00','1']);
    echo "OK explicit partial fiscal amount independent of refund and immutable trace\\n";

    // An invoice issued before any receipt has a different decision from
    // paid cancellation. No debt release, owner grant, or V5 reservation.
    $invoices->multiple=false;
    $invoices->unpaid=true;
    $invoices->original='120.00';$invoices->total='-120.00';
    $db->exec("DELETE FROM enrollment_fund_movement;
        CREATE TABLE payment_allocation(UUID_FACTURA,UUID_PAYMENT)");
    $web->exec("UPDATE inscripcions SET PAGAMENT='0.00',FRACCIONAT=0,FRACCIO=0");
    $nextIntent=array_replace($intent,['choice'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'keep'=>0,'hold'=>0]);
    $digest=hash('sha256',json_encode($nextIntent,JSON_THROW_ON_ERROR));
    $web->beginTransaction();
    $source=Service\EnrollmentCancellationWebApproval::lockedSourceDigest($web,5);
    $web->rollBack();
    $web->prepare('UPDATE intra_course_cancellation_2008 SET input_hash=?,source_hash=?,decision_json=?')
        ->execute([$digest,$source,json_encode($nextIntent)]);
    foreach ([false,true] as $rectified) {
        $db->exec("DELETE FROM enrollment_cancellation_event; DELETE FROM operational_event;
            DELETE FROM pending_refund_event; DELETE FROM pending_refund_access;
            DELETE FROM pending_refund_lot; DELETE FROM pending_refund_case;
            DELETE FROM enrollment_cancellation_case_revision;
            UPDATE enrollment_cancellation_case SET STATE='DECISION_REQUIRED',
            DECISION_JSON=NULL,RESULT_JSON=NULL,DECISION_HASH=NULL");
        $invoices->rectified=$rectified;
        $live=$snapshots->resolve(5);
        $hash=hash('sha256',json_encode($live,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
        $db->prepare('UPDATE enrollment_cancellation_case SET SNAPSHOT_HASH=?')->execute([$hash]);
        $zero=$approved;
        unset($zero['release'],$zero['owner_key']);
        $zero['price_cents']=12000;$zero['no_funds_ref']='accounting-zero';
        $zero['parts']=[];$zero['grants']=[];
        $zero['decision']=array_replace($zero['decision'],['choice'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'keep'=>0,'hold'=>0,
            'input_hash'=>$digest,'source_hash'=>$source,'snapshot_hash'=>$hash]);
        $zero['fiscal']['fiscal_action']=$rectified?'RECTIFICATION_COMPLETED':'NO_FISCAL_EFFECT';
        $zero['fiscal']['uuid_rectifying_invoice']=$rectified?'R':null;
        $zero['fiscal']['classification_event_uuid']=$rectified?'approved':'no-effect';
        $bad=$zero;unset($bad['no_funds_ref']);
        try { $apply($bad,12000); throw new RuntimeException('Missing zero attestation accepted'); } catch (DomainException) {}
        $bad=$zero;$bad['fiscal']['classification_event_uuid']='missing';
        try { $apply($bad,12000); throw new RuntimeException('Missing fiscal classification accepted'); } catch (SifException) {}
        $db->exec("INSERT INTO payment_allocation VALUES ('ffffffff-ffff-4fff-8fff-ffffffffffff','prior')");
        try { $apply($zero,12000); throw new RuntimeException('Net zero mistaken for no receipt'); } catch (SifException) {}
        $db->exec("DELETE FROM payment_allocation");
        $result=$apply($zero,12000);
        checkReservation(!$result['reused'] && $result['reservation_id']===null && $apply($zero,12000)['reused']);
        checkReservation((int)$db->query('SELECT COUNT(*) FROM pending_refund_case')->fetchColumn()===0);
        $saved=$db->query('SELECT * FROM enrollment_cancellation_case')->fetch(PDO::FETCH_ASSOC);
        checkReservation(json_decode($saved['DECISION_JSON'],true)['obligation_disposition']==='UNCHANGED');
        $db->beginTransaction();
        checkReservation(EnrollmentCancellationReservation::current($db,$saved,$live));
        $db->rollBack();
        checkReservation($web->query('SELECT A_PAGAR,PAGAMENT,`INSC CURS` FROM inscripcions')->fetch(PDO::FETCH_NUM)===['120.00','0.00','1']);
    }
    echo "OK approved unpaid invoice, no fiscal effect or full rectification, unchanged obligation and replay\n";

}
