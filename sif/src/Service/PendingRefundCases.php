<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Domain\PendingRefundCasePolicy as Policy;
use Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability as Availability;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository as Locks;

/** All changes join the caller's SIF transaction. No payment or fiscal writes here. */
final class PendingRefundCases
{
    private const EVENTS = [
        'start' => 'En tramitació',
        'incident' => 'Incidència comunicada',
        'resolve' => 'Incidència resolta',
        'retain' => 'Diners conservats',
        'authorize' => 'Retorn autoritzat',
        'split' => 'Retorn parcial autoritzat · resta conservada',
        'authorize_partial' => 'Retorn parcial autoritzat · resta reservada per decidir',
        'note' => 'Observació interna',
        'change_pending' => 'Canvi de curs pendent',
        'fiscal_review' => 'Revisió fiscal pendent',
    ];

    public function __construct(private PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Exception mode required');
        }
    }

    private function query(string $sql, array $params): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    private static function requireValid(bool $ok): void
    {
        if (!$ok) throw new \DomainException('Pending refund conflict');
    }

    private function transactionRequired(): void
    {
        self::requireValid($this->db->inTransaction());
    }

    /** For #1986 consumers, under the same enrollment lock as the ledger debit. */
    public function reservations(int $enrollment): array
    {
        $this->transactionRequired();
        (new Locks())->lockInscription($this->db, $enrollment);
        $lots = [];
        foreach ($this->query('SELECT lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE enrollment_id=? AND reserved_cents>0 ORDER BY lot_uuid,case_id FOR UPDATE', [$enrollment]) as $r) {
            $id = $r['lot_uuid'];
            $lots[$id] = ($lots[$id] ?? 0) + (int)$r['reserved_cents'];
        }
        return $lots;
    }

    /**
     * Server-side guard for other debits and new reservations. The snapshot
     * supplies gross eligible lots BEFORE FAC044 and must read them under lock.
     * Call in the debit transaction. Never add the lot caps to the global cap.
     */
    public function lockedAvailability(int $enrollment, callable $snapshot): array
    {
        $held=$this->reservations($enrollment);
        $source=$snapshot($this->db,$enrollment);
        $this->transactionRequired();
        return self::availabilityForLots($source,$held);
    }

    public static function availabilityForLots(array $source,array $held): array
    {
        if (!class_exists(Availability::class)) throw new \LogicException('Missing #2182 availability policy');
        foreach (['ledger_cents','web_cents'] as $field) {
            self::requireValid(is_int($source[$field]??null) && $source[$field]>=0);
        }
        foreach ($held as $lot=>$amount) {
            self::requireValid(is_string($lot) && is_int($amount) && $amount>0);
        }
        $view=Availability::calculate($source['ledger_cents'],$source['web_cents'],
            $source['protected_cents']??null,array_sum($held),
            ($source['receipts_verified']??null)===true,($source['owner_verified']??null)===true);
        if ($view['status']!=='CALCULATED') return $view+['available_by_lot'=>[]];
        $gross=$source['eligible_lots']??null;
        $free=[];
        $review=$view;
        $review['status']='REVIEW';
        $review['reason']='UNRECONCILED_LOT_RESERVATIONS';
        $review['available_cents']=0;
        $review['available_by_lot']=[];
        if (!is_array($gross) || array_diff_key($held,$gross)) return $review;
        foreach ($gross as $lot=>$amount) {
            $reserved=$held[$lot]??0;
            if (!is_string($lot) || !is_int($amount) || $amount<$reserved || $amount>$source['ledger_cents']) {
                return $review;
            }
            $free[$lot]=min($amount-$reserved,$view['available_cents']);
        }
        if (array_sum($gross)>$source['ledger_cents']) return $review;
        $view['available_cents']=min($view['available_cents'],array_sum($free));
        return $view+['available_by_lot'=>$free];
    }

    /** Validate the exact debit, including combined limits across several lots. */
    public function assertAvailableDebit(int $enrollment,array $parts,callable $snapshot): void
    {
        $view=$this->lockedAvailability($enrollment,$snapshot);
        self::requireValid($parts!==[] && $view['status']==='CALCULATED');
        foreach ($parts as $lot=>$amount) {
            self::requireValid(is_int($amount) && $amount>0 && $amount<=($view['available_by_lot'][$lot]??0));
        }
        self::requireValid(array_sum($parts)<=$view['available_cents']);
    }

    /** Private FAC044 read contract for #2112/#2182. The caller must hold
     * the shared origin/destination FLOW locks and supply the actual actor
     * and cancellation identity. This proves case membership and own holds
     * only, not ownership of money, consent, fiscal approval or permission
     * to transfer. Never use a summary or browser payload as this handoff.
     */
    public function lockedCourseCancellation(string $edition,int $enrollment,string $event,
        int $version,string $actor): array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development' && $version>0 && trim($actor)!=='');
        $key=hash('sha256',TransitionalMassCancellationFundPlan::originKey($edition,$enrollment,$event),true);
        (new Locks())->lockInscription($this->db,$enrollment);
        $row=$this->query('SELECT c.* FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.origin_key=? AND a.actor_id=? AND a.can_decide=1 FOR UPDATE',
            [$key,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row!==false);
        $lots=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? AND reserved_cents>0 ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$row['case_id']])->fetchAll(PDO::FETCH_ASSOC);
        $result=self::courseCancellationHandoff($row,$lots,$edition,$enrollment,$event,$version);
        $this->transactionRequired();
        return $result;
    }

    /** Normalize only locked persisted rows. Zero-money fiscal review,
     * authorized refunds and already closed decisions cannot enter TRANSFER.
     * Keep all personally identifying display fields outside the handoff.
     */
    public static function courseCancellationHandoff(array $row,array $lots,string $edition,
        int $enrollment,string $event,int $version): array
    {
        $key=hash('sha256',TransitionalMassCancellationFundPlan::originKey($edition,$enrollment,$event),true);
        $id=$row['case_id']??null;
        $display=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        self::requireValid(is_string($id) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)===1
            && ($row['origin_key']??null)===$key && $version>0
            && self::persistedCents($row['version']??null)===$version
            && ($row['state']??null)==='DECISION_REQUIRED'
            && ($display['origin']??null)==='Anul·lació de curs'
            && ($display['cancelled_edition']??null)===$edition
            && ($display['enrollment_ids']??null)===[$enrollment]
            && in_array($display['resolution']??'DECISION_PENDING',['DECISION_PENDING','CHANGE_PENDING'],true));
        $requested=self::persistedCents($row['requested_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        $authorized=self::persistedCents($row['authorized_cents']??null);
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        Policy::project('DECISION_REQUIRED',$requested,$authorized,$confirmed,$reserved);
        self::requireValid($requested===$reserved && $authorized===0 && $confirmed===0 && $lots!==[]);
        $own=[];$total=0;
        foreach ($lots as $lot) {
            $uuid=$lot['lot_uuid']??null;
            $n=self::persistedCents($lot['reserved_cents']??null);
            self::requireValid(self::persistedCents($lot['enrollment_id']??null)===$enrollment
                && is_string($uuid) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$uuid)===1
                && !isset($own[$uuid]) && $n>0 && $n<=$reserved-$total);
            $own[$uuid]=$n;
            $total+=$n;
        }
        self::requireValid($total===$reserved);
        ksort($own,SORT_STRING);
        return ['case'=>['case_id'=>$id,'origin_key'=>$key,'enrollment_id'=>$enrollment,
            'version'=>$version,'state'=>'DECISION_REQUIRED','requested_cents'=>$requested,
            'authorized_cents'=>$authorized,'confirmed_cents'=>$confirmed,'reserved_cents'=>$reserved],
            'own'=>$own];
    }

    /** Exact private FAC044 handoff of OWN reserve to a new course.
     * No HTTP transition, no release to a wallet, no refund. Keep the FLOW
     * locks and one savepoint across reserve consumption, existing writer,
     * projection PREPARE and immutable case event. The verified owner is
     * responsible for the other channel locks and independent authorization.
     * A stale/repeated call never performs a second debit. */
    public function transferOwnCourseCancellation(string $edition,int $origin,string $cancellationEvent,
        int $version,string $actor,string $name,int $destination,string $operationKey,string $uuidOperation,
        string $approvalDigest,array $selected,array $roots,array $baseline,array $gross,
        \Closure $transfer):array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development'&&$origin>0&&$destination>0&&$origin!==$destination
            &&trim($actor)!==''&&trim($name)!==''&&strlen($name)<=180
            &&preg_match('/^cc2007:[a-f0-9]{48}$/D',$operationKey)===1
            &&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuidOperation)===1
            &&$uuidOperation!==$cancellationEvent&&preg_match('/^[a-f0-9]{64}$/D',$approvalDigest)===1);
        SensitiveDiscountPaymentFence::lockAndAssertIds($this->db,[$origin,$destination]);
        $projector=new TransitionalEnrollmentPaymentProjection();
        $projector->assertNoPending($this->db,[$origin,$destination]);
        $ids=array_keys($baseline);sort($ids,SORT_NUMERIC);$pair=[$origin,$destination];sort($pair,SORT_NUMERIC);
        self::requireValid($ids===$pair&&($baseline[$destination]['before_cents']??null)===0
            &&($baseline[$origin]['idpag']??null)!==($baseline[$destination]['idpag']??null));
        $projector->assertBaselineLedger($this->db,$baseline);
        $snapshot=new TransitionalEnrollmentFundSnapshot();
        $lockedGross=$snapshot->lockedGrossLotResidual($this->db,$origin);
        ksort($lockedGross,SORT_STRING);ksort($gross,SORT_STRING);
        self::requireValid($lockedGross===$gross);
        $handoff=$this->lockedCourseCancellation($edition,$origin,$cancellationEvent,$version,$actor);
        $case=$handoff['case'];$own=$handoff['own'];$id=$case['case_id'];
        $held=$this->reservations($origin);
        self::requireValid($this->reservations($destination)===[]);
        $partition=self::courseTransferPartition($case,$gross,$held,$own,$selected);
        $total=$partition['selected_cents'];$left=$partition['pending_cents'];
        $expectedHeld=$partition['foreign_reserved_by_lot'];
        foreach ($partition['pending_by_lot'] as $lot=>$n) $expectedHeld[$lot]=($expectedHeld[$lot]??0)+$n;
        ksort($expectedHeld,SORT_STRING);
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build([
            'idempotency_key'=>$operationKey,'uuid_operation'=>$uuidOperation,'source_enrollment_id'=>$origin,
            'target_enrollment_id'=>$destination,'amount'=>intdiv($total,100).'.'.str_pad((string)($total%100),2,'0',STR_PAD_LEFT)]);
        $children=TransitionalEnrollmentFundTransferGuard::batchChildren($payload,$selected,$roots);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        foreach ($children as $key=>$child)
            self::requireValid($repo->findByIdempotencyKey($this->db,(string)$key,true)===null);
        $sp='fac044_course_transfer_'.bin2hex(random_bytes(8));
        self::requireValid($this->db->exec('SAVEPOINT '.$sp)!==false);
        try {
            // Release only the selected cents inside the uncommitted owning
            // transaction. The canonical writer now sees them as eligible.
            // No other consumer can observe or debit them under the FLOW locks.
            foreach ($own as $lot=>$n)
                $this->reduceOwnLot($id,$origin,$lot,$n,$n-($selected[$lot]??0));
            $actual=$this->reservations($origin);ksort($actual,SORT_STRING);
            self::requireValid($actual===$expectedHeld);
            $result=$transfer($this->db,$payload,$partition);
            $this->transactionRequired();
            self::requireValid(is_array($result)&&($result['idempotency_reused']??null)===false
                &&is_array($result['projection']??null));
            $projection=$result['projection'];
            $effects=$this->lockedCourseTransferEffects($payload,$children);
            $expected=TransitionalEnrollmentPaymentProjection::plan('TRANSFER',$effects,$baseline);
            $journal=$projector->load($this->db,$expected['operation'],true);
            self::requireValid($projection===$expected&&$journal!==null&&$journal['plan']===$expected&&!$journal['acknowledged']);
            $actual=$this->reservations($origin);ksort($actual,SORT_STRING);
            $actualOwn=[];
            foreach ($this->query('SELECT lot_uuid,reserved_cents FROM pending_refund_lot
                WHERE case_id=? AND enrollment_id=? AND reserved_cents>0 ORDER BY lot_uuid FOR UPDATE',[$id,$origin]) as $row)
                $actualOwn[$row['lot_uuid']]=self::persistedCents($row['reserved_cents']);
            self::requireValid($actual===$expectedHeld&&$actualOwn===$partition['pending_by_lot']
                &&$this->reservations($destination)===[]);
            TransitionalMassCancellationFundPlan::assertTransferReservationPostcondition($gross,$held,$own,
                $selected,$snapshot->lockedGrossLotResidual($this->db,$origin),$actual,$actualOwn);
            $raw=$this->query('SELECT display_json FROM pending_refund_case WHERE case_id=? FOR UPDATE',[$id])->fetchColumn();
            self::requireValid(is_string($raw));$display=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            $display['resolution']=$left>0?'DECISION_PENDING':'TRANSFERRED';
            $state=$left>0?'DECISION_REQUIRED':'CANCELLED';
            // requested now describes only the undecided remainder; the
            // original request and before/after lots are sealed in history.
            Policy::project($state,$left,0,0,$left);
            $changed=$this->query('UPDATE pending_refund_case SET requested_cents=?,reserved_cents=?,state=?,display_json=?,version=version+1
                WHERE case_id=? AND version=? AND state=\'DECISION_REQUIRED\' AND requested_cents=?
                AND reserved_cents=? AND authorized_cents=0 AND confirmed_cents=0',
                [$left,$left,$state,json_encode($display,JSON_THROW_ON_ERROR),$id,$version,$case['requested_cents'],$case['reserved_cents']]);
            self::requireValid($changed->rowCount()===1);
            $proof=['schema'=>'FAC044_COURSE_TRANSFER_V1','cancellation_event'=>$cancellationEvent,
                'operation_key'=>$operationKey,'uuid_operation'=>$uuidOperation,'approval_sha256'=>$approvalDigest,
                'origin'=>$origin,'destination'=>$destination,'requested_before_cents'=>$case['requested_cents'],
                'baseline'=>$baseline,'roots'=>$roots,'gross_before'=>$gross,'held_before'=>$held,
                'own_before'=>$own,'selected'=>$partition['selected_by_lot'],'own_after'=>$actualOwn,
                'projection'=>$expected['operation'],'projection_sha256'=>$expected['sha256']];
            $this->event($id,$version+1,$actor,$name,'course_transfer','Traspàs a un altre curs',$proof);
            $this->transactionRequired();
            self::requireValid($this->db->exec('RELEASE SAVEPOINT '.$sp)!==false);
            return $result+['case_id'=>$id,'case_version'=>$version+1,'remaining_reserved_cents'=>$left];
        } catch (\Throwable $e) {
            try {
                self::requireValid($this->db->inTransaction()&&$this->db->exec('ROLLBACK TO SAVEPOINT '.$sp)!==false
                    &&$this->db->exec('RELEASE SAVEPOINT '.$sp)!==false&&$this->db->inTransaction());
            } catch (\Throwable $cleanup) {
                $failure=new \Prisma\Sif\Exception\OwningTransactionRollbackRequired($e,$cleanup);
                \Prisma\Sif\Database\TransactionRollbackState::mark($this->db,$failure);
                throw $failure;
            }
            throw $e;
        }
    }

    /** Verify the exact canonical movement set and raw CONSUMES. No
     * historical transfer is inferred from current residuals. */
    private function lockedCourseTransferEffects(array $payload,array $children):array
    {
        $this->transactionRequired();
        $origin=$payload['id_insc_origin'];$destination=$payload['id_insc_destination'];
        $uuidOperation=$payload['uuid_operation'];$operationKey=$payload['idempotency_key'];
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());$effects=[];
        $prefix='FUND|1986|BATCH|'.hash('sha256',strtolower($operationKey)).'|';
        $actualKeys=$this->query('SELECT IDEMPOTENCY_KEY FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=?
            OR IDEMPOTENCY_KEY LIKE ? ORDER BY IDEMPOTENCY_KEY LIMIT 257 FOR UPDATE',[$operationKey,$prefix.'%'])->fetchAll(PDO::FETCH_COLUMN);
        $expectedKeys=array_map('strval',array_keys($children));
        sort($actualKeys,SORT_STRING);sort($expectedKeys,SORT_STRING);
        self::requireValid($actualKeys===$expectedKeys);
        foreach ($children as $key=>$child) {
            $m=$repo->findByIdempotencyKey($this->db,(string)$key,true);
            self::requireValid(is_array($m)&&$m['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'
                &&$m['CORRELATION_ID']===$child['input']['correlation_id']
                &&$m['UUID_OPERATION']===$uuidOperation&&(int)$m['ID_INSC_ORIGEN']===$origin
                &&(int)$m['ID_INSC_DESTI']===$destination&&$m['IMPORT']===$child['input']['amount']
                &&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null
                &&$m['UUID_PAYMENT']===null&&$m['UUID_CREDIT']===null&&$m['CURRENCY']==='EUR');
            $move=$m['UUID_MOVEMENT'];
            self::requireValid($this->query("SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                WHERE MOVEMENT_TYPE='REVERSAL' AND REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE",[$move])->fetchColumn()===false);
            $consumed=[];
            foreach ($this->query("SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance
                WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ID FOR UPDATE",[$move]) as $edge) {
                $lot=$edge['UUID_SOURCE_MOVEMENT'];self::requireValid(!isset($consumed[$lot]));
                self::requireValid(is_string($edge['IMPORT'])&&preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D',$edge['IMPORT'],$amount)===1);
                $consumed[$lot]=(int)$amount[1]*100+(int)$amount[2];
            }
            TransitionalEnrollmentFundTransferGuard::assertSamePlan($child['parts'],$consumed);
            $effects[]=['movement_uuid'=>$move,'origin'=>$origin,'destination'=>$destination,'cents'=>array_sum($consumed)];
        }
        return $effects;
    }

    /** Read-only recovery from the original case version, signature digest
     * and operation anchor. No second reservation use, effect or PREPARE. */
    public function inspectOwnCourseCancellationTransfer(string $edition,int $origin,string $cancellationEvent,
        int $version,string $actor,int $destination,string $operationKey,string $uuidOperation,
        string $approvalDigest,string $caseId,array $selected,array $expectedBaseline):array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development'&&$origin>0&&$destination>0&&$origin!==$destination
            &&$version>0&&preg_match('/^cc2007:[a-f0-9]{48}$/D',$operationKey)===1);
        SensitiveDiscountPaymentFence::lockAndAssertIds($this->db,[$origin,$destination]);
        $originKey=hash('sha256',TransitionalMassCancellationFundPlan::originKey($edition,$origin,$cancellationEvent),true);
        $row=$this->query('SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND c.origin_key=? AND a.actor_id=? AND a.can_decide=1 FOR UPDATE',
            [$caseId,$originKey,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(is_array($row)&&self::persistedCents($row['version'])>$version);
        $event=$this->query("SELECT actor_id,action_name,allocation_json FROM pending_refund_event
            WHERE case_id=? AND version=? FOR UPDATE",[$caseId,$version+1])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(is_array($event)&&$event['actor_id']===$actor&&$event['action_name']==='course_transfer');
        $proof=json_decode($event['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        self::requireValid(is_array($proof)&&($proof['schema']??null)==='FAC044_COURSE_TRANSFER_V1'
            &&($proof['cancellation_event']??null)===$cancellationEvent&&($proof['operation_key']??null)===$operationKey
            &&($proof['uuid_operation']??null)===$uuidOperation&&($proof['approval_sha256']??null)===$approvalDigest
            &&($proof['origin']??null)===$origin&&($proof['destination']??null)===$destination
            &&is_array($proof['baseline']??null)&&is_array($proof['roots']??null)&&is_array($proof['selected']??null)
            &&is_array($proof['own_before']??null)&&is_array($proof['own_after']??null)
            &&is_array($proof['held_before']??null)&&is_array($proof['gross_before']??null));
        ksort($selected,SORT_STRING);ksort($proof['selected'],SORT_STRING);
        self::requireValid($proof['selected']===$selected
            &&TransitionalCourseChangeEventBinding::digest(['baseline'=>$proof['baseline']])
                ===TransitionalCourseChangeEventBinding::digest(['baseline'=>$expectedBaseline]));
        $partition=self::courseTransferPartition(['state'=>'DECISION_REQUIRED','authorized_cents'=>0,'confirmed_cents'=>0,
            'requested_cents'=>$proof['requested_before_cents'],'reserved_cents'=>$proof['requested_before_cents']],
            $proof['gross_before'],$proof['held_before'],$proof['own_before'],$selected);
        ksort($proof['own_after'],SORT_STRING);
        self::requireValid($partition['pending_by_lot']===$proof['own_after']);
        $total=$partition['selected_cents'];
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build([
            'idempotency_key'=>$operationKey,'uuid_operation'=>$uuidOperation,'source_enrollment_id'=>$origin,
            'target_enrollment_id'=>$destination,'amount'=>intdiv($total,100).'.'.str_pad((string)($total%100),2,'0',STR_PAD_LEFT)]);
        $children=TransitionalEnrollmentFundTransferGuard::batchChildren($payload,$selected,$proof['roots']);
        $plan=TransitionalEnrollmentPaymentProjection::plan('TRANSFER',$this->lockedCourseTransferEffects($payload,$children),
            $expectedBaseline);
        $journal=(new TransitionalEnrollmentPaymentProjection())->load($this->db,$plan['operation'],true);
        self::requireValid($journal!==null&&$journal['plan']===$plan&&($proof['projection']??null)===$plan['operation']
            &&($proof['projection_sha256']??null)===$plan['sha256']);
        if (!$journal['acknowledged']) {
            $own=[];
            foreach ($this->query('SELECT lot_uuid,reserved_cents FROM pending_refund_lot
                WHERE case_id=? AND enrollment_id=? AND reserved_cents>0 ORDER BY lot_uuid FOR UPDATE',[$caseId,$origin]) as $lot)
                $own[$lot['lot_uuid']]=self::persistedCents($lot['reserved_cents']);
            self::requireValid($this->reservations($destination)===[]&&$own===$proof['own_after']
                &&self::persistedCents($row['reserved_cents'])===$partition['pending_cents']
                &&self::persistedCents($row['authorized_cents'])===0&&self::persistedCents($row['confirmed_cents'])===0);
            TransitionalMassCancellationFundPlan::assertTransferReservationPostcondition($proof['gross_before'],$proof['held_before'],
                $proof['own_before'],$selected,(new TransitionalEnrollmentFundSnapshot())->lockedGrossLotResidual($this->db,$origin),
                $this->reservations($origin),$own);
        }
        return ['status'=>$journal['acknowledged']?'MONETARY_ACKNOWLEDGED':'PROJECTION_PENDING',
            'projection'=>$plan,'case_id'=>$caseId,'case_version'=>$version+1,'remaining_reserved_cents'=>$partition['pending_cents']];
    }

    /** Pure validation for the exact positive own-reservation slice. */
    public static function courseTransferPartition(array $case,array $gross,array $held,array $own,array $selected):array
    {
        self::requireValid(($case['state']??null)==='DECISION_REQUIRED'&&($case['authorized_cents']??null)===0
            &&($case['confirmed_cents']??null)===0&&($case['requested_cents']??null)===array_sum($own)
            &&($case['reserved_cents']??null)===array_sum($own));
        return TransitionalMassCancellationFundPlan::reservationPartition($gross,$held,$own,$selected,'TRANSFER',false);
    }

    private static function persistedCents(mixed $value): int
    {
        self::requireValid((is_int($value)||is_string($value))
            && preg_match('/^(0|[1-9][0-9]{0,11})$/D',(string)$value)===1);
        return (int)$value;
    }

    /** A no-case outcome is not permission to discard an existing FAC044
     * decision (including a closed case), an active hold or an unacknowledged
     * projection. The owning producer must recover its durable event instead.
     * Shared by individual and mass cancellation, under the same FLOW lock.
     */
    private function assertNoCaseDisposition(int $enrollment,string $originKey): void
    {
        $this->transactionRequired();
        (new Locks())->lockInscription($this->db,$enrollment);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,[$enrollment]);
        $old=$this->query('SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256',$originKey,true)])->fetchColumn();
        self::requireValid($old===false && $this->reservations($enrollment)===[]);
        $this->transactionRequired();
    }

    /** #2113 server-side handoff after approval. No browser data or guessed lot selection. */
    public function reserveCancellation(string $eventId,int $enrollment,string $choice,
        int $released,int $requested,string $caseId,string $actor,string $name,
        array $display,array $lots,array $grants,callable $commercialEvidence): ?string
    {
        $this->transactionRequired();
        self::requireValid(trim($eventId)!=='' && $enrollment>0);
        $decision=self::cancellationDecision($choice,$released,$requested);
        $originKey='BAIXA:'.$enrollment.':'.$eventId;
        if ($decision===null) {
            self::requireValid($lots===[]);
            // KEEP and NO_PAYMENT create no case, but must not contradict a
            // previously recorded refund decision or a pending WEB projection.
            // FAC044 owns this absence check; the cancellation owner retains
            // independent approval, fiscal evidence and the whole fund split.
            $this->assertNoCaseDisposition($enrollment,$originKey);
            return null;
        }
        $total=0;
        foreach ($lots as $part) {
            self::requireValid(($part['enrollment_id']??null)===$enrollment && is_int($part['cents']??null)
                && $part['cents']>0);
            $total+=$part['cents'];
        }
        self::requireValid($total===($decision?$released:$requested));
        $display['origin']='Baixa';
        unset($display['kept_at_origin_cents']);
        if ($choice==='REFUND_PARTIAL') $display['kept_at_origin_cents']=$released-$requested;
        return $this->reserveDirect($caseId,$originKey,$actor,$name,
            $display,$lots,$grants,$decision,$commercialEvidence);
    }

    /** #2179 receipt-only composition for FAC044, not a transfer approval.
     * The owner supplies independent protection and current receipt approval
     * readers; no caller-supplied ownership/consent substitution. The existing
     * #2179/#2182 adapters own the proof and snapshot, not FAC044.
     * Lazy composition preserves zero-money and already-reserved paths which
     * do not need a new receipt read. The callback never changes transactions.
     */
    public function receiptCommercialEvidence(PDO $web,\Closure $protection,
        \Closure $receiptApproval): \Closure
    {
        $this->transactionRequired();
        if (getenv('SIF_ENV')!=='development' || $web===$this->db
            || !$web->inTransaction() || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Locked separate DEV evidence connections required');
        }
        $sif=$this->db;
        return static function(PDO $db,int $enrollment,array $roots,?int $destination=null)
            use($sif,$web,$protection,$receiptApproval):array {
            if ($db!==$sif || !$sif->inTransaction() || !$web->inTransaction()
                || $destination!==null || $enrollment<=0
                || !is_callable([CourseTermsFundEvidence::class,'commercialEvidence'])) {
                throw new \LogicException('FAC044 receipt-only evidence unavailable or outside scope');
            }
            $reader=CourseTermsFundEvidence::commercialEvidence($web,[
                'protection'=>$protection,
                'ownership_receipt_only'=>true,
                'ownership_receipt_approval'=>$receiptApproval,
            ]);
            $result=$reader($db,$enrollment,$roots,null);
            if (!$sif->inTransaction() || !$web->inTransaction()) {
                throw new \LogicException('FAC044 evidence owner lost transaction');
            }
            return $result;
        };
    }

    /** Canonical #2008 mass-cancellation entry with #2179 receipt evidence.
     * Same FAC044 origin key, locks, reservation and idempotency as before.
     * A missing/revoked owner remains REVIEW via the shared availability
     * checks; never reinterpret an unverifiable positive amount as zero.
     */
    public function reserveCourseCancellationWithReceiptEvidence(PDO $web,int $enrollment,
        string $edition,string $actor,string $name,callable $readApproved,
        \Closure $protection,\Closure $receiptApproval,?array $refundConfig=null): ?string
    {
        $evidence=$this->receiptCommercialEvidence($web,$protection,$receiptApproval);
        return $this->reserveCourseCancellation($enrollment,$edition,$actor,$name,$readApproved,$evidence,$refundConfig);
    }

    /**
     * Trusted bulk-cancellation producer only. The caller must re-read the
     * committed academic cancellation and verified fiscal/fund evidence under
     * the enrollment lock. No browser payload, academic write or fiscal writer.
     * Same edition/enrollment is the durable idempotency identity.
     */
    public function reserveCourseCancellation(int $enrollment,string $edition,string $actor,string $name,
        callable $readApproved,callable $commercialEvidence,?array $refundConfig=null): ?string
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development' && $enrollment>0
            && trim($edition)!=='' && strlen($edition)<=160 && trim($actor)!=='');
        (new Locks())->lockInscription($this->db,$enrollment);
        $a=$readApproved($this->db,$enrollment,$edition);
        $this->transactionRequired();
        self::requireValid(($a['approved']??null)===true && ($a['enrollment_id']??null)===$enrollment
            && ($a['edition']??null)===$edition && is_array($a['display']??null)
            && is_array($a['lots']??null) && is_array($a['grants']??null)
            && is_int($a['released_cents']??null) && $a['released_cents']>=0
            && is_string($a['case_id']??null));
        $display=$a['display'];
        $display['origin']='Anul·lació de curs';
        $display['cancelled_edition']=$edition;
        $display['cancellation_date']=$a['cancellation_date']??null;
        $display['fiscal_status']=$a['fiscal_status']??null;
        unset($display['kept_at_origin_cents'],$display['destination_enrollment_id']);
        self::requireValid(self::validCourseCancellationDisplay($display));
        $total=0;
        foreach ($a['lots'] as $part) {
            self::requireValid(($part['enrollment_id']??null)===$enrollment
                && is_int($part['cents']??null) && $part['cents']>0 && $part['cents']<=999999999999);
            $total+=$part['cents'];
            self::requireValid($total<=999999999999);
        }
        self::requireValid($total===$a['released_cents']);
        $key='ANUL_CURS:'.hash('sha256',json_encode([$edition,$enrollment],JSON_THROW_ON_ERROR));
        // A linked origin remains occupied even after its original hold is
        // consumed or released. No second case on a later cancellation replay.
        $linked=$this->linkedCancellation($enrollment,$key);
        if ($linked!==null || array_key_exists('reuse',$a)) {
            return $this->reuseCancellation($enrollment,$key,$actor,$name,$a,$display,$linked,$commercialEvidence,$refundConfig);
        }
        if ($total===0 && $display['fiscal_status']==='NOT_REQUIRED') {
            $this->assertNoCaseDisposition($enrollment,$key);
            return null;
        }
        // Existing reservations from other origins are not silently superseded.
        // The producer must reconcile them; never reserve the same funds twice.
        $existing=$this->query('SELECT DISTINCT c.case_id FROM pending_refund_case c
            JOIN pending_refund_lot l ON l.case_id=c.case_id
            WHERE l.enrollment_id=? AND l.reserved_cents>0 AND c.origin_key<>?',
            [$enrollment,hash('sha256',$key,true)])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid($existing===[]);
        if ($total===0) {
            self::requireValid($display['fiscal_status']==='PENDING_REVIEW' && !empty($display['invoices']));
            return $this->reserve($a['case_id'],$key,$actor,$name,$display,[],$a['grants'],true,
                static fn()=>throw new \LogicException('No monetary reservation'),$enrollment);
        }
        return $this->reserveDirect($a['case_id'],$key,$actor,$name,$display,$a['lots'],$a['grants'],true,$commercialEvidence);
    }

    /** Existing FAC044 event journal is the durable origin association.
     * Only the internal writer can attach structured allocation metadata to
     * a note. Include closed cases; no reliance on a still-positive hold.
     * Caller already owns FLOW for this enrollment.
     */
    private function linkedCancellation(int $enrollment,string $key):?array
    {
        $this->transactionRequired();
        $rows=$this->query("SELECT e.case_id,e.actor_id,e.allocation_json FROM pending_refund_event e
            WHERE e.action_name='note'
            AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.schema'))='FAC044_CANCELLATION_LINK_V1'
            AND JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.origin'))=?
            AND EXISTS (SELECT 1 FROM pending_refund_lot l
                WHERE l.case_id=e.case_id AND l.enrollment_id=?)
            LIMIT 2 FOR UPDATE NOWAIT",[hash('sha256',$key),$enrollment])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($rows)<=1);
        return $rows[0]??null;
    }

    /** Explicit persisted producer approval only. No automatic reuse by
     * amount, student, payer, or a guessed case. A note links the academic
     * origin without changing the prior economic decision or its grants.
     * A caller must roll back the entire transaction on every exception.
     */
    private function reuseCancellation(int $enrollment,string $key,string $actor,string $name,
        array $a,array $display,?array $linked,callable $commercialEvidence,?array $refundConfig):string
    {
        $reuse=$a['reuse']??null;
        $event=$a['cancellation_event']??null;
        self::requireValid(is_array($reuse) && is_string($event)
            && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$event)===1
            && is_string($reuse['baixa_event']??null) && trim($reuse['baixa_event'])!==''
            && strlen($reuse['baixa_event'])<=160
            && is_int($reuse['version']??null) && $reuse['version']>0 && $reuse['version']<4294967295
            && is_string($reuse['case_id']??null) && $reuse['case_id']===$a['case_id']
            && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$a['case_id'])===1
            && $a['released_cents']>0 && trim($name)!=='');
        $id=$reuse['case_id'];
        $parts=$a['lots'];ksort($parts,SORT_STRING);
        $grants=$a['grants'];
        $registrations=$reuse['settlements']??[];
        self::requireValid(is_array($registrations) && array_is_list($registrations)
            && count($registrations)<=100);
        foreach ($registrations as $registration) self::requireValid(is_string($registration)
            && preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        self::requireValid(count(array_unique($registrations))===count($registrations));
        sort($registrations,SORT_STRING);
        $input=[$id,$reuse['version'],$reuse['baixa_event'],$event,$actor,$a['released_cents'],$parts,$grants,$display];
        // Preserve the original V1 hash for already-linked full reservations.
        if ($registrations!==[]) $input[]=$registrations;
        $retention=$reuse['retention']??null;
        if (array_key_exists('retention',$reuse)) {
            self::requireValid(is_array($retention) && count($retention)===2
                && is_string($retention['request_id']??null)
                && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$retention['request_id'])===1
                && is_string($retention['decision_hash']??null)
                && preg_match('/^[a-f0-9]{64}$/D',$retention['decision_hash'])===1);
            // Tagged extension preserves all earlier link hashes.
            $input[]=['retention'=>['request_id'=>$retention['request_id'],
                'decision_hash'=>$retention['decision_hash']]];
        }
        $splitVersion=$reuse['split_version']??null;
        if (array_key_exists('split_version',$reuse)) {
            self::requireValid($retention===null && is_int($splitVersion)
                && $splitVersion>=2 && $splitVersion<=$reuse['version']);
            $input[]=['split_version'=>$splitVersion];
        }
        $proof=['schema'=>'FAC044_CANCELLATION_LINK_V1','origin'=>hash('sha256',$key),
            'proof'=>hash('sha256',json_encode($input,JSON_THROW_ON_ERROR))];
        // Never allow an alias alongside an actual mass-cancellation case.
        self::requireValid($this->query('SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256',$key,true)])->fetchColumn()===false);
        $row=$this->query('SELECT c.* FROM pending_refund_case c
            JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 AND a.can_decide=1 FOR UPDATE',
            [$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row!==false && $row['origin_key']===hash('sha256',
            'BAIXA:'.$enrollment.':'.$reuse['baixa_event'],true));
        if ($linked!==null) {
            $saved=json_decode($linked['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            self::requireValid($linked['case_id']===$id && $linked['actor_id']===$actor
                && is_array($saved) && count($saved)===3
                && ($saved['schema']??null)===$proof['schema'] && ($saved['origin']??null)===$proof['origin']
                && ($saved['proof']??null)===$proof['proof']);
            $this->transactionRequired();
            return $id;
        }
        // A physical enrollment can only link its individual case to one
        // mass origin. An approved replay uses the immutable note above.
        self::requireValid($this->query("SELECT version FROM pending_refund_event
            WHERE case_id=? AND action_name='note'
            AND JSON_UNQUOTE(JSON_EXTRACT(allocation_json,'$.schema'))='FAC044_CANCELLATION_LINK_V1'
            LIMIT 1 FOR UPDATE NOWAIT",[$id])->fetchColumn()===false);
        $lots=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        $consumed=$this->verifiedReuseConsumption($row,$enrollment,$registrations,$actor,$refundConfig);
        $retained=$this->verifiedReuseRetention($row,$enrollment,$reuse['baixa_event'],$retention,$parts,$consumed);
        $splitRetained=$this->verifiedReuseSplit($row,$enrollment,$splitVersion,$parts,$consumed);
        if ($splitRetained!==[]) $retained=array_sum($splitRetained);
        $own=self::validateCancellationReuse($row,$lots,$enrollment,$reuse['version'],$a['released_cents'],$parts,$display,$consumed,$retained,$splitRetained);
        // No ACL expansion. Every grant requested by the mass producer must
        // already be covered by the original case's permissions.
        self::requireValid($grants!==[]);
        foreach ($grants as $grant) {
            self::requireValid(is_string($grant['actor_id']??null) && trim($grant['actor_id'])!==''
                && is_bool($grant['manage']??null) && is_bool($grant['decide']??null));
            $old=$this->query('SELECT can_manage,can_decide FROM pending_refund_access
                WHERE case_id=? AND actor_id=? FOR UPDATE',[$id,$grant['actor_id']])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($old!==false && (!$grant['manage']||(int)$old['can_manage']===1)
                && (!$grant['decide']||(int)$old['can_decide']===1));
        }
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,[$enrollment]);
        $held=$this->reservations($enrollment);ksort($held,SORT_STRING);
        self::requireValid($held===$own);
        $reader=new TransitionalEnrollmentFundSnapshot();
        $view=$this->lockedAvailability($enrollment,static fn(PDO $db,int $id):array=>
            $reader->read($db,$id,$commercialEvidence));
        self::requireValid($view['status']==='CALCULATED' && $view['reserved_cents']===$a['released_cents']
            && $view['held_cents']-$view['protected_cents']===$a['released_cents']
            && ($retained===0 || $view['protected_cents']===$retained)
            && $view['available_cents']===0);
        $this->transactionRequired();
        $changed=$this->query('UPDATE pending_refund_case SET version=version+1
            WHERE case_id=? AND version=? AND state=? AND requested_cents=? AND authorized_cents=?
            AND confirmed_cents=? AND reserved_cents=?',
            [$id,$reuse['version'],$row['state'],$row['requested_cents'],$row['authorized_cents'],
                $row['confirmed_cents'],$row['reserved_cents']]);
        self::requireValid($changed->rowCount()===1);
        $this->event($id,$reuse['version']+1,$actor,$name,'note','Vinculació a anul·lació de curs (expedient existent)',$proof);
        $this->transactionRequired();
        return $id;
    }

    /** Read the original UC028 effects and durable projection ACKs, not an
     * amount inferred from the current residual. Trusted config is supplied
     * by the server owner, never the persisted approval/browser. No writes.
     */
    private function verifiedReuseConsumption(array $row,int $enrollment,array $registrations,
        string $actor,?array $config):array
    {
        $this->transactionRequired();
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        $id=$row['case_id'];
        $settlements=$this->query('SELECT registration_id,uuid_payment,cents,version FROM pending_refund_settlement
            WHERE case_id=? ORDER BY registration_id LIMIT 101 FOR UPDATE NOWAIT',[$id])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(array_column($settlements,'registration_id')===$registrations);
        if ($confirmed===0) {
            self::requireValid($registrations===[]);
            return [];
        }
        self::requireValid($row['state']==='PARTIAL' && $registrations!==[] && $config!==null
            && ($config['refund_registration']['enabled']??null)===true
            && ($config['refund_registration']['transitional_only']??null)===true);
        $workflow=new RefundRegistrationWorkflow($this->db,$config);
        self::requireValid($workflow->usesTransitionalProjectionConnection($this->db)===true);
        $consumed=[];$total=0;
        foreach ($settlements as $settlement) {
            $registration=$settlement['registration_id'];
            $n=self::persistedCents($settlement['cents']);
            self::requireValid($n>0 && $n<=$confirmed-$total
                && self::persistedCents($settlement['version'])<=self::persistedCents($row['version']));
            $plan=$workflow->verifiedSettledTransitionalProjectionPlan($registration);
            $handoff=$workflow->verifiedTransitionalSettlementHandoff($registration);
            self::requireValid(($plan['pending_case_id']??null)===$id && ($handoff['pending_case_id']??null)===$id
                && ($plan['case_id']??null)===$registration && ($plan['uuid_payment']??null)===$settlement['uuid_payment']
                && ($plan['refund_cents']??null)===$n && ($plan['currency']??null)==='EUR'
                && ($handoff['plan']??null)===array_diff_key($plan,['pending_case_id'=>true]));
            $selection=$handoff['reserved_selection']??null;
            self::requireValid(is_array($selection) && array_keys($selection)===[$enrollment]
                && is_array($selection[$enrollment]) && $selection[$enrollment]!==[]);
            $subtotal=0;
            foreach ($selection[$enrollment] as $lot=>$cents) {
                self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                    && is_int($cents) && $cents>0 && $cents<=$n-$subtotal);
                $consumed[$lot]=($consumed[$lot]??0)+$cents;
                $subtotal+=$cents;
            }
            self::requireValid($subtotal===$n);
            $projection=$this->projectionForRegistration($registration,true);
            $manifest=$projection['plan'];
            $baseline=$handoff['baseline']??null;
            self::requireValid(is_array($baseline) && array_keys($baseline)===[$enrollment]
                && $projection['acknowledged']===true
                && $this->projectionRecoveryPayment($id,$actor,$manifest,true)===$settlement['uuid_payment']
                && count($manifest['rows'])===1 && $manifest['rows'][0]['enrollment_id']===$enrollment
                && $manifest['rows'][0]['idpag']===($baseline[$enrollment]['idpag']??null)
                && $manifest['rows'][0]['before_cents']===($baseline[$enrollment]['before_cents']??null)
                && $manifest['rows'][0]['before_cents']-$manifest['rows'][0]['after_cents']===$n
                && count($plan['enrollments'])===1 && $plan['enrollments'][0]['enrollment_id']===$enrollment
                && $plan['enrollments'][0]['refund_cents']===$n);
            $moves=$plan['enrollments'][0]['movement_uuids'];sort($moves,SORT_STRING);
            self::requireValid($moves===$manifest['movements']);
            $total+=$n;
        }
        self::requireValid($total===$confirmed);
        $this->transactionRequired();
        return $consumed;
    }

    /** Initial REFUND_PARTIAL decision only. Reuse the #2113 durable
     * decision and trace verifier, not display text as consent. Later split
     * decisions require a separate immutable approval contract.
     */
    private function verifiedReuseRetention(array $row,int $enrollment,string $baixaEvent,
        ?array $reference,array $parts,array $consumed):int
    {
        $this->transactionRequired();
        if ($reference===null) return 0;
        $repo=new \Prisma\Sif\Repository\EnrollmentCancellationCaseRepository(new UuidGenerator());
        $original=$repo->findByRequestId($this->db,$reference['request_id'],true);
        self::requireValid($original!==null && ($original['UUID_CASE']??null)===$baixaEvent
            && $baixaEvent===$row['case_id'] && ($original['REQUEST_ID']??null)===$reference['request_id']
            && ($original['DECISION_HASH']??null)===$reference['decision_hash']
            && self::persistedCents($original['ENROLLMENT_ID']??null)===$enrollment
            && in_array($original['STATE']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true));
        $decision=json_decode((string)($original['DECISION_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $result=json_decode((string)($original['RESULT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        self::requireValid(is_array($decision) && is_array($result)
            && EnrollmentCancellationReservation::traceMatches($this->db,$original,$decision,$result));
        $retained=self::validateReuseRetention($row,$decision,$result,$parts,$consumed);
        $this->transactionRequired();
        return $retained;
    }

    /** Validate only the amounts and original lot hash from verified #2113
     * evidence; caller must attest the trace, current protection and owner.
     * No inference of retention from requested minus authorized.
     */
    public static function validateReuseRetention(array $row,array $decision,array $result,
        array $parts,array $consumed):int
    {
        $requested=self::persistedCents($row['requested_cents']??null);
        $authorized=self::persistedCents($row['authorized_cents']??null);
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        $old=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        $keep=$decision['keep']??null;
        self::requireValid(is_int($keep) && $keep>0 && $keep<=999999999999-$requested
            && ($old['kept_at_origin_cents']??null)===$keep
            && ($decision['mode']??null)==='INTRA_2008'
            && ($decision['economic_action']??null)==='REFUND_PARTIAL'
            && ($decision['refund']??null)===$requested && $authorized===$requested
            && ($decision['hold']??null)===0 && ($decision['paid']??null)===$requested+$keep
            && ($result['reservation_id']??null)===($row['case_id']??null)
            && is_string($row['case_id']??null) && ($result['refund_confirmed']??null)===false
            && $confirmed+$reserved===$requested && $reserved>0);
        $original=[];$sum=0;
        foreach ($parts as $lot=>$part) {
            $cents=$part['cents']??null;
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && is_int($cents) && $cents>0 && $cents<=$reserved-$sum);
            $original[$lot]=$cents;$sum+=$cents;
        }
        self::requireValid($sum===$reserved);
        $sum=0;
        foreach ($consumed as $lot=>$cents) {
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && is_int($cents) && $cents>0 && $cents<=$confirmed-$sum);
            $original[$lot]=($original[$lot]??0)+$cents;$sum+=$cents;
        }
        self::requireValid($sum===$confirmed);
        ksort($original,SORT_STRING);
        self::requireValid(($decision['parts_hash']??null)===hash('sha256',json_encode($original,JSON_THROW_ON_ERROR)));
        return $keep;
    }

    /** V5 split evidence must come from the original locked decision event.
     * Legacy positional selections cannot attest the released per-lot amounts.
     * The caller separately verifies UC028 consumption and live protection.
     */
    private function verifiedReuseSplit(array $row,int $enrollment,?int $version,
        array $parts,array $consumed):array
    {
        $this->transactionRequired();
        if ($version===null) return [];
        $events=$this->query("SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event
            WHERE case_id=? AND action_name='split' ORDER BY version LIMIT 2 FOR UPDATE NOWAIT",
            [$row['case_id']])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($events)===1 && self::persistedCents($events[0]['version'])===$version
            && $version>=2 && $version<=self::persistedCents($row['version'])
            && self::hasAgreementReference($events[0]['reason']));
        $proof=json_decode((string)$events[0]['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        if (($proof['schema']??null)==='FAC044_SPLIT_V2') {
            $scope=self::decodeRetentionEvent($row['case_id'],$events[0]);
            self::requireValid($scope['enrollment_id']===$enrollment);
        }
        $retained=self::validateReuseSplit($row,$enrollment,$proof,$parts,$consumed);
        $this->transactionRequired();
        return $retained;
    }

    /** Reconstruct the authorized slice, never infer retention from a
     * difference alone. Zero-authorized lots remain in the original event.
     */
    public static function validateReuseSplit(array $row,int $enrollment,mixed $proof,
        array $parts,array $consumed):array
    {
        self::requireValid(is_array($proof) && !array_is_list($proof));
        self::splitReplaySelection($proof);
        $requested=self::persistedCents($row['requested_cents']??null);
        $authorized=self::persistedCents($row['authorized_cents']??null);
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        self::requireValid($proof['requested_cents']===$requested
            && $proof['authorized_cents']===$authorized && $authorized===$confirmed+$reserved
            && $proof['retained_cents']===$requested-$authorized && $reserved>0);
        $selected=[];$retained=[];$seen=[];
        foreach ($proof['lots'] as $lot) {
            $uuid=$lot['lot_uuid'];
            self::requireValid($lot['enrollment_id']===$enrollment);
            $seen[$uuid]=true;
            $left=$parts[$uuid]['cents']??0;
            $used=$consumed[$uuid]??0;
            self::requireValid(is_int($left) && $left>=0 && is_int($used) && $used>=0
                && $left+$used===$lot['authorized_cents']);
            if ($left>0) $selected[$uuid]=$left;
            if ($lot['retained_cents']>0) $retained[$uuid]=$lot['retained_cents'];
        }
        self::requireValid(array_diff_key($parts,$seen)===[] && array_diff_key($consumed,$seen)===[]
            && array_sum($selected)===$reserved && array_sum($retained)===$proof['retained_cents']);
        return $retained;
    }

    /** Exact still-held residual of an individual cancellation. Prior returns
     * and retention require separately verified UC028 and #2113 evidence.
     * This pure validator is not authorization; its private caller verifies
     * the durable evidence and current protected amount.
     */
    public static function validateCancellationReuse(array $row,array $lots,int $enrollment,
        int $version,int $released,array $parts,array $display,array $consumed=[],int $retained=0,array $splitRetained=[]):array
    {
        $old=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        $state=$row['state']??null;
        $requested=self::persistedCents($row['requested_cents']??null);
        $authorized=self::persistedCents($row['authorized_cents']??null);
        $confirmed=self::persistedCents($row['confirmed_cents']??null);
        $reserved=self::persistedCents($row['reserved_cents']??null);
        self::requireValid($enrollment>0 && $version>0 && self::persistedCents($row['version']??null)===$version
            && in_array($state,['DECISION_REQUIRED','AUTHORIZED','IN_PROGRESS','PARTIAL'],true)
            && $released>0 && $requested===$released+$confirmed+($splitRetained===[]?0:$retained)
            && $reserved===$released
            && ($state==='DECISION_REQUIRED' ? $authorized===0 && $confirmed===0 : $authorized===$released+$confirmed)
            && ($state==='PARTIAL' ? $confirmed>0 : $confirmed===0)
            && array_sum($consumed)===$confirmed
            && ($old['origin']??null)==='Baixa' && ($old['enrollment_ids']??null)===[$enrollment]
            && $retained>=0 && ($old['kept_at_origin_cents']??0)===($splitRetained===[]?$retained:0)
            && ($splitRetained===[] || ($retained>0 && array_sum($splitRetained)===$retained))
            && ($retained===0 || (in_array($state,['AUTHORIZED','IN_PROGRESS','PARTIAL'],true)
                && $authorized===$released+$confirmed))
            && !isset($old['destination_enrollment_id'])
            && ($display['fiscal_status']??null)==='NOT_REQUIRED'
            && is_string($old['course_code']??null) && $old['course_code']===($display['course_code']??null));
        Policy::project($state,$requested,$authorized,$confirmed,$reserved);
        foreach (['charges','invoices'] as $group) {
            $before=$old[$group]??null;$after=$display[$group]??null;
            self::requireValid(is_array($before)&&array_is_list($before)&&is_array($after)&&array_is_list($after));
            foreach ($before as &$entry) { self::requireValid(is_array($entry));ksort($entry,SORT_STRING); }
            unset($entry);
            foreach ($after as &$entry) { self::requireValid(is_array($entry));ksort($entry,SORT_STRING); }
            unset($entry);
            self::requireValid($before===$after);
        }
        self::requireValid(($old['net_coverage_cents']??null)===($display['net_coverage_cents']??null));
        $expected=[];$actual=[];$total=0;
        foreach ($parts as $lot=>$part) {
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && ($part['enrollment_id']??null)===$enrollment && is_int($part['cents']??null)
                && $part['cents']>0 && $part['cents']<=$released-$total);
            $expected[$lot]=$part['cents'];$total+=$part['cents'];
        }
        self::requireValid($total===$released && $expected!==[]);
        $seen=[];$previous=0;
        foreach ($consumed as $uuid=>$cents) {
            self::requireValid(is_string($uuid) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)===1
                && is_int($cents) && $cents>0 && $cents<=$confirmed-$previous);
            $previous+=$cents;
        }
        foreach ($lots as $lot) {
            $uuid=$lot['lot_uuid']??null;
            $n=self::persistedCents($lot['reserved_cents']??null);
            self::requireValid(self::persistedCents($lot['enrollment_id']??null)===$enrollment
                && is_string($uuid) && !isset($seen[$uuid])
                && ($n>0 ? isset($expected[$uuid]) && $n===$expected[$uuid] : (isset($consumed[$uuid]) || isset($splitRetained[$uuid])) && !isset($expected[$uuid])));
            $seen[$uuid]=true;
            if ($n>0) $actual[$uuid]=$n;
        }
        self::requireValid(array_diff_key($consumed,$seen)===[] && array_diff_key($splitRetained,$seen)===[] && $previous===$confirmed);
        ksort($expected,SORT_STRING);ksort($actual,SORT_STRING);
        self::requireValid($expected===$actual);
        return $actual;
    }

    public static function hasAgreementReference(string $reason): bool
    {
        $parts=explode(' · Justificació: ',$reason,2);
        return count($parts)===2 && str_starts_with($parts[0],'Acord acreditat: ')
            && trim(substr($parts[0],strlen('Acord acreditat: ')))!=='' && trim($parts[1])!=='';
    }

    public static function validCourseCancellationDisplay(array $display): bool
    {
        $date=$display['cancellation_date']??null;
        return is_string($date) && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$date,$m)===1
            && checkdate((int)$m[2],(int)$m[3],(int)$m[1])
            && is_string($display['cancelled_edition']??null) && trim($display['cancelled_edition'])!==''
            && mb_strlen($display['cancelled_edition'])<=160
            && is_string($display['reason']??null) && trim($display['reason'])!==''
            && in_array($display['fiscal_status']??null,['PENDING_REVIEW','NOT_REQUIRED'],true);
    }

    /** true = reserve for review, false = authorized, null = no refund case. */
    public static function cancellationDecision(string $choice,int $released,int $requested): ?bool
    {
        self::requireValid($released>=0 && $requested>=0 && $requested<=$released);
        return match (true) {
            $choice==='NO_PAYMENT' && $released===0,
            $choice==='KEEP' && $requested===0 => null,
            $choice==='REVIEW' && $released>0 && $requested===0 => true,
            $choice==='REFUND_TOTAL' && $released>0 && $requested===$released,
            $choice==='REFUND_PARTIAL' && $requested>0 && $requested<$released => false,
            default=>throw new \DomainException('Invalid cancellation decision'),
        };
    }

    /** Private receiver for an independently verified excess/duplicate request.
     * The owner re-reads the same canonical request from its durable source
     * under FLOW, supplies #2179 receipt/protection evidence and owns both DEV
     * sessions/transactions. Neither the browser nor FAC044 infers an excess
     * or duplicate. All such requests begin pending a financial decision.
     * On any exception the owner must roll back the entire SIF transaction.
     */
    public function reserveApprovedDirectRequest(PDO $web,int $enrollment,string $payment,
        string $actor,string $name,\Closure $readApproved,\Closure $protection,
        \Closure $receiptApproval):string
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development'
            && getenv('SIF_PENDING_REFUNDS_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            && $web->inTransaction() && $enrollment>0 && $enrollment<=2147483647
            && in_array($this->db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            && in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$payment)===1
            && trim($actor)!=='' && trim($name)!=='');
        $owner=PendingRefundRegistration::devSessionIdentity($this->db,$web);
        $evidence=$this->receiptCommercialEvidence($web,$protection,$receiptApproval);
        $checkpoint=function() use($web,$owner):void {
            $this->transactionRequired();
            self::requireValid($web->inTransaction());
            PendingRefundRegistration::assertDevSessionIdentity($this->db,$web,$owner);
        };
        (new Locks())->lockInscription($this->db,$enrollment);
        $checkpoint();
        try {
            $approved=$readApproved($this->db,$web,$enrollment,$payment,$actor);
        } finally {
            $checkpoint();
        }
        self::requireValid(is_array($approved));
        $request=PendingRefundDirectRequest::normalize($approved,$enrollment,$payment,$actor);
        $reader=new TransitionalEnrollmentFundSnapshot();
        $snapshot=function(PDO $db,int $id) use($reader,$evidence,$request,$enrollment,$payment,$checkpoint):array {
            self::requireValid($id===$enrollment);
            try {
                $source=$reader->read($db,$id,$evidence);
                $inventory=$request['evidence']['kind']==='DUPLICATE'?$reader->inspectInvoiceReceipts($db,$id):[];
                PendingRefundDirectRequest::assertSources($request,$source,$inventory);
                // Review any prior case on this receipt, including closed
                // cases or a different original lot of the same CHARGE.
                // This executes only for a new origin, not for exact replay.
                $rows=(new EnrollmentFundMovementRepository(new UuidGenerator()))
                    ->findExternalAllocationsForPayment($db,$payment,true);
                $roots=PendingRefundDirectRequest::originalLotIds($request,$rows);
                $marks=implode(',',array_fill(0,count($roots),'?'));
                $existing=$this->query("SELECT case_id FROM pending_refund_lot
                    WHERE enrollment_id=? AND lot_uuid IN ($marks) LIMIT 1 FOR UPDATE",
                    array_merge([$enrollment],$roots))->fetchColumn();
                if ($existing!==false) {
                    // Do not leak an existing case identifier from a receipt
                    // lookup; the contextual view enforces its own case ACL.
                    throw new \DomainException('Existing FAC044 receipt case requires review');
                }
                return $source;
            } finally {
                $checkpoint();
            }
        };
        // Same immutable origin irrespective of how #2006 invoked it
        // (contextual consultation or verified payment request).
        $id=$this->reserveInternal($request['case_id'],$request['origin_key'],$actor,$name,
            $request['display'],$request['lots'],$request['grants'],true,$snapshot,null,$request['evidence']);
        $checkpoint();
        return $id;
    }

    /** Entry point for direct confirmed charges. Only the commercial evidence comes from the producer. */
    public function reserveDirect(string $id,string $originKey,string $actor,string $name,
        array $display,array $lots,array $grants,bool $decision,callable $commercialEvidence): string
    {
        $reader=new TransitionalEnrollmentFundSnapshot();
        return $this->reserve($id,$originKey,$actor,$name,$display,$lots,$grants,$decision,
            static fn(PDO $db,int $enrollment): array=>$reader->read($db,$enrollment,$commercialEvidence));
    }

    /**
     * Trusted producer only (#2006/#2007/#2008). No HTTP creation from a browser.
     * snapshot re-reads reconciled owner, UC090 exclusions, funds and locked provenance
     * per enrollment, before subtracting this queue. Never accept a browser balance.
     */
    public function reserve(string $id, string $originKey, string $actor, string $name,
        array $display, array $lots, array $grants, bool $decision, callable $snapshot, ?int $fiscalEnrollment=null): string
    {
        return $this->reserveInternal($id,$originKey,$actor,$name,$display,$lots,$grants,$decision,$snapshot,$fiscalEnrollment,null);
    }

    private function reserveInternal(string $id,string $originKey,string $actor,string $name,
        array $display,array $lots,array $grants,bool $decision,callable $snapshot,?int $fiscalEnrollment,?array $directEvidence):string
    {
        $this->transactionRequired();
        self::requireValid(str_starts_with($originKey,'DIRECT_REFUND:')===($directEvidence!==null));
        $fiscalOnly=$fiscalEnrollment!==null;
        self::requireValid($originKey !== '' && $actor !== '' && trim($name) !== '' && $grants !== []
            && ($fiscalOnly ? ($fiscalEnrollment>0 && $lots===[] && $decision
                && ($display['origin']??null)==='Anul·lació de curs'
                && ($display['fiscal_status']??null)==='PENDING_REVIEW' && !empty($display['invoices']))
                : $lots!==[]));
        if (($display['origin']??null)==='Anul·lació de curs') {
            self::requireValid($decision && self::validCourseCancellationDisplay($display));
        }
        foreach (['reference','student','dni','course','course_code','origin'] as $k) {
            self::requireValid(is_string($display[$k] ?? null) && trim($display[$k]) !== '');
        }
        foreach (['invoices','charges'] as $k) self::requireValid(is_array($display[$k] ?? null) && array_is_list($display[$k]));
        foreach (['session_label','requester','reason','notes','payer','beneficiary'] as $field) {
            if (isset($display[$field])) self::requireValid(is_string($display[$field]) && mb_strlen($display[$field])<=($field==='notes'?1500:1000));
        }
        if (isset($display['destination_enrollment_id'])) self::requireValid(is_int($display['destination_enrollment_id'])
            && $display['destination_enrollment_id']>0);
        if (isset($display['kept_at_origin_cents'])) self::requireValid(is_int($display['kept_at_origin_cents'])
            && $display['kept_at_origin_cents']>=0 && $display['kept_at_origin_cents']<=999999999999);
        if (isset($display['net_coverage_cents'])) self::requireValid(is_int($display['net_coverage_cents']));
        $display = array_intersect_key($display, array_flip(['reference','student','dni','course','course_code','origin','invoices','charges','session_label','requester','reason','notes','payer','beneficiary','net_coverage_cents','kept_at_origin_cents','destination_enrollment_id','cancelled_edition','cancellation_date','fiscal_status']));
        foreach (['charges'=>['reference','owner','method','cents','date'],'invoices'=>['number','type','related','cents']] as $group=>$keys) {
            foreach ($display[$group] as $idx=>$row) {
                self::requireValid(is_array($row) && is_int($row['cents']??null));
                foreach ($keys as $field) {
                    if ($field!=='cents' && $field!=='related' && $field!=='date') self::requireValid(is_string($row[$field]??null));
                }
                $display[$group][$idx]=array_intersect_key($row,array_flip($keys));
            }
        }
        $byEnrollment = [];
        $amount = 0;
        ksort($lots);
        foreach ($lots as $lot => $part) {
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $lot) === 1
                && is_int($part['enrollment_id']) && $part['enrollment_id']>0 && is_int($part['cents']) && $part['cents']>0);
            $byEnrollment[$part['enrollment_id']][$lot] = $part['cents'];
            $amount += $part['cents'];
        }
        if ($fiscalOnly) $byEnrollment[$fiscalEnrollment]=[];
        $display['enrollment_ids']=array_keys($byEnrollment);
        $state = $fiscalOnly ? 'FISCAL_REVIEW' : ($decision ? 'DECISION_REQUIRED' : 'AUTHORIZED');
        $authorized = $decision ? 0 : $amount;
        Policy::totals([['case_id'=>$id,'state'=>$state,'requested_cents'=>$amount,
            'authorized_cents'=>$authorized,'confirmed_cents'=>0,'reserved_cents'=>$amount]]);
        if (!$fiscalOnly && !class_exists(Availability::class)) throw new \LogicException('Missing #2182 availability policy');
        $key = hash('sha256', $originKey, true);
        $input=[$actor,$display,$lots,$decision];
        // Preserve the historical hashes for all existing owner producers.
        if ($directEvidence!==null) $input[]=[$directEvidence,$grants];
        $hash=hash('sha256',json_encode($input,JSON_THROW_ON_ERROR),true);
        ksort($byEnrollment, SORT_NUMERIC);
        foreach (array_keys($byEnrollment) as $enrollment) (new Locks())->lockInscription($this->db, $enrollment);
        // The lower-level legacy producer must not bypass an existing
        // mass association by creating a new physical case for the alias.
        if (str_starts_with($originKey,'ANUL_CURS:')) {
            self::requireValid(count($byEnrollment)===1);
            self::requireValid($this->linkedCancellation((int)array_key_first($byEnrollment),$originKey)===null);
        }
        $old = $this->query('SELECT case_id,input_hash FROM pending_refund_case WHERE origin_key=? FOR UPDATE', [$key])->fetch(PDO::FETCH_ASSOC);
        if ($old) {
            if ($directEvidence!==null && !hash_equals($old['input_hash'],$hash)) {
                throw new \DomainException('Existing FAC044 direct request requires review');
            }
            self::requireValid(hash_equals($old['input_hash'], $hash));
            if ($directEvidence!==null) {
                // An authenticated request from another entry does not
                // restore a subsequently revoked live FAC044 grant.
                self::requireValid($this->query('SELECT actor_id FROM pending_refund_access
                    WHERE case_id=? AND actor_id=? AND can_manage=1 FOR UPDATE',
                    [$old['case_id'],$actor])->fetchColumn()===$actor);
            }
            return $old['case_id'];
        }
        // New monetary holds must not be based on a WEB projection still
        // awaiting ACK. An identical committed reservation replay above is
        // read-only and must remain recoverable even during that interval.
        if (!$fiscalOnly) {
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,array_keys($byEnrollment));
        }
        foreach ($byEnrollment as $enrollment => $parts) {
            if (!$fiscalOnly) $this->assertAvailableDebit($enrollment,$parts,$snapshot);
        }
        self::requireValid($this->db->inTransaction());
        $this->query('INSERT INTO pending_refund_case
            (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,reserved_cents)
            VALUES (?,?,?,?,?,?,?,?)', [$id,$key,$hash,json_encode($display,JSON_THROW_ON_ERROR),$state,$amount,$authorized,$amount]);
        foreach ($lots as $lot=>$p) {
            $this->query('INSERT INTO pending_refund_lot(case_id,enrollment_id,lot_uuid,reserved_cents) VALUES(?,?,?,?)',
                [$id,$p['enrollment_id'],$lot,$p['cents']]);
        }
        foreach ($grants as $grant) {
            self::requireValid(is_string($grant['actor_id']) && trim($grant['actor_id']) !== '');
            $this->query('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,?,?)',
                [$id,$grant['actor_id'],(int)($grant['manage']===true),(int)($grant['decide']===true)]);
        }
        $this->event($id,1,$actor,$name,$fiscalOnly?'fiscal_review':($decision?'decision':'authorized'),
            $directEvidence!==null?$display['reason']:'',$directEvidence??[]);
        return $id;
    }

    private function event(string $id,int $version,string $actor,string $name,string $action,string $reason,array $allocation=[]): void
    {
        $this->query('INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json)
            VALUES(?,?,?,?,?,?,?)',[$id,$version,$actor,$name,$action,$reason,$allocation===[]?null:json_encode($allocation,JSON_THROW_ON_ERROR)]);
        $paid=in_array($action,['PARTIAL','COMPLETED'],true);
        if ($action==='incident' || $paid) {
            $targets=$paid?self::MANAGEMENT_TARGETS:self::INCIDENT_TARGETS;
            $prefix=$paid?'REFUND_MANAGEMENT_':'REFUND_INCIDENT_';
            // The sender must re-read the event and check current grants. Do not copy
            // the subject, reason, student or operator into a transport payload.
            $outbox = new NotificationOutboxRepository(new UuidGenerator());
            foreach ($targets as $target=>$address) {
                $outbox->enqueue($this->db,[
                    'template_code'=>$prefix.($target==='intranet'?'INTRA':'EMAIL'),
                    'template_version'=>'FAC044-v1',
                    'correlation_id'=>$id,
                    'recipient_type'=>'REFUND_OPERATOR',
                    'recipient_hash'=>hash('sha256',$address),
                    'idempotency_key'=>hash('sha256',"FAC044|$id|$version|$target"),
                    'payload'=>['case_id'=>$id,'version'=>$version,'target'=>$target],
                ]);
            }
        }
    }

    public const MANAGEMENT_TARGETS = [
        'resguard'=>'resguard.gestio@formacio.prisma.cat',
        'intranet'=>'FAC044_AUTHORIZED_OPERATORS',
    ];

    public const INCIDENT_TARGETS = [
        'secretaria'=>'secretaria@prisma.cat',
        'gestio'=>'gestio@prisma.cat',
        'suport'=>'suport.informatic@prisma.cat',
        'intranet'=>'FAC044_AUTHORIZED_OPERATORS',
    ];

    public static function next(string $state,string $action,int $confirmed): string
    {
        return match (true) {
            $state==='AUTHORIZED' && $action==='start' => 'IN_PROGRESS',
            in_array($state,['AUTHORIZED','IN_PROGRESS','PARTIAL'],true) && $action==='incident' => 'REVIEW',
            $state==='REVIEW' && $action==='resolve' => $confirmed > 0 ? 'PARTIAL' : 'IN_PROGRESS',
            $state==='DECISION_REQUIRED' && $confirmed===0 && in_array($action,['change_pending'],true) => 'DECISION_REQUIRED',
            $state==='DECISION_REQUIRED' && $confirmed===0 && $action==='retain' => 'CANCELLED',
            $state==='DECISION_REQUIRED' && $confirmed===0 && $action==='split' => 'AUTHORIZED',
            $state==='DECISION_REQUIRED' && in_array($action,['authorize','authorize_partial'],true) => $confirmed>0?'PARTIAL':'AUTHORIZED',
            $action==='note' && in_array($state,['AUTHORIZED','IN_PROGRESS','PARTIAL','DECISION_REQUIRED','FISCAL_REVIEW'],true) => $state,
            default => throw new \DomainException('Invalid transition'),
        };
    }

    /** One explicit allocation per locked lot, ordered by immutable UUID. Never guess a FIFO split. */
    public static function splitPlan(array $reserved,array $selected): array
    {
        self::requireValid(array_is_list($selected) && count($reserved)===count($selected) && count($selected)<=100);
        foreach (array_values($reserved) as $i=>$cap) {
            self::requireValid(is_int($cap) && is_int($selected[$i]) && $selected[$i]>=0 && $selected[$i]<=$cap);
        }
        $total=array_sum($selected);
        self::requireValid($total>0 && $total<array_sum($reserved));
        return ['authorized'=>$total,'retained'=>array_sum($reserved)-$total];
    }

    /** Return the already locked scope, in the same canonical FLOW order. */
    private function lockEnrollments(string $id): array
    {
        $ids=$this->query('SELECT DISTINCT enrollment_id FROM pending_refund_lot WHERE case_id=? ORDER BY enrollment_id',
            [$id])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid($ids!==[]);
        $ids=array_map('intval',$ids);
        foreach ($ids as $enrollment) (new Locks())->lockInscription($this->db,$enrollment);
        return $ids;
    }

    /** FAC044 only: reduce an exact row of its own reservation. Both economic
     * decisions and UC028 settlement use this CAS; no release/re-reserve gap.
     * The owner must roll back the entire transaction on any failure.
     */
    private function reduceOwnLot(string $id,int $enrollment,string $lot,int $before,int $after): void
    {
        $this->transactionRequired();
        self::requireValid($enrollment>0 && $after>=0 && $after<=$before);
        // MySQL reports zero changed rows for an unchanged amount. Do not
        // manufacture an update; the caller checks all rows after the write.
        if ($before===$after) return;
        $changed=$this->query('UPDATE pending_refund_lot SET reserved_cents=?
            WHERE case_id=? AND enrollment_id=? AND lot_uuid=? AND reserved_cents=?',
            [$after,$id,$enrollment,$lot,$before]);
        self::requireValid($changed->rowCount()===1);
    }

    /** Existing split event: seal exact before/authorized/retained amounts
     * per immutable lot. Keep the positional selection for historical replay.
     * The caller owns FLOW, ACL, agreement and the original transaction.
     */
    public static function splitDecisionEvidence(array $locked,array $selected,int $requested):array
    {
        self::requireValid(array_is_list($locked) && array_is_list($selected)
            && count($locked)===count($selected) && count($locked)>0 && count($locked)<=100
            && $requested>0 && $requested<=999999999999);
        $rows=[];$caps=[];$sum=0;$previous='';
        foreach ($locked as $i=>$lot) {
            $id=self::persistedCents($lot['enrollment_id']??null);
            $uuid=$lot['lot_uuid']??null;
            $before=self::persistedCents($lot['reserved_cents']??null);
            self::requireValid($id>0 && is_string($uuid)
                && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)===1
                && strcmp($previous,$uuid)<0 && $before>0 && $before<=$requested-$sum
                && is_int($selected[$i]) && $selected[$i]>=0 && $selected[$i]<=$before);
            $previous=$uuid;$sum+=$before;$caps[]=$before;
            $rows[]=['enrollment_id'=>$id,'lot_uuid'=>$uuid,'before_cents'=>$before,
                'authorized_cents'=>$selected[$i],'retained_cents'=>$before-$selected[$i]];
        }
        self::requireValid($sum===$requested);
        $plan=self::splitPlan($caps,$selected);
        return ['schema'=>'FAC044_SPLIT_V1','selected'=>$selected,'requested_cents'=>$requested,
            'authorized_cents'=>$plan['authorized'],'retained_cents'=>$plan['retained'],'lots'=>$rows];
    }

    /** Old events remain replayable, but do not prove the released lot split. */
    public static function splitReplaySelection(mixed $allocation):array
    {
        self::requireValid(is_array($allocation));
        if (array_is_list($allocation)) return $allocation;
        $sealed=($allocation['schema']??null)==='FAC044_SPLIT_V2';
        if ($sealed) {
            self::requireValid(is_string($allocation['retention_scope_hash']??null)
                && preg_match('/^[a-f0-9]{64}$/D',$allocation['retention_scope_hash'])===1);
            unset($allocation['retention_scope_hash']);
            $allocation['schema']='FAC044_SPLIT_V1';
        }
        self::requireValid(($allocation['schema']??null)==='FAC044_SPLIT_V1'
            && is_array($allocation['lots']??null) && array_is_list($allocation['lots'])
            && is_array($allocation['selected']??null)
            && is_int($allocation['requested_cents']??null));
        $locked=[];
        foreach ($allocation['lots'] as $lot) {
            self::requireValid(is_array($lot));
            $locked[]=['enrollment_id'=>$lot['enrollment_id']??null,'lot_uuid'=>$lot['lot_uuid']??null,
                'reserved_cents'=>$lot['before_cents']??null];
        }
        $canonical=self::splitDecisionEvidence($locked,$allocation['selected'],$allocation['requested_cents']);
        // JSON object keys may be reordered by MySQL. Check values and types,
        // including every lot, without depending on JSON object key order.
        self::requireValid(count($allocation)===count($canonical)
            && ($allocation['authorized_cents']??null)===$canonical['authorized_cents']
            && ($allocation['retained_cents']??null)===$canonical['retained_cents']
            && count($allocation['lots'])===count($canonical['lots']));
        foreach ($canonical['lots'] as $i=>$row) {
            $actual=$allocation['lots'][$i];
            self::requireValid(count($actual)===count($row));
            foreach ($row as $k=>$v) self::requireValid(($actual[$k]??null)===$v);
        }
        return $canonical['selected'];
    }

    /** Existing HTTP/legacy entry: no independent protection provider.
     * Exact committed replays remain available, new reserve releases fail closed.
     */
    public function transition(string $actor,string $name,string $id,int $version,string $action,string $reason,array $selected=[]): void
    {
        $this->transitionInternal($actor,$name,$id,$version,$action,$reason,$selected,null);
    }

    /** Private server-owner entry, not an HTTP action. Protection must be
     * independently persisted, current and visible to every funds consumer.
     * It must bind the exact decision scope and agreement; never construct
     * the provider from the operator's submitted text or proposed amount.
     * Caller owns CURS/all-channel fence, WEB and SIF transactions, and must
     * roll back on every exception. No payment, fiscal or protection writer.
     */
    public function transitionWithProtectedRetention(PDO $web,string $actor,string $name,string $id,
        int $version,string $action,string $reason,array $selected,\Closure $protection,\Closure $receiptApproval):void
    {
        $this->transactionRequired();
        self::requireValid(in_array($action,['retain','split'],true));
        // Reuse #2179's physical preflight BEFORE the first FAC044/FLOW read.
        // Unsafe context is not a missing-proof REVIEW.
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        $guard=function(array $scope,array $before,array $after) use($web,$protection,$receiptApproval):void {
            $evidence=$this->receiptCommercialEvidence($web,
                static function(PDO $sif,PDO $legacy,array $source) use($protection,$scope):array {
                    $proof=$protection($sif,$legacy,$source);
                    return self::assertRetentionProof($scope,$source,$proof);
                },$receiptApproval);
            $held=$this->reservations($scope['enrollment_id']);ksort($held,SORT_STRING);
            self::requireValid($held===$before);
            $snapshot=(new TransitionalEnrollmentFundSnapshot())->read($this->db,$scope['enrollment_id'],$evidence);
            self::assertProtectedRetention($snapshot,$before,$after);
            if (!$web->inTransaction()) throw new \LogicException('Retention WEB transaction lost');
            $this->transactionRequired();
        };
        try {
            $this->transitionInternal($actor,$name,$id,$version,$action,$reason,$selected,$guard);
        } finally {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        }
    }

    /** Extra decision binding; the shared commercial adapter still validates
     * the authoritative WEB identity, approved flag, state and protected amount.
     */
    public static function assertRetentionProof(array $scope,array $source,mixed $proof):array
    {
        self::requireValid(is_array($proof) && ($proof['basis']??null)==='VERIFIED_RETENTION_DECISION'
            && ($proof['approved']??null)===true
            && is_string($scope['agreement_ref']??null) && is_string($scope['scope_hash']??null)
            && ($proof['evidence_ref']??null)===$scope['agreement_ref']
            && ($proof['retention_scope_hash']??null)===$scope['scope_hash']
            && ($source['enrollment_id']??null)===$scope['enrollment_id']
            && in_array($source['state']??null,['X','C'],true));
        return $proof;
    }

    /** Bounded first slice: all funds of a cancelled individual enrollment
     * are held by this case. Prospective protected money and remaining hold
     * must exhaust the reconciled ledger. No foreign holds, free remainder,
     * inferred ownership, or partial ledger provenance accepted.
     */
    public static function assertProtectedRetention(array $snapshot,array $before,array $after):void
    {
        self::requireValid($before!==[] && array_diff_key($after,$before)===[] && array_diff_key($before,$after)===[]);
        $total=0;$remaining=0;
        foreach ($before as $lot=>$n) {
            $target=$after[$lot]??0;
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && is_int($n) && $n>0 && $n<=999999999999-$total
                && is_int($target) && $target>=0 && $target<=$n);
            $total+=$n;$remaining+=$target;
        }
        $release=$total-$remaining;
        $gross=$snapshot['eligible_lots']??null;
        self::requireValid($release>0 && is_array($gross)
            && ($snapshot['ledger_cents']??null)===$total
            && ($snapshot['web_cents']??null)===$total
            && ($snapshot['protected_cents']??null)===$release
            && ($snapshot['receipts_verified']??null)===true && ($snapshot['owner_verified']??null)===true);
        ksort($gross,SORT_STRING);ksort($before,SORT_STRING);
        self::requireValid($gross===$before);
        // Existing shared availability policy evaluates the proposed final
        // hold, not the temporarily overlapping pre-release hold/protection.
        $remainingLots=array_filter($after,static fn(int $n):bool=>$n>0);
        $view=self::availabilityForLots($snapshot,$remainingLots);
        self::requireValid($view['status']==='CALCULATED' && $view['reserved_cents']===$remaining
            && $view['protected_cents']===$release && $view['available_cents']===0);
    }

    /** Exact scope of the original decision, for independent proof readers. */
    public static function retentionScope(string $id,int $version,string $actor,string $action,string $reason,
        int $enrollment,array $before,array $after):array
    {
        self::requireValid(preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id)===1
            && $version>0 && trim($actor)!=='' && $enrollment>0 && in_array($action,['retain','split'],true)
            && self::hasAgreementReference($reason));
        $agreement=explode(' · Justificació: ',$reason,2);
        $reference=trim(substr($agreement[0],strlen('Acord acreditat: ')));
        self::requireValid(strlen($reference)<=160);
        ksort($before,SORT_STRING);ksort($after,SORT_STRING);
        $scope=['case_id'=>$id,'version'=>$version,'actor_id'=>$actor,'action'=>$action,
            'enrollment_id'=>$enrollment,'agreement_ref'=>$reference,'reason_hash'=>hash('sha256',$reason),
            'before'=>$before,'after'=>$after];
        return $scope+['scope_hash'=>hash('sha256',json_encode($scope,JSON_THROW_ON_ERROR))];
    }

    /** Evidence anchor, not an independent approval record. Seal only after
     * the private guard has successfully verified the original protection.
     */
    public static function sealRetentionAllocation(array $scope,array $allocation):array
    {
        $before=$scope['before'];$after=$scope['after'];
        if ($scope['action']==='split') {
            self::splitReplaySelection($allocation);
            self::requireValid(($allocation['schema']??null)==='FAC044_SPLIT_V1');
            $allocation['schema']='FAC044_SPLIT_V2';
        } else {
            self::requireValid($scope['action']==='retain' && $allocation===[]
                && array_sum($after)===0);
            $allocation=['schema'=>'FAC044_RETAIN_V1','requested_cents'=>array_sum($before),
                'lots'=>[]];
            foreach ($before as $lot=>$n) {
                $allocation['lots'][]=['enrollment_id'=>$scope['enrollment_id'],'lot_uuid'=>$lot,
                    'before_cents'=>$n,'authorized_cents'=>0,'retained_cents'=>$n];
            }
        }
        $allocation['retention_scope_hash']=$scope['scope_hash'];
        // Verify the exact allocation also matches the independently
        // checked scope, not merely the total being released.
        $reconstructed=self::retentionEventMaps($allocation,$scope['action']);
        self::requireValid($reconstructed['before']===$before && $reconstructed['after']===$after
            && $reconstructed['enrollment_id']===$scope['enrollment_id']);
        return $allocation;
    }

    private static function retentionEventMaps(array $allocation,string $action):array
    {
        self::requireValid(in_array($action,['retain','split'],true)
            && ($allocation['schema']??null)===($action==='split'?'FAC044_SPLIT_V2':'FAC044_RETAIN_V1')
            && is_string($allocation['retention_scope_hash']??null)
            && preg_match('/^[a-f0-9]{64}$/D',$allocation['retention_scope_hash'])===1
            && is_array($allocation['lots']??null) && array_is_list($allocation['lots'])
            && count($allocation['lots'])>0 && count($allocation['lots'])<=100
            && is_int($allocation['requested_cents']??null));
        if ($action==='split') self::splitReplaySelection($allocation);
        else self::requireValid(count($allocation)===4);
        $before=[];$after=[];$sum=0;$enrollment=null;$prev='';
        foreach ($allocation['lots'] as $row) {
            self::requireValid(is_array($row) && count($row)===5);
            $lot=$row['lot_uuid']??null;$id=$row['enrollment_id']??null;
            $n=$row['before_cents']??null;$target=$row['authorized_cents']??null;
            self::requireValid(is_int($id) && $id>0 && ($enrollment===null||$enrollment===$id)
                && is_string($lot) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$lot)===1
                && strcmp($prev,$lot)<0 && is_int($n) && $n>0 && $n<=999999999999-$sum
                && is_int($target) && $target>=0 && $target<=$n
                && ($row['retained_cents']??null)===$n-$target
                && ($action!=='retain'||$target===0));
            $enrollment=$id;$prev=$lot;$sum+=$n;$before[$lot]=$n;$after[$lot]=$target;
        }
        self::requireValid($sum===$allocation['requested_cents'] && array_sum($after)<$sum);
        return ['enrollment_id'=>$enrollment,'before'=>$before,'after'=>$after];
    }

    /** Decode a committed event's original protection scope. Historical V1
     * splits and empty retain allocations lack this anchor and remain REVIEW
     * for the new reader; their exact action replays remain supported.
     * Never treat the returned scope as current consent or protection.
     */
    public static function decodeRetentionEvent(string $caseId,array $event):array
    {
        $version=self::persistedCents($event['version']??null);
        $action=$event['action_name']??null;$actor=$event['actor_id']??null;$reason=$event['reason']??null;
        self::requireValid($version>=2 && $version<=4294967295 && is_string($action)
            && is_string($actor) && is_string($reason) && is_string($event['allocation_json']??null));
        $allocation=json_decode($event['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        self::requireValid(is_array($allocation));
        $maps=self::retentionEventMaps($allocation,$action);
        if ($action==='split') {
            // transition stores a deterministic suffix, but the original
            // approval is bound to the exact reason before that suffix.
            $suffix=' · Retorn: '.RefundRegistrationSourceResolver::amount($allocation['authorized_cents']).' EUR'
                .' · Conservat: '.RefundRegistrationSourceResolver::amount($allocation['retained_cents']).' EUR';
            self::requireValid(str_ends_with($reason,$suffix));
            $reason=substr($reason,0,-strlen($suffix));
        }
        $scope=self::retentionScope($caseId,$version-1,$actor,$action,$reason,
            $maps['enrollment_id'],$maps['before'],$maps['after']);
        self::requireValid(hash_equals($scope['scope_hash'],$allocation['retention_scope_hash']));
        return $scope+['event_version'=>$version,'retained_cents'=>array_sum($maps['before'])-array_sum($maps['after'])];
    }

    /** Private read for a future independent protection provider. The
     * original event is re-read under FLOW in the owning DEV transaction.
     * This is only an immutable anchor; caller must independently verify
     * ongoing validity, revocation, ownership and current obligation.
     */
    public function readCommittedRetentionScope(PDO $web,string $caseId,int $eventVersion,int $enrollment):array
    {
        $this->transactionRequired();
        self::requireValid(getenv('SIF_ENV')==='development' && $eventVersion>=2 && $enrollment>0);
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        try {
            // Caller owns the same physical CURS/WEB/SIF order as the funds reader.
            $ids=$this->lockEnrollments($caseId);
            self::requireValid($ids===[$enrollment]);
            $row=$this->query('SELECT version,display_json,requested_cents,authorized_cents FROM pending_refund_case WHERE case_id=? FOR UPDATE',
                [$caseId])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($row!==false && self::persistedCents($row['version'])>=$eventVersion);
            $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
            self::requireValid(in_array($display['origin']??null,['Baixa','Anul·lació de curs'],true));
            $events=$this->query("SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event
                WHERE case_id=? AND action_name IN ('retain','split') ORDER BY version LIMIT 2 FOR UPDATE NOWAIT",
                [$caseId])->fetchAll(PDO::FETCH_ASSOC);
            self::requireValid(count($events)===1 && self::persistedCents($events[0]['version'])===$eventVersion);
            $scope=self::decodeRetentionEvent($caseId,$events[0]);
            self::requireValid($scope['enrollment_id']===$enrollment
                && array_sum($scope['before'])===self::persistedCents($row['requested_cents'])
                && array_sum($scope['after'])===self::persistedCents($row['authorized_cents']));
            return $scope;
        } finally {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        }
    }

    private function transitionInternal(string $actor,string $name,string $id,int $version,string $action,
        string $reason,array $selected,?\Closure $retentionGuard):void
    {
        $this->transactionRequired();
        $reason = trim($reason);
        self::requireValid(isset(self::EVENTS[$action]) && $version>0 && trim($name)!==''
            && mb_strlen($reason)<=1000 && ($action==='start'||$reason!==''));
        $decision=in_array($action,['retain','authorize','authorize_partial','split','change_pending'],true);
        $lockedIds=($decision||$action==='resolve')?$this->lockEnrollments($id):[];
        $r = $this->query('SELECT c.*,a.can_manage,a.can_decide FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? FOR UPDATE',
            [$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid(in_array($action,['split','authorize_partial'],true) || $selected===[]);
        if ($action==='authorize_partial') {
            self::requireValid(array_is_list($selected) && count($selected)<=100);
            foreach ($selected as $v) self::requireValid(is_int($v) && $v>=0 && $v<=999999999999);
        }
        $agreementReason=$reason;
        if ($action==='split') {
            self::requireValid(array_is_list($selected) && count($selected)<=100 && mb_strlen($reason)<=850);
            foreach ($selected as $v) self::requireValid(is_int($v) && $v>=0 && $v<=999999999999);
            $reason.=' · Retorn: '.RefundRegistrationSourceResolver::amount(array_sum($selected)).' EUR'
                .' · Conservat: '.RefundRegistrationSourceResolver::amount(max(0,(int)($r['requested_cents']??0)-array_sum($selected))).' EUR';
        }
        self::requireValid($r && (int)$r[$decision?'can_decide':'can_manage']===1);
        if ((int)$r['version']!==$version) {
            $prior = $this->query('SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event WHERE case_id=? AND version=?',
                [$id,$version+1])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($prior && $prior['actor_id']===$actor && $prior['action_name']===$action && $prior['reason']===$reason
                && ($action!=='authorize_partial' || Policy::partialAuthorizationSelection(json_decode($prior['allocation_json'],true,16,JSON_THROW_ON_ERROR))===$selected)
                && ($action!=='split' || self::splitReplaySelection(json_decode($prior['allocation_json'],true,16,JSON_THROW_ON_ERROR))===$selected));
            if (in_array($action,['retain','split'],true) && is_string($prior['allocation_json'])) {
                $allocation=json_decode($prior['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                if (in_array($allocation['schema']??null,['FAC044_RETAIN_V1','FAC044_SPLIT_V2'],true)) {
                    self::decodeRetentionEvent($id,$prior);
                }
            }
            return;
        }
        $display=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
        $courseCancellation=($display['origin']??null)==='Anul·lació de curs';
        $changePending=($display['resolution']??null)==='CHANGE_PENDING';
        if ($action==='change_pending') {
            self::requireValid($courseCancellation && $r['state']==='DECISION_REQUIRED' && !$changePending);
        }
        // While a change is pending, no competing disposition or release is allowed.
        // Reopening also requires operator verification in the normal change circuit;
        // until a verified executor is integrated, do not expose reopening via HTTP.
        if ($changePending) self::requireValid($action==='note');
        if (($courseCancellation || ($display['origin']??null)==='Baixa') && in_array($action,['retain','split'],true)) {
            self::requireValid(self::hasAgreementReference($agreementReason));
        }
        if ($courseCancellation && $decision) {
            $display['resolution']=match($action) {
                'change_pending'=>'CHANGE_PENDING','retain'=>'RETAINED','split'=>'PARTIAL_REFUND_AUTHORIZED',
                'authorize'=>'REFUND_AUTHORIZED','authorize_partial'=>'PARTIAL_REFUND_AUTHORIZED',default=>'DECISION_PENDING',
            };
        }
        $confirmed = (int)$r['confirmed_cents'];
        $reserved = (int)$r['reserved_cents'];
        $amount = (int)$r['requested_cents'];
        $authorized = (int)$r['authorized_cents'];
        Policy::project($r['state'],$amount,$authorized,$confirmed,$reserved);
        $state = self::next($r['state'],$action,$confirmed);
        if ($action==='resolve') {
            $last = $this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=?',[$id,$version])->fetchColumn();
            self::requireValid($last==='incident');
            if ($reserved>$authorized-$confirmed) {
                // A legacy REVIEW may contain a hold with no exact approved
                // allocation. Do not turn that hold into a payable case.
                $held=[];
                foreach ($this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
                    WHERE case_id=? ORDER BY lot_uuid FOR UPDATE',[$id]) as $lot) {
                    $held[(int)$lot['enrollment_id']][$lot['lot_uuid']]=(int)$lot['reserved_cents'];
                }
                self::authorizedCaps($this->db,$r,$held);
            }
        }
        $expectedLots=null;
        $eventAllocation=$selected;
        if ($decision) {
            // Share the projector's durable fence (including UC028's
            // committed-before-settlement gap). Never bypass it by releasing
            // the reserve first. Notes, incidents, and exact action replays
            // do not dispose of money and remain available for reconciliation.
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,$lockedIds);
            $locked=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
                WHERE case_id=? ORDER BY lot_uuid FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
            $caps=array_map('intval',array_column($locked,'reserved_cents'));
            self::requireValid($locked!==[] && $reserved===$amount-$confirmed && array_sum($caps)===$reserved);
            if ($confirmed>0) {
                // A subsequent decision is legal only after the previous
                // tranche was fully settled and its projection acknowledged.
                $held=[];
                foreach ($locked as $i=>$lot) $held[(int)$lot['enrollment_id']][$lot['lot_uuid']]=$caps[$i];
                self::authorizedCaps($this->db,$r,$held);
            }
            $target=$caps;
            if ($action==='split') {
                $plan=self::splitPlan($caps,$selected);
                $target=$selected;
                $authorized=$reserved=$plan['authorized'];
            } elseif ($action==='authorize_partial') {
                $normalized=[];
                foreach ($locked as $i=>$lot) $normalized[]=['enrollment_id'=>(int)$lot['enrollment_id'],
                    'lot_uuid'=>$lot['lot_uuid'],'reserved_cents'=>$caps[$i]];
                $eventAllocation=Policy::partialAuthorization($normalized,$selected);
                $authorized+=$eventAllocation['authorized_cents'];
                // Keep EVERY original lot held. No retention proof or release
                // is required, because no available funds change.
            } elseif ($action==='retain') {
                $target=array_fill(0,count($caps),0);
                $reserved=0;
            }
            // Seal the pre-release and post-release lots in the existing
            // immutable event, before reducing any reservation. No new ledger.
            if ($action==='split' && ($courseCancellation || ($display['origin']??null)==='Baixa')) {
                $eventAllocation=self::splitDecisionEvidence($locked,$selected,$amount);
            }
            if (in_array($action,['retain','split'],true)) {
                // All new dispositions releasing money require real protection.
                // Multi-enrollment/other origins remain REVIEW until their
                // specific protection contract is available.
                self::requireValid($retentionGuard!==null && count($lockedIds)===1
                    && ($courseCancellation || ($display['origin']??null)==='Baixa'));
                $before=[];$after=[];
                $enrollment=(int)$lockedIds[0];
                foreach ($locked as $i=>$lot) {
                    self::requireValid((int)$lot['enrollment_id']===$enrollment && !isset($before[$lot['lot_uuid']]));
                    $before[$lot['lot_uuid']]=$caps[$i];$after[$lot['lot_uuid']]=$target[$i];
                }
                ksort($before,SORT_STRING);ksort($after,SORT_STRING);
                $scope=self::retentionScope($id,$version,$actor,$action,$agreementReason,$enrollment,$before,$after);
                $retentionGuard($scope,$before,$after);
                $this->transactionRequired();
                $eventAllocation=self::sealRetentionAllocation($scope,$eventAllocation);
            }
            $expectedLots=[];
            foreach ($locked as $i=>$lot) {
                $enrollment=(int)$lot['enrollment_id'];
                $this->reduceOwnLot($id,$enrollment,$lot['lot_uuid'],$caps[$i],$target[$i]);
                $expectedLots[]=[$enrollment,$lot['lot_uuid'],$target[$i]];
            }
        }
        if ($action==='authorize') $authorized+=$reserved;
        Policy::project($state,$amount,$authorized,$confirmed,$reserved);
        $changed=$this->query('UPDATE pending_refund_case SET state=?,authorized_cents=?,reserved_cents=?,display_json=?,version=version+1
            WHERE case_id=? AND version=? AND state=? AND authorized_cents=? AND confirmed_cents=? AND reserved_cents=?',
            [$state,$authorized,$reserved,json_encode($display,JSON_THROW_ON_ERROR),$id,$version,
                $r['state'],$r['authorized_cents'],$r['confirmed_cents'],$r['reserved_cents']]);
        self::requireValid($changed->rowCount()===1);
        $this->event($id,$version+1,$actor,$name,$action,$reason,$eventAllocation);
        if ($expectedLots!==null) {
            $actual=[];
            foreach ($this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
                WHERE case_id=? ORDER BY lot_uuid FOR UPDATE',[$id]) as $lot) {
                $actual[]=[(int)$lot['enrollment_id'],$lot['lot_uuid'],(int)$lot['reserved_cents']];
            }
            self::requireValid($actual===$expectedLots);
            $after=$this->query('SELECT state,requested_cents,authorized_cents,confirmed_cents,reserved_cents,version
                FROM pending_refund_case WHERE case_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($after && $after['state']===$state && (int)$after['requested_cents']===$amount
                && (int)$after['authorized_cents']===$authorized && (int)$after['confirmed_cents']===$confirmed
                && (int)$after['reserved_cents']===$reserved && (int)$after['version']===$version+1);
            if (in_array($action,['authorize','authorize_partial'],true)) {
                $held=[];
                foreach ($actual as [$enrollment,$uuid,$n]) $held[$enrollment][$uuid]=$n;
                self::authorizedCaps($this->db,$after+['case_id'=>$id],$held);
            }
            $this->transactionRequired();
        }
    }

    /** Shared UC028/FAC044 consumer of the immutable authorization event.
     * Caller holds FLOW, case and own lot locks. Other funds consumers still
     * see the FULL held lots through reservations(), not these payment caps.
     */
    public static function authorizedCaps(PDO $db,array $case,array $held):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Locked authorization required');
        $pending=self::persistedCents($case['authorized_cents'])-self::persistedCents($case['confirmed_cents']);
        $q=$db->prepare("SELECT action_name,allocation_json FROM pending_refund_event
            WHERE case_id=? AND version<=? AND action_name IN ('authorize_partial','authorize','split','authorized')
            ORDER BY version DESC LIMIT 1 FOR UPDATE");
        $q->execute([$case['case_id'],$case['version']]);
        $event=$q->fetch(PDO::FETCH_ASSOC);
        $proof=null;
        if ($event && $event['action_name']==='authorize_partial') {
            $proof=json_decode($event['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            Policy::partialAuthorizationSelection($proof);
        }
        return Policy::authorizedLotCaps($held,self::persistedCents($case['reserved_cents']),$pending,$proof);
    }

    /** Validate FAC044's local version history and the shape of the UC028 handoff.
     * UC028 has already verified the recorded movements and immutable selection.
     * Only non-economic events may occur between authorization proof and settlement.
     */
    public static function settlementSelection(array $handoff,int $currentVersion,array $events): array
    {
        $frozen=$handoff['reservation_version']??null;
        self::requireValid(is_int($frozen) && $frozen>0 && $currentVersion>=$frozen
            && count($events)===$currentVersion-$frozen);
        $version=$frozen;
        foreach ($events as $event) {
            self::requireValid((string)($event['version']??'')===(string)++$version
                && in_array($event['action_name']??null,['start','note','incident','resolve'],true));
        }
        $plan=$handoff['plan']??[];
        $used=$handoff['reserved_selection']??null;
        self::requireValid(is_array($used) && $used!==[] && is_array($plan['enrollments']??null));
        $totals=[];
        foreach ($plan['enrollments'] as $entry) {
            $id=$entry['enrollment_id']??null;
            $n=$entry['refund_cents']??null;
            self::requireValid(is_int($id) && $id>0 && is_int($n) && $n>0 && !isset($totals[$id]));
            $totals[$id]=$n;
        }
        self::requireValid(array_diff_key($totals,$used)===[] && array_diff_key($used,$totals)===[]);
        foreach ($used as $id=>$lots) {
            self::requireValid(is_array($lots) && $lots!==[]);
            foreach ($lots as $lot=>$cents) {
                self::requireValid(is_string($lot) && $lot!=='' && is_int($cents) && $cents>0);
            }
            self::requireValid(array_sum($lots)===$totals[$id]);
        }
        self::requireValid(array_sum($totals)===($plan['refund_cents']??null));
        return $used;
    }

    /** Discover the UC028 commit/settlement gap under the existing FLOW and
     * live FAC044 grant. A foreign settlement is a conflict, not an absence.
     * DISTINCT collapses repeated audit snapshots, not distinct registrations.
     * No inference of funds or authority from the discovery result.
     */
    public function unlinkedRegistrationCandidates(string $id,string $actor):array
    {
        $this->transactionRequired();
        self::requireValid(preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)===1
            && trim($actor)!=='');
        $this->lockEnrollments($id);
        $grant=$this->query('SELECT c.case_id FROM pending_refund_case c
            JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetchColumn();
        self::requireValid($grant===$id);
        // Current read: do not rely on an earlier REPEATABLE READ snapshot.
        // Lock contention must abort the owning transaction, not permit retry.
        $candidates=$this->query("SELECT DISTINCT a.RESOURCE_ID FROM sif_audit_event a
            WHERE a.RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
            AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.state'))='COMPLETED'
            AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.case.input.decision_ref'))=?
            AND NOT EXISTS (SELECT 1 FROM pending_refund_settlement s
                WHERE s.registration_id=a.RESOURCE_ID AND s.case_id=?)
            LIMIT 2 FOR UPDATE NOWAIT",['FAC044:'.$id,$id])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($candidates as $candidate) {
            self::requireValid(is_string($candidate) && preg_match('/^[a-f0-9]{64}$/D',$candidate)===1);
        }
        $this->transactionRequired();
        return $candidates;
    }

    /** Server-only recovery of a previously committed UC028 effect whose
     * FAC044 settlement was interrupted. Expected registration comes from
     * the original durable operation, never from a browser or new approval.
     * Caller owns COMMIT and must roll back on every exception. Only after
     * COMMIT may the original PREPARE be offered to shared recover/ACK.
     * If already linked, reconcile verifies the original PREPARE without
     * consuming any additional reserve. Recovery may safely reuse the same
     * registration identity after an uncertain settlement COMMIT.
     */
    public function reconcileUnlinkedRegistration(string $id,string $registration,array $identity,
        string $name,array $config):string
    {
        $this->transactionRequired();
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($config['refund_registration']['enabled']??null)!==true
            || ($config['refund_registration']['transitional_only']??null)!==true) {
            throw new \LogicException('Enabled transitional DEV reconciliation required');
        }
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!=='' && trim($name)!==''
            && preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        // Existing UC028 proof, exact own-lot CAS, settlement, event/outbox
        // and shared PREPARE. No new REFUND, baseline or notification path.
        $operation=$this->reconcile($id,$registration,$actor,$name,$config,true,$identity);
        self::requireValid($operation!==null);
        $this->transactionRequired();
        return $operation;
    }

    /**
     * Private UC028 recovery hook. The registration ID comes from the trusted
     * workflow, never from an operator entering an amount or a receipt filename.
     * Does not call registerPayment, touch WEB or enqueue a second UC028 notice.
     */
    public function reconcile(string $id, string $registration, string $actor, string $name, array $config, bool $apply=true, array $identity=[]): ?string
    {
        $this->transactionRequired();
        self::requireValid(trim($name)!=='' && preg_match('/^[0-9a-f]{64}$/D',$registration)===1);
        $this->lockEnrollments($id);
        $r=$this->query('SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid((bool)$r);
        $workflow=new RefundRegistrationWorkflow($this->db,$config);
        // UC028 owns the immutable consumed-lot proof and the settled replay check.
        // Never reconstruct an authorization from the current residual reserve.
        if (!method_exists($workflow,'verifiedTransitionalSettlementHandoff')
            || !method_exists($workflow,'verifiedSettledTransitionalProjectionPlan')
            || !method_exists($workflow,'prepareSettledTransitionalProjection')
            || !method_exists($workflow,'usesTransitionalProjectionConnection')
            || $workflow->usesTransitionalProjectionConnection($this->db)!==true) {
            throw new \LogicException('UC028 settlement handoff unavailable');
        }
        $prior=$this->query('SELECT case_id FROM pending_refund_settlement WHERE registration_id=? FOR UPDATE',
            [$registration])->fetchColumn();
        if ($prior!==false) {
            self::requireValid($prior===$id);
            $settled=$workflow->verifiedSettledTransitionalProjectionPlan($registration);
            self::requireValid(($settled['pending_case_id']??null)===$id);
            if ($apply) {
                $audit=self::settlementAudit($identity,$config,$actor,$settled['uuid_payment']);
                // A linked settlement and PREPARE were committed together.
                // Missing/ambiguous PREPARE is an integrity incident, not
                // permission to reconstruct the intent on an ordinary replay.
                $original=$this->projectionForRegistration($registration,true);
                $manifest=$workflow->prepareSettledTransitionalProjection($registration,$audit);
                $this->transactionRequired();
                self::requireValid(TransitionalEnrollmentPaymentProjection::normalizeStored($manifest)===$original['plan']);
                return self::preparedRefundOperation($original['plan'],$registration);
            }
            return null;
        }
        self::requireValid(in_array($r['state'],['AUTHORIZED','IN_PROGRESS','PARTIAL'],true));
        // All new settlements (normal confirmation, explicit receipt link,
        // and private recovery) use the same unique current UC028 gap check.
        // A linked replay above does not depend on other pending returns.
        self::requireValid($this->unlinkedRegistrationCandidates($id,$actor)===[$registration]);
        $handoff=$workflow->verifiedTransitionalSettlementHandoff($registration);
        $plan=$handoff['plan'];
        $n=$plan['refund_cents'];
        self::requireValid($plan['case_id']===$registration && $plan['currency']==='EUR'
            && ($handoff['pending_case_id']??null)===$id
            && is_int($n) && $n>0 && $n<=(int)$r['authorized_cents']-(int)$r['confirmed_cents']);
        $frozen=$handoff['reservation_version']??null;
        self::requireValid(is_int($frozen) && $frozen>0 && $frozen<=(int)$r['version']);
        $events=$this->query('SELECT version,action_name FROM pending_refund_event
            WHERE case_id=? AND version>? AND version<=? ORDER BY version FOR UPDATE',
            [$id,$frozen,(int)$r['version']])->fetchAll(PDO::FETCH_ASSOC);
        $consumption=self::settlementSelection($handoff,(int)$r['version'],$events);
        $journal=(new RefundRegistrationJournal())->load($this->db,$registration);
        self::requireValid(($journal['state']??null)==='COMPLETED'
            && ($journal['input']['decision_ref']??null)==='FAC044:'.$id);
        $verified=(new RefundRegistrationEvidenceSource($config))->load($journal['input']['evidence_id']);
        self::requireValid(hash_equals($journal['evidence_hash'],(new RefundRegistrationJournal())->hash($verified)));
        $locked=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$id]);
        $available=[];
        $sum=0;
        foreach ($locked as $lot) {
            $available[(int)$lot['enrollment_id']][$lot['lot_uuid']]=(int)$lot['reserved_cents'];
            $sum+=(int)$lot['reserved_cents'];
        }
        self::requireValid($sum===(int)$r['reserved_cents']);
        $caps=self::authorizedCaps($this->db,$r,$available);
        $allocated=0;
        foreach ($consumption as $enrollment=>$parts) {
            foreach ($parts as $lot=>$cents) {
                self::requireValid(($caps[$enrollment][$lot]??0)>=$cents);
                $allocated+=$cents;
            }
        }
        self::requireValid($allocated===$n);
        $remaining=(int)$r['reserved_cents']-$n;
        $confirmed=(int)$r['confirmed_cents']+$n;
        $state=Policy::afterSettlement((int)$r['authorized_cents']-$confirmed,$remaining);
        Policy::project($state,(int)$r['requested_cents'],(int)$r['authorized_cents'],$confirmed,$remaining);
        if (!$apply) return null;
        $audit=self::settlementAudit($identity,$config,$actor,$plan['uuid_payment']);
        $expected=$available;
        foreach ($consumption as $enrollment=>$parts) {
            foreach ($parts as $lot=>$cents) {
                $before=$available[$enrollment][$lot];
                $this->reduceOwnLot($id,$enrollment,$lot,$before,$before-$cents);
                $expected[$enrollment][$lot]-=$cents;
            }
        }
        $version=(int)$r['version']+1;
        $changed=$this->query('UPDATE pending_refund_case SET state=?,confirmed_cents=?,reserved_cents=?,version=?
            WHERE case_id=? AND version=? AND reserved_cents=? AND confirmed_cents=?',
            [$state,$confirmed,$remaining,$version,$id,$r['version'],$r['reserved_cents'],$r['confirmed_cents']]);
        self::requireValid($changed->rowCount()===1);
        $this->event($id,$version,$actor,$name,$state==='COMPLETED'?'COMPLETED':'PARTIAL',RefundRegistrationSourceResolver::amount($n).' EUR · '
            .$verified['method'].' · '.substr($verified['settled_at'],0,10).' · Justificant verificat');
        $this->query('INSERT INTO pending_refund_settlement(registration_id,uuid_payment,case_id,version,cents)
            VALUES(?,?,?,?,?)',[$registration,$plan['uuid_payment'],$id,$version,$n]);
        // Read back all own reservation rows; foreign reservations are never updated.
        $actual=[];
        foreach ($this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$id]) as $lot) {
            $actual[(int)$lot['enrollment_id']][$lot['lot_uuid']]=(int)$lot['reserved_cents'];
        }
        self::requireValid($actual===$expected);
        self::authorizedCaps($this->db,array_replace($r,['version'=>$version,'state'=>$state,
            'confirmed_cents'=>$confirmed,'reserved_cents'=>$remaining]),$actual);
        $after=$this->query('SELECT state,confirmed_cents,reserved_cents,version FROM pending_refund_case
            WHERE case_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($after && $after['state']===$state && (int)$after['confirmed_cents']===$confirmed
            && (int)$after['reserved_cents']===$remaining && (int)$after['version']===$version);
        // UC028 verifies the exact settlement and delegates the durable PREPARE to #2182.
        // All of this joins the owning SIF transaction: the caller MUST roll back on error.
        // No WEB write, ACK, new REFUND or extra projection journal here.
        $manifest=$workflow->prepareSettledTransitionalProjection($registration,$audit);
        $this->transactionRequired();
        return self::preparedRefundOperation($manifest,$registration);
    }

    /** Internal handoff only. Reuse #2182's manifest normalization and identity;
     * never compute a new operation or infer one from a receipt. A PREPARE is
     * not an ACK. Caller must commit before offering this ID to recover().
     */
    public static function preparedRefundOperation(array $manifest,string $registration): string
    {
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($manifest);
        self::requireValid($plan['kind']==='REFUND' && $plan['refund_case_id']===$registration);
        return $plan['operation'];
    }

    /** Discover the original shared intent after the HTTP response or approval
     * has expired. The server supplies a case and its settlement event version,
     * not a new amount or operation ID. Read only; the journal is the source
     * of truth and recoverCommittedProjection rechecks everything before use.
     */
    public function committedProjectionForSettlement(string $caseId,int $version,array $identity,array $config): array
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($config['refund_registration']['enabled']??null)!==true
            || ($config['refund_registration']['transitional_only']??null)!==true
            || $this->db->inTransaction()) {
            throw new \LogicException('Committed DEV settlement discovery required');
        }
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($this->db,'development');
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!==''
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$caseId)===1
            && $version>0 && $version<=4294967295);
        // Existing unique by_event identifies this partial, not the current
        // case version or last receipt. Do not select a different partial.
        $settlement=$this->query('SELECT s.registration_id,s.uuid_payment FROM pending_refund_settlement s
            JOIN pending_refund_access a ON a.case_id=s.case_id
            JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.case_id=? AND s.version=? AND a.actor_id=? AND a.can_manage=1
            AND e.action_name IN (\'PARTIAL\',\'COMPLETED\')',[$caseId,$version,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($settlement!==false);
        $registration=$settlement['registration_id'];
        self::requireValid(is_string($registration) && preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        $state=$this->projectionForRegistration($registration,false);
        $plan=$state['plan'];
        $operation=$plan['operation'];
        $payment=$this->projectionRecoveryPayment($caseId,$actor,$plan,false);
        self::requireValid($payment===$settlement['uuid_payment']);
        // Validate current allowed role using the same audit identity boundary
        // as recovery. This creates no event or notification.
        self::settlementAudit($identity,$config,$actor,$payment);
        return ['operation'=>$operation,'acknowledged'=>$state['acknowledged']];
    }

    /** Shared discovery for committed recovery and locked settlement replay.
     * The projector verifies the whole causal journal. Never derive a new
     * operation hash from residual amounts. The locked caller already holds
     * FLOW and the original settlement; lock conflicts abort its transaction.
     */
    private function projectionForRegistration(string $registration,bool $locked):array
    {
        if ($locked) $this->transactionRequired();
        self::requireValid(preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        $operationMatches=$this->query("SELECT DISTINCT CORRELATION_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='TRANSITIONAL_FUND_PROJECTION'
            AND ACTION='FUND_PROJECTION_PREPARED' AND RESULT='PENDING'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.refund_case_id'))=?
            LIMIT 2".($locked?' FOR UPDATE NOWAIT':''),[$registration])->fetchAll(PDO::FETCH_COLUMN);
        $operation=self::uniquePreparedOperation($operationMatches);
        $state=(new TransitionalEnrollmentPaymentProjection())->load($this->db,$operation,$locked,$locked);
        self::requireValid($state!==null && is_bool($state['acknowledged']??null));
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($state['plan']);
        self::requireValid(self::preparedRefundOperation($plan,$registration)===$operation);
        if ($locked) $this->transactionRequired();
        return ['plan'=>$plan,'acknowledged'=>$state['acknowledged']];
    }

    /** Reject missing, malformed or ambiguous PREPARE identities. */
    public static function uniquePreparedOperation(array $matches): string
    {
        self::requireValid(array_is_list($matches) && count($matches)===1
            && is_string($matches[0]) && preg_match('/^[a-f0-9]{64}$/D',$matches[0])===1);
        return $matches[0];
    }

    /** Server-only reentry when the original response no longer exists.
     * The same recover path owns all validation, WEB effects and ACK.
     * Even a discovered ACK is rechecked by recoverCommittedProjection.
     */
    public static function recoverSettlement(PDO $sif,PDO $web,string $caseId,int $version,
        array $identity,array $config,\Closure $allChannelFence): array
    {
        // Reject non-DEV physical targets before even discovering a receipt.
        $owner=self::freshRecoveryOwner($sif,$web,$config);
        $discovered=(new self($sif))->committedProjectionForSettlement($caseId,$version,$identity,$config);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        return self::recoverCommittedProjection($sif,$web,$caseId,$discovered['operation'],
            $identity,$config,$allChannelFence);
    }

    /** Reenter from the original trusted UC028 confirmation identity, even
     * if the response and settlement event version were lost. No new REFUND
     * or settlement is issued here. The owner must close the original locked
     * registration scope only after PREPARE and provide fresh sessions.
     * An unlinked receipt or missing PREPARE remains in explicit review.
     */
    public static function recoverRegistration(PDO $sif,PDO $web,string $caseId,string $registration,
        array $identity,array $config,\Closure $allChannelFence,?string $expectedOperation=null): array
    {
        $owner=self::freshRecoveryOwner($sif,$web,$config);
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!==''
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$caseId)===1
            && preg_match('/^[a-f0-9]{64}$/D',$registration)===1);
        $queue=new self($sif);
        $state=$queue->projectionForRegistration($registration,false);
        $plan=$state['plan'];
        $operation=$plan['operation'];
        self::requireValid($expectedOperation===null || $expectedOperation===$operation);
        // Recheck the exact settlement and live case grant before handing
        // off to the shared recovery; no latest-event or residual lookup.
        $payment=$queue->projectionRecoveryPayment($caseId,$actor,$plan,false);
        self::settlementAudit($identity,$config,$actor,$payment);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        return self::recoverCommittedProjection($sif,$web,$caseId,$operation,$identity,$config,$allChannelFence);
    }

    /** Validate the private recovery owner's two connections before lookup. */
    private static function freshRecoveryOwner(PDO $sif,PDO $web,array $config):array
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($config['refund_registration']['enabled']??null)!==true
            || ($config['refund_registration']['transitional_only']??null)!==true
            || $sif===$web || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($sif->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || !in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
            throw new \LogicException('Fresh enabled DEV recovery sessions required');
        }
        // The shared projector owns the locks and writes, not provisioning
        // or choosing the environment. Never delegate a production target.
        return PendingRefundRegistration::devSessionIdentity($sif,$web);
    }

    /** Private post-COMMIT recovery entry for the trusted server owner.
     * No HTTP route or supplied browser operation ID. The shared projector
     * owns both transactions, FLOW, WEB CAS, durable ACK and cleanup.
     * The caller supplies fresh disposable sessions and the real cross-channel
     * fence; this adapter must never substitute an always-true callback.
     */
    public static function recoverCommittedProjection(PDO $sif,PDO $web,string $caseId,
        string $operation,array $identity,array $config,\Closure $allChannelFence): array
    {
        $owner=self::freshRecoveryOwner($sif,$web,$config);
        $actor=$identity['actor_id']??null;
        self::requireValid(is_string($actor) && trim($actor)!==''
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$caseId)===1
            && preg_match('/^[a-f0-9]{64}$/D',$operation)===1);
        $queue=new self($sif);
        $projector=new TransitionalEnrollmentPaymentProjection();
        $state=$projector->load($sif,$operation,false);
        self::requireValid($state!==null);
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($state['plan']);
        self::requireValid($plan['kind']==='REFUND' && $plan['operation']===$operation);
        // Read-only authorization even if the projector can reuse an existing ACK.
        $payment=$queue->projectionRecoveryPayment($caseId,$actor,$plan,false);
        $audit=self::settlementAudit($identity,$config,$actor,$payment);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        $result=$projector->recover($sif,$web,$operation,$audit,
            static function(PDO $s,PDO $w,array $lockedPlan) use
                ($sif,$web,$queue,$caseId,$actor,$plan,$payment,$owner,$allChannelFence):bool {
                if ($s!==$sif || $w!==$web || !$s->inTransaction() || !$w->inTransaction()
                    || $lockedPlan!==$plan) return false;
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$owner);
                // The shared projector has already acquired its FLOW locks.
                // Recheck the original settlement and live grant, not residual
                // reservation or current WEB values as a new authorization.
                if ($queue->projectionRecoveryPayment($caseId,$actor,$lockedPlan,true)!==$payment)
                    return false;
                $fenced=$allChannelFence($s,$w,$lockedPlan)===true;
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$owner);
                if (!$fenced || !$s->inTransaction() || !$w->inTransaction()) return false;
                $matches=$queue->projectionRecoveryPayment($caseId,$actor,$lockedPlan,true)===$payment;
                PendingRefundRegistration::assertDevSessionIdentity($s,$w,$owner);
                return $matches && $s->inTransaction() && $w->inTransaction();
            },$config);
        // The shared ACK replay can skip the fence callback, but not our
        // original identity check. Never claim success on an uncertain commit.
        self::requireValid(($result['status']??null)==='ACKNOWLEDGED'
            && ($result['operation']??null)===$operation && is_bool($result['reused']??null)
            && !$sif->inTransaction() && !$web->inTransaction());
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        $ack=$projector->load($sif,$operation,false);
        self::requireValid($ack!==null && $ack['acknowledged']===true && $ack['plan']===$plan
            && $queue->projectionRecoveryPayment($caseId,$actor,$plan,false)===$payment);
        PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$owner);
        return $result;
    }

    /** Read the original committed settlement, never regenerate REFUND or PREPARE.
     * UC028 owns journal integrity and settlement proof; #2182 owns effect
     * provenance and baseline validation during its recovery transaction.
     */
    private function projectionRecoveryPayment(string $caseId,string $actor,array $plan,bool $locked): string
    {
        if ($locked) $this->transactionRequired();
        $registration=$plan['refund_case_id'];
        $row=$this->query('SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name
            FROM pending_refund_settlement s JOIN pending_refund_access a ON a.case_id=s.case_id
            JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.registration_id=? AND s.case_id=? AND a.actor_id=? AND a.can_manage=1'
            .($locked?' FOR UPDATE':''),[$registration,$caseId,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row!==false);
        $case=(new RefundRegistrationJournal())->load($this->db,$registration,$locked);
        self::requireValid($case!==null);
        return self::assertProjectionRecoveryBinding($caseId,$plan,$row,$case);
    }

    /** Bind the canonical manifest to the exact UC028 case and its settlement.
     * Do not use the gross requested case amount: each partial has its own
     * registration and movement set. Called only with verified journal data.
     */
    public static function assertProjectionRecoveryBinding(string $caseId,array $manifest,array $row,array $case): string
    {
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($manifest);
        $registration=$case['case_id']??null;
        $payment=$case['result']['uuid_payment']??null;
        $version=$case['reservation_proof']['version']??null;
        self::requireValid($plan['kind']==='REFUND' && $plan['refund_case_id']===$registration
            && ($case['state']??null)==='COMPLETED'
            && ($case['input']['decision_ref']??null)==='FAC044:'.$caseId
            && ($case['reservation_proof']['case_id']??null)===$caseId
            && is_int($version) && $version>0 && is_string($payment)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$payment)===1);
        $cents=RefundRegistrationSourceResolver::cents($case['evidence']['amount']??null);
        $projected=0;
        foreach ($plan['rows'] as $entry) $projected+=$entry['before_cents']-$entry['after_cents'];
        self::requireValid($projected===$cents);
        RefundRegistrationSettlementProof::assertMatches($row,$caseId,$payment,$cents,$version);
        return $payment;
    }

    /** Construct the existing audit context only from a server-authenticated identity. */
    private static function settlementAudit(array $identity,array $config,string $actor,string $payment): array
    {
        self::requireValid(($identity['actor_id']??null)===$actor);
        $allowed=array_map('strtoupper',array_filter($config['refund_registration']['write_roles']??[],'is_string'));
        $roles=array_map('strtoupper',array_filter($identity['roles']??[],'is_string'));
        $granted=array_values(array_intersect($roles,$allowed));
        self::requireValid($granted!==[]);
        $identity['roles']=$roles;
        $identity['effective_role']=$granted[0];
        $audit=(new PaymentAuditContextFactory())->build($config,$identity,[],'LINK_REFUND','INTRANET','FAC044_SETTLEMENT');
        $audit['uuid_payment']=$payment;
        return $audit;
    }

    /**
     * Match only a completed UC028 journal entry. The browser never supplies a
     * registration ID, operator identity, payment, allocation or remaining balance.
     */
    public function matchReceipt(string $actor, string $name, array $cmd, array $config, bool $apply, array $identity=[]): array
    {
        // Lock ACL, enrollment and case before resolving the exact receipt.
        // A committed replay may legitimately have an older version or zero remaining reserve.
        $row=$this->receiptContext($actor,$cmd,false);
        $id=$cmd['case_id'];
        $matches=$this->query("SELECT DISTINCT RESOURCE_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.state'))='COMPLETED'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.input.decision_ref'))=?
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.evidence.source_evidence_sha256'))=?
            LIMIT 2",['FAC044:'.$id,$cmd['digest']])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid(count($matches)===1);
        $registration=$matches[0];
        if (($cmd['action']??null)==='confirm_registration') {
            self::requireValid(($cmd['registration']??null)===$registration);
        }
        $journal=new RefundRegistrationJournal();
        $case=$journal->load($this->db,$registration);
        self::requireValid(($case['state']??null)==='COMPLETED'
            && ($case['input']['decision_ref']??null)==='FAC044:'.$id);
        $evidence=$case['evidence'];
        self::requireValid(hash_equals($case['evidence_hash'],$journal->hash($evidence)));
        self::verifyReceiptFields($evidence,$cmd);
        $settlement=$this->query('SELECT case_id,version FROM pending_refund_settlement
            WHERE registration_id=? FOR UPDATE',[$registration])->fetch(PDO::FETCH_ASSOC);
        if ($settlement!==false) {
            // Only replay a confirmed action, never issue a fresh approval for an old receipt.
            self::requireValid($apply && $settlement['case_id']===$id);
            self::assertReceiptReplayVersion($cmd,(int)$row['version'],(int)$settlement['version'],
                $case['reservation_proof']['version']??null);
            $operation=$this->reconcile($id,$registration,$actor,$name,$config,true,$identity);
            self::requireValid($operation!==null);
            return ['remaining'=>(int)$row['authorized_cents']-(int)$row['confirmed_cents'],'beneficiary'=>$evidence['beneficiary']['name'],
                'projection_operation'=>$operation];
        }
        // Confirmation replay must not become a fresh link action. A completed
        // but unlinked registration is handled by the existing link-only flow.
        self::requireValid(($cmd['action']??null)!=='confirm_registration');
        self::assertOpenReceiptContext($row,$cmd);
        $operation=$this->reconcile($id,$registration,$actor,$name,$config,$apply,$identity);
        self::requireValid($apply===($operation!==null));
        $result=['remaining'=>(int)$row['authorized_cents']-(int)$row['confirmed_cents']-$cmd['cents'],
            'beneficiary'=>$evidence['beneficiary']['name']];
        return $apply ? $result+['projection_operation'=>$operation] : $result;
    }

    public function receiptContext(string $actor,array $cmd,bool $requireOpen=true): array
    {
        $this->transactionRequired();
        $id=$cmd['case_id'];
        self::requireValid(is_string($id) && preg_match('/^[a-f0-9]{64}$/D',$cmd['digest'])===1
            && is_int($cmd['version']) && is_int($cmd['cents']) && $cmd['cents']>0
            && in_array($cmd['method'],['REDSYS','TRANSFERENCIA'],true));
        $ids=$this->query('SELECT DISTINCT l.enrollment_id FROM pending_refund_lot l
            JOIN pending_refund_access a ON a.case_id=l.case_id
            WHERE l.case_id=? AND a.actor_id=? AND a.can_manage=1 ORDER BY l.enrollment_id',
            [$id,$actor])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid($ids!==[]);
        foreach ($ids as $enrollment) (new Locks())->lockInscription($this->db,(int)$enrollment);
        $row=$this->query('SELECT c.version,c.state,c.reserved_cents,c.authorized_cents,c.confirmed_cents FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid((bool)$row);
        if ($requireOpen) self::assertOpenReceiptContext($row,$cmd);
        return $row;
    }

    /** New financial actions always retain the original optimistic concurrency check. */
    public static function assertOpenReceiptContext(array $row,array $cmd): void
    {
        self::requireValid(is_int($cmd['version']??null) && $cmd['version']>0
            && is_int($cmd['cents']??null) && $cmd['cents']>0
            && (int)$row['version']===$cmd['version']
            && in_array($row['state'],['AUTHORIZED','IN_PROGRESS','PARTIAL'],true)
            && $cmd['cents']<=self::persistedCents($row['authorized_cents']??null)-self::persistedCents($row['confirmed_cents']??null)
            && $cmd['cents']<=self::persistedCents($row['reserved_cents']??null));
    }

    /** Exact previously approved versions only. A link holds the case lock
     * from review validation to settlement; a registration can have intervening
     * non-economic events after UC028 freezes its original reservation.
     */
    public static function assertReceiptReplayVersion(array $cmd,int $current,int $settled,mixed $frozen): void
    {
        $version=$cmd['version']??null;
        $action=$cmd['action']??null;
        self::requireValid(is_int($version) && $version>0 && is_int($frozen) && $frozen>0
            && $frozen<$settled && $settled<=$current && $version>=$frozen
            && (($action==='link_receipt' && $version===$settled-1)
                || ($action==='confirm_registration' && $version===$frozen)));
    }

    public static function verifyReceiptFields(array $evidence,array $cmd): void
    {
        self::requireValid(hash_equals($evidence['source_evidence_sha256'],$cmd['digest'])
            && $evidence['method']===$cmd['method']
            && $evidence['reference']===$cmd['reference']
            && substr($evidence['settled_at'],0,10)===$cmd['date']
            && RefundRegistrationSourceResolver::cents($evidence['amount'])===$cmd['cents']);
    }

    /** Fetch only the attested source of this precise settlement, never a caller-supplied path. */
    public function receiptPart(string $actor,string $id,int $version,int $offset,array $config): array
    {
        $this->transactionRequired();
        self::requireValid($offset>=0 && $offset<4194304 && $offset%393216===0 && $version>1);
        $registration=$this->query("SELECT s.registration_id FROM pending_refund_settlement s
            JOIN pending_refund_access a ON a.case_id=s.case_id
            JOIN pending_refund_event e ON e.case_id=s.case_id AND e.version=s.version
            WHERE s.case_id=? AND s.version=? AND a.actor_id=? AND a.can_manage=1
              AND e.action_name IN ('PARTIAL','COMPLETED') AND s.cents>0",[$id,$version,$actor])->fetchColumn();
        self::requireValid(is_string($registration));
        $journal=new RefundRegistrationJournal();
        $case=$journal->load($this->db,$registration);
        self::requireValid(($case['state']??null)==='COMPLETED'
            && ($case['input']['decision_ref']??null)==='FAC044:'.$id);
        $key=$case['input']['evidence_id'];
        $verified=(new RefundRegistrationEvidenceSource($config))->load($key);
        self::requireValid(hash_equals($case['evidence_hash'],$journal->hash($verified)));
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($config['refund_registration']['private_evidence_dir']);
        $bytes=RefundRegistrationEvidenceSource::readPrivateFile($dir.'/'.$key.'.source',4194304);
        $digest=$verified['source_evidence_sha256'];
        self::requireValid($offset<strlen($bytes) && hash_equals($digest,hash('sha256',$bytes)));
        return ['digest'=>$digest,'size'=>strlen($bytes),'offset'=>$offset,
            'data'=>base64_encode(substr($bytes,$offset,393216))];
    }

    public function inbox(string $actor): array
    {
        $out=[];
        $after='';
        do {
            $page=$this->page($actor,$after);
            array_push($out,...$page['cases']);
            $after=$page['next_cursor'];
        } while ($after!==null);
        return $out;
    }

    /** #2179 and #2112 need aggregate amounts and links, never payment details or history. */
    public static function enrollmentSummary(array $case): array
    {
        $summary=array_intersect_key($case,array_flip(['case_id','reference','dni','state','enrollment_ids',
            'requested_cents','authorized_cents','confirmed_cents','reserved_cents']));
        self::requireValid(count($summary)===9 && is_array($summary['enrollment_ids'])
            && array_is_list($summary['enrollment_ids']) && $summary['enrollment_ids']!==[]);
        foreach ($summary['enrollment_ids'] as $id) self::requireValid(is_int($id) && $id>0);
        return $summary;
    }

    /**
     * Read-only presentation of an existing settlement, not a recovery
     * endpoint. The case already passed its per-actor ACL in page().
     * Reuse the canonical projector and UC028 binding; a missing, ambiguous
     * or inconsistent journal must never be shown as an acknowledged WEB
     * projection. Do not expose the registration or operation identity.
     */
    private function settlementProjectionStatus(string $caseId,array $row): string
    {
        try {
            $registration=$row['registration_id'];
            $state=$this->projectionForRegistration($registration,false);
            $case=(new RefundRegistrationJournal())->load($this->db,$registration,false);
            self::requireValid($case!==null
                && self::assertProjectionRecoveryBinding($caseId,$state['plan'],$row,$case)===$row['uuid_payment']);
            return $state['acknowledged']?'ACKNOWLEDGED':'PENDING';
        } catch (\DomainException|\JsonException|\Prisma\Sif\Exception\SifException $e) {
            return 'REVIEW';
        }
    }

    private function courseTransferProjectionStatus(array $proof):string
    {
        try {
            self::requireValid(($proof['schema']??null)==='FAC044_COURSE_TRANSFER_V1'
                &&is_string($proof['projection']??null)&&is_string($proof['projection_sha256']??null));
            $journal=(new TransitionalEnrollmentPaymentProjection())->load($this->db,$proof['projection'],false);
            self::requireValid($journal!==null&&$journal['plan']['kind']==='TRANSFER'
                &&$journal['plan']['sha256']===$proof['projection_sha256']);
            return $journal['acknowledged']?'ACKNOWLEDGED':'PENDING';
        } catch (\DomainException|\JsonException|\Prisma\Sif\Exception\SifException $e) { return 'REVIEW'; }
    }

    public function page(string $actor,string $after,bool $summary=false): array
    {
        self::requireValid($after==='' || preg_match('/^[a-f0-9-]{36}$/D',$after)===1);
        $rows = $this->query('SELECT c.*,a.can_manage,a.can_decide,DATEDIFF(CURRENT_DATE,c.created_at) age_days
            FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE a.actor_id=? AND c.case_id>? ORDER BY c.case_id LIMIT 51',[$actor,$after])->fetchAll(PDO::FETCH_ASSOC);
        $more=count($rows)>50;
        if ($more) array_pop($rows);
        $bytes=0;
        $out=[];
        $labels = self::EVENTS + ['course_transfer'=>'Diners traspassats a un altre curs','PARTIAL'=>'Retorn parcial','COMPLETED'=>'Retorn completat','decision'=>'Decisió pendent','authorized'=>'Retorn autoritzat'];
        foreach ($rows as $r) {
            $c=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            foreach (['case_id','state'] as $key) $c[$key]=$r[$key];
            foreach (['version','age_days','requested_cents','authorized_cents','confirmed_cents','reserved_cents'] as $key) $c[$key]=(int)$r[$key];
            if ($summary) {
                $c=self::enrollmentSummary($c);
            } else {
                $c['manage']=(bool)$r['can_manage'];
                $c['decide']=(bool)$r['can_decide'];
                // V5 uses transition(), without the independent retention owner.
                $c['retention_preview_only']=true;
                $c['history']=[];
                if ($c['decide'] && $c['state']==='DECISION_REQUIRED' && ($c['resolution']??null)!=='CHANGE_PENDING') {
                    $lots=$this->query('SELECT lot_uuid,enrollment_id,reserved_cents FROM pending_refund_lot WHERE case_id=? ORDER BY lot_uuid',[$r['case_id']]);
                    foreach ($lots as $lot) {
                        $c['decision_lots'][]=['enrollment'=>(int)$lot['enrollment_id'],'short'=>substr($lot['lot_uuid'],-8),
                            'cents'=>(int)$lot['reserved_cents']];
                    }
                }
                $c['can_resolve']=false;
                // A bank return and a completed SIF settlement do not imply
                // that the post-commit WEB projection has been acknowledged.
                // Each partial is anchored to its own settlement event.
                $projections=[];
                $settledCents=0;
                if ($c['confirmed_cents']>0) {
                    $settlements=$this->query("SELECT s.case_id,s.registration_id,s.uuid_payment,s.cents,s.version,e.action_name
                        FROM pending_refund_settlement s JOIN pending_refund_event e
                            ON e.case_id=s.case_id AND e.version=s.version
                        WHERE s.case_id=? AND s.version<=? ORDER BY s.version",[$r['case_id'],$r['version']]);
                    foreach ($settlements as $settlement) {
                        $settledCents+=self::persistedCents($settlement['cents']);
                        $projections[(int)$settlement['version']]=$this->settlementProjectionStatus($r['case_id'],$settlement);
                    }
                    $c['projection_status']=$settledCents!==$c['confirmed_cents']||in_array('REVIEW',$projections,true)
                        ?'REVIEW':(in_array('PENDING',$projections,true)?'PENDING':'ACKNOWLEDGED');
                }
                $events=$this->query('SELECT * FROM pending_refund_event WHERE case_id=? AND version<=? ORDER BY version DESC',[$r['case_id'],$r['version']]);
                foreach ($events as $e) {
                    if ((int)$e['version']===$c['version'] && $e['action_name']==='incident') $c['can_resolve']=true;
                    $entry=['action'=>$e['action_name'],'version'=>(int)$e['version'],'date'=>$e['created_at'],'actor'=>$e['actor_name'],
                        'event'=>$labels[$e['action_name']].($e['reason']===''?'':' · '.$e['reason'])];
                    if ($e['action_name']==='course_transfer') {
                        $proof=json_decode($e['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                        $status=$this->courseTransferProjectionStatus($proof);
                        $entry['projection_status']=$status;
                        $entry['event'].=' · '.RefundRegistrationSourceResolver::amount(array_sum($proof['selected']??[])).' EUR'
                            .($status==='ACKNOWLEDGED'?' · Projecció WEB confirmada':' · Projecció WEB pendent de verificació');
                    }
                    if ($e['action_name']==='authorize_partial') {
                        $proof=json_decode($e['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                        Policy::partialAuthorizationSelection($proof);
                        $entry['event'].=' · Retorn: '.RefundRegistrationSourceResolver::amount($proof['authorized_cents'])
                            .' EUR · Pendent de decidir: '.RefundRegistrationSourceResolver::amount($proof['undecided_cents']).' EUR';
                    }
                    if (in_array($e['action_name'],['PARTIAL','COMPLETED'],true)) {
                        $entry['projection_status']=$projections[(int)$e['version']]??'REVIEW';
                        if ($entry['projection_status']==='REVIEW') $c['projection_status']='REVIEW';
                    }
                    $c['history'][]=$entry;
                }
            }
            $bytes+=strlen(json_encode($c,JSON_THROW_ON_ERROR));
            if ($bytes>950000) {
                self::requireValid($out!==[]);
                $more=true;
                break;
            }
            $out[]=$c;
        }
        Policy::totals($out);
        return ['cases'=>$out,'next_cursor'=>$more?end($out)['case_id']:null];
    }
}
