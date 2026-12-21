<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

require_once __DIR__.'/TransitionalCourseChangeFiscalResolution.php';

/**
 * #2007 private consumer of FAC044 and #1986. No route, new ledger,
 * fiscal writer or WEB money update. Only the trusted course-change owner
 * may call this, with the established CURS locks and both transactions.
 * The approval reader must load the durable, independently authorized event
 * (including its original baseline and exact lot allocation), not a preview.
 * Until that owner and the all-channel fence are integrated, no caller is enabled.
 */
final class TransitionalCourseChangeFunds
{
    public function __construct(private TransitionalEnrollmentFundTransferGuard $guard) {}

    /** Private orchestration contract: call only after durable event and PAY validation. */
    public static function ordinaryOwnershipPolicy(PDO $sif,PDO $web,int $origin,int $destination,array $a,\Closure $allChannelProof):\Closure
    {
        return static function(PDO $lockedSif,PDO $lockedWeb,array $source,array $target)
            use ($sif,$web,$origin,$destination,$a,$allChannelProof):?array {
            $from=$a['baseline'][$origin]['idpag']??null;
            $to=$a['baseline'][$destination]['idpag']??null;
            $matches=$origin>0 && $destination>0 && $origin!==$destination
                && is_int($from) && $from>0 && is_int($to) && $to>0 && $from!==$to
                && ($a['origin']??null)===$origin && ($a['destination']??null)===$destination
                && $lockedSif===$sif && $lockedWeb===$web
                && $sif->inTransaction() && $web->inTransaction()
                && ($source['enrollment_id']??null)===$origin
                && ($target['enrollment_id']??null)===$destination
                && ($source['idpag']??null)===$from
                && ($target['idpag']??null)===$to;
            if (!$matches || !self::uuid($a['event']??null) || !self::uuid($a['uuid_operation']??null)
                || $a['event']===$a['uuid_operation'] || !is_string($a['actor']??null)
                || ($a['approved']??null)!==true || ($a['origin_kind']??null)!=='COURSE_CHANGE') return null;
            TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$a['event'],$a['actor'],$origin,$destination);
            TransitionalCourseChangeEventBinding::assertWebIdentity($sif,$web,$a,$origin,$destination,true);
            TransitionalCourseChangePaymentGate::assertLocked($sif,$web,$a,$allChannelProof,true);
            return ['operation'=>'COURSE_CHANGE','authorized'=>true,'replace_original_obligation'=>true]
                +self::ownershipContext($a,$origin,$destination);
        };
    }

    /** Identical context at evidence and writer; the digest is of the persisted approval. */
    private static function ownershipContext(array $a,int $origin,int $destination):array
    {
        if (!self::uuid($a['event']??null) || !self::uuid($a['uuid_operation']??null)
            || $a['event']===$a['uuid_operation'])
            throw new \DomainException('REVIEW: invalid course change event/operation scope');
        return ['uuid_event'=>$a['event'],'uuid_operation'=>$a['uuid_operation'],
            'authorization_ref'=>'uc071:'.TransitionalCourseChangeEventBinding::digest($a),
            'source_enrollment_id'=>$origin,'destination_enrollment_id'=>$destination,
            'source_idpag'=>$a['baseline'][$origin]['idpag'],'destination_idpag'=>$a['baseline'][$destination]['idpag']];
    }

    /** Validate the ordinary handoff without inferring fiscal approval.
     * The owner supplies exact, independently attributed lots for each side
     * of the split. FAC044 owns the decision and the reservation.
     */
    public static function approvedTransfer(array $a, string $event, string $actor, int $origin, int $destination): array
    {
        $p=self::approvedPartition($a,$event,$actor,$origin,$destination);
        if ($p['reserve_parts']!==[]) {
            throw new \DomainException('REVIEW: surplus requires atomic reservation handoff');
        }
        unset($p['reserve_parts'],$p['decision']);
        return $p;
    }

    /** The transfer includes the expressly retained surplus; only the
     * authorized or undecided return remains at the source. Never select
     * lots by FIFO or count the same cents twice.
     */
    public static function approvedPartition(array $a,string $event,string $actor,int $origin,int $destination): array
    {
        if (($a['event']??null)!==$event || !self::uuid($event)) {
            throw new \DomainException('REVIEW: missing approved course change event');
        }
        return self::partition($a,$actor,$origin,$destination);
    }

    /** Pure preflight, before an event exists. Does not authorize a writer. */
    public static function unregisteredPartition(array $a,string $actor,int $origin,int $destination):array
    {
        if (array_key_exists('event',$a)) {
            throw new \DomainException('REVIEW: event must be assigned by repository');
        }
        return self::partition($a,$actor,$origin,$destination);
    }

    private static function partition(array $a,string $actor,int $origin,int $destination):array
    {
        if ($origin<1 || $destination<1 || $origin===$destination || trim($actor)===''
            || ($a['actor']??null)!==$actor
            || ($a['origin']??null)!==$origin || ($a['destination']??null)!==$destination
            || ($a['origin_kind']??null)!=='COURSE_CHANGE'
            || ($a['approved']??null)!==true || ($a['fiscal_resolved']??null)!==true
            || !is_bool($a['requires_invoice_scope']??null)
            || !is_array($a['amounts']??null) || !is_array($a['parts']??null)
            || !is_array($a['roots']??null) || !is_array($a['baseline']??null)
            || !is_string($a['operation_key']??null) || trim($a['operation_key'])!==$a['operation_key']
            || $a['operation_key']==='' || strlen($a['operation_key'])>160
            || preg_match('/[\x00-\x1f\x7f]/',$a['operation_key'])
            || !self::uuid($a['uuid_operation']??null)) {
            throw new \DomainException('REVIEW: missing approved course change handoff');
        }
        $amounts=$a['amounts'];
        // FAC044 owns the split; legacy consent is not a monetary input.
        $split=PendingRefundCourseChange::split($amounts);
        // Only an independently resolved fee-bearing replacement may use
        // this invoice-level transfer, including an outstanding obligation
        // with separately evidenced course and management fee components.
        TransitionalCourseChangeFiscalResolution::feePlan($a);
        if ($amounts['paid']<=0 || $amounts['price']<=0) {
            throw new \DomainException('REVIEW: unsupported amount');
        }
        $parts=$a['parts']; $roots=$a['roots']; $baseline=$a['baseline'];
        $reserve=array_key_exists('reserve_parts',$a)?$a['reserve_parts']:[];
        $ids=array_keys($baseline); sort($ids,SORT_NUMERIC);
        $expected=[$origin,$destination]; sort($expected,SORT_NUMERIC);
        if ($ids!==$expected || ($baseline[$origin]['before_cents']??null)!==$amounts['paid']
            || ($baseline[$destination]['before_cents']??null)!==0
            || !is_int($baseline[$origin]['idpag']??null) || $baseline[$origin]['idpag']<=0
            || !is_int($baseline[$destination]['idpag']??null) || $baseline[$destination]['idpag']<=0
            || $baseline[$origin]['idpag']===$baseline[$destination]['idpag']
            || $parts===[] || count($parts)>256 || array_diff_key($parts,$roots)!==[]
            || array_diff_key($roots,$parts)!==[] || !is_array($reserve) || count($reserve)>256) {
            throw new \DomainException('REVIEW: changed baseline or receipt scope');
        }
        $total=0;
        foreach ($parts as $lot=>$n) {
            if (!self::uuid($lot) || !self::uuid($roots[$lot]) || !is_int($n)
                || $n<=0 || $n>$amounts['paid']-$total) {
                throw new \DomainException('REVIEW: invalid approved receipt allocation');
            }
            $total+=$n;
        }
        $reserved=0;
        foreach ($reserve as $lot=>$n) {
            if (!self::uuid($lot) || !is_int($n) || $n<=0 || $n>$amounts['paid']-$total-$reserved) {
                throw new \DomainException('REVIEW: invalid surplus receipt allocation');
            }
            $reserved+=$n;
        }
        if ($reserved!==$split['reserved'] || $total!==$amounts['paid']-$reserved) {
            throw new \DomainException('REVIEW: incomplete paid amount partition');
        }
        if ($reserved>0 && (!self::uuid($a['case_id']??null)
            || !is_string($a['actor_name']??null) || trim($a['actor_name'])===''
            || !is_array($a['display']??null) || !is_array($a['grants']??null) || $a['grants']===[])) {
            throw new \DomainException('REVIEW: missing FAC044 reservation identity');
        }
        ksort($reserve,SORT_STRING);
        $p=['input'=>[
            'source_enrollment_id'=>$origin,'target_enrollment_id'=>$destination,
            'idempotency_key'=>$a['operation_key'],'uuid_operation'=>$a['uuid_operation'],
            'amount'=>intdiv($total,100).'.'.str_pad((string)($total%100),2,'0',STR_PAD_LEFT),
        ],'parts'=>$parts,'roots'=>$roots,'baseline'=>$baseline,'reserve_parts'=>$reserve,
            'decision'=>$split['decision']];
        if ($a['requires_invoice_scope']) {
            // The scope is part of BOTH independent SIF signatures and the
            // event digest, not a document identifier supplied by the UI.
            $proposal=$a['invoice_scope_proposal']??null;
            if (!is_array($proposal)||$total>$amounts['price']+$amounts['fee']||($a['fiscal_action']??null)!=='NONE')
                throw new \DomainException('REVIEW: missing resolved invoice scope or excess beyond issued destination price');
            $contract=TransitionalEnrollmentInvoiceScopePlan::writerContract($proposal,
                (new EnrollmentFundTransferPayloadBuilder())->build($p['input']));
            $actual=[];$actualRoots=[];
            foreach ($contract['children'] as $child) foreach ($child['parts'] as $lot=>$n) {
                $actual[$lot]=$n;$actualRoots[$lot]=$child['root'];
            }
            ksort($actualRoots,SORT_STRING);ksort($roots,SORT_STRING);
            TransitionalEnrollmentFundTransferGuard::assertSamePlan($parts,$actual);
            if ($roots!==$actualRoots) throw new \DomainException('REVIEW: scoped receipt roots differ');
            // Where a transfer and a return share a receipt, the manifest
            // must attest its whole pre-effect remaining amount, not merely
            // the selected debit. Reserved-only lots are checked under lock.
            foreach ($proposal['manifest']['lots'] as $lot=>$entry) {
                if ($entry['remaining_cents']!==$parts[$lot]+($reserve[$lot]??0))
                    throw new \DomainException('REVIEW: scoped receipt partition leaves an unapproved residual');
            }
            $p['invoice_scope_proposal']=$proposal;
            $p['invoice_destination_coverage']=self::invoiceCoverage($a,$p);
        } elseif (array_key_exists('invoice_scope_proposal',$a)||array_key_exists('invoice_coverage_mode',$a)) {
            throw new \DomainException('REVIEW: unexpected invoice scope');
        }
        return $p;
    }

    /** For an already issued replacement of receipts invoiced on payment,
     * V9 distinguishes the amount paid from the commercial course price.
     * Default existing approvals continue requiring full-price coverage.
     * An explicit independently signed RECEIVED_ONLY mode may cover just
     * the transferred receipt; the rest is not considered already invoiced.
     * The owner checks actual invoice flags/lines before any movement.
     */
    public static function invoiceCoverage(array $approval,array $partition):array
    {
        $mode=array_key_exists('invoice_coverage_mode',$approval)?$approval['invoice_coverage_mode']:'FULL_OBLIGATION';
        $price=$approval['amounts']['price']??null;
        $feePlan=TransitionalCourseChangeFiscalResolution::feePlan($approval);
        if ($feePlan!==null) $price=$feePlan['total'];
        $m=$partition['invoice_scope_proposal']['manifest']??[];
        $transferred=$m['amount_cents']??null;$reserve=$partition['reserve_parts']??null;
        if (!is_string($mode)||!in_array($mode,['FULL_OBLIGATION','RECEIVED_ONLY'],true)
            ||!is_int($price)||!is_int($transferred)||$price<=0||$transferred<=0||$transferred>$price
            ||!is_array($reserve)||($mode==='RECEIVED_ONLY'&&($transferred>=$price||$reserve!==[])))
            throw new \DomainException('REVIEW: invalid original invoice coverage');
        return ['mode'=>$mode,'destination_line_cents'=>$mode==='RECEIVED_ONLY'?$transferred:$price];
    }

    /** Compare both allocations against the same locked gross lot set.
     * The free total alone does not establish that each specific lot is free.
     */
    public static function assertSurplusPartition(array $p,array $source,array $view):void
    {
        $paid=$p['baseline'][$p['input']['source_enrollment_id']]['before_cents'];
        if (($view['status']??null)!=='CALCULATED' || ($view['reserved_cents']??null)!==0
            || ($view['available_cents']??null)!==$paid
            || ($source['ledger_cents']??null)!==$paid
            || ($source['web_cents']??null)!==$paid
            || !is_array($source['eligible_lots']??null)
            || !is_array($source['receipt_roots_by_lot']??null)
            || !is_array($view['available_by_lot']??null)) {
            throw new \DomainException('REVIEW: unreconciled surplus availability');
        }
        $combined=$p['reserve_parts'];
        foreach ($p['parts'] as $lot=>$n) {
            if (($source['receipt_roots_by_lot'][$lot]??null)!==$p['roots'][$lot])
                throw new \DomainException('REVIEW: changed receipt root');
            $combined[$lot]=($combined[$lot]??0)+$n;
        }
        foreach ($combined as $lot=>$n) {
            if ($n>($view['available_by_lot'][$lot]??0)
                || $n!==($source['eligible_lots'][$lot]??null))
                throw new \DomainException('REVIEW: surplus partition exceeds lot or leaves residual');
        }
        if (array_diff_key($source['eligible_lots'],$combined)!==[])
            throw new \DomainException('REVIEW: unallocated receipt lot');
    }

    /** Only the already approved source invoice may retain a scoped
     * return. Every residual cent remains attributed to its original lot;
     * FAC044 will independently validate any eventual refund/fiscal action.
     * This is a structural check of real locked receipt evidence, not a
     * decision to rectify/reissue an invoice or authorize a refund payment.
     */
    public static function assertScopedSurplusAttribution(array $partition,array $source):void
    {
        $reserve=$partition['reserve_parts'];
        if ($reserve===[]) return;
        $proposal=$partition['invoice_scope_proposal']??null;
        $invoice=$proposal['manifest']['source_invoice']??null;
        $attributions=$source['receipt_attributions_by_lot']??null;
        if (!self::uuid($invoice)||!is_array($attributions))
            throw new \DomainException('REVIEW: missing scoped surplus receipt evidence');
        foreach ($reserve as $lot=>$n) {
            $a=$attributions[$lot]??null;
            if (!is_array($a)||($a['current_invoice_uuid']??null)!==$invoice
                ||($a['remaining_cents']??null)!==$n+($partition['parts'][$lot]??0)
                ||!self::uuid($a['root_movement_uuid']??null)
                ||!self::uuid($a['uuid_payment']??null)||!self::uuid($a['uuid_factura']??null)
                ||!is_int($a['line_id']??null)||$a['line_id']<=0
                ||!is_int($a['root_enrollment_id']??null)||$a['root_enrollment_id']<=0)
                throw new \DomainException('REVIEW: surplus receipt outside original invoice scope');
        }
    }

    /** Execute the existing unscoped batch writer and PREPARE in the same SIF
     * transaction. The original durable baseline is required even on replay;
     * #2182 rechecks it against locked WEB for a new debit. No commit here.
     * A returned projection is NOT a completed course change: the owner must
     * commit SIF and recover the shared projection before academic completion.
     */
    public function transferApproved(PDO $sif, PDO $web, string $event, string $actor,
        int $origin, int $destination, callable $readApproved, array $evidenceProviders, array $audit, \Closure $allChannelProof): array
    {
        self::locked($sif,$web);
        if ($origin<1 || $destination<1 || $origin===$destination || !self::uuid($event)
            || trim($actor)==='' || ($audit['actor_id']??null)!==$actor) {
            throw new \DomainException('REVIEW: invalid course change identity');
        }
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $a=$readApproved($sif,$web,$event,$actor);
        self::locked($sif,$web);
        TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$event,$actor,$origin,$destination);
        TransitionalCourseChangeEventBinding::assertWebIdentity($sif,$web,$a,$origin,$destination);
        TransitionalCourseChangePaymentGate::assertLocked($sif,$web,$a,$allChannelProof,true);
        // Scope the exception to the already validated event and locked pair.
        $commercialEvidence=TransitionalCourseChangePaymentGate::commercialEvidence($web,$evidenceProviders,
            self::ordinaryOwnershipPolicy($sif,$web,$origin,$destination,$a,$allChannelProof),
            ['uuid_event'=>$event,'uuid_operation'=>$a['uuid_operation']??null,'replace_original_obligation'=>true]);
        $p=self::approvedTransfer($a,$event,$actor,$origin,$destination);
        $repo=new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator());
        if ($repo->findByIdempotencyKey($sif,$p['input']['idempotency_key'],true)!==null)
            throw new \DomainException('REVIEW: recover original transfer intent, do not repeat debit');
        if (isset($p['invoice_scope_proposal']))
            return $this->guard->transferScopedBatchAndPrepareProjectionInTransaction($sif,$web,$a,
                $p['baseline'],$audit,$commercialEvidence,self::ownershipContext($a,$origin,$destination));
        return $this->guard->transferBatchAndPrepareProjectionInTransaction($sif,$p['input'],
            $p['parts'],$p['roots'],$commercialEvidence,$p['baseline'],$audit,$web,
            self::ownershipContext($a,$origin,$destination));
    }

    /** New ordinary change with an excess to return or decide later.
     * Reserve BEFORE debit while WEB and the ledger agree, then call the same
     * writer and projector. Both writes share one outer savepoint.
     * FAC044 owns the pre-debit reservation command and case identity.
     * Its receiver delegates to the existing reserveDirect; no second store.
     * This entry is for a NEW monetary effect only. A committed retry must
     * recover the original journal; never create another hold.
     */
    public function transferWithSurplus(PDO $sif,PDO $web,string $event,string $actor,
        int $origin,int $destination,callable $readApproved,array $evidenceProviders,array $audit,\Closure $allChannelProof):array
    {
        self::locked($sif,$web);
        if ($origin<1 || $destination<1 || $origin===$destination || !self::uuid($event)
            || trim($actor)==='' || ($audit['actor_id']??null)!==$actor)
            throw new \DomainException('REVIEW: invalid course change identity');
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $a=$readApproved($sif,$web,$event,$actor);
        self::locked($sif,$web);
        TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$event,$actor,$origin,$destination);
        TransitionalCourseChangeEventBinding::assertWebIdentity($sif,$web,$a,$origin,$destination);
        TransitionalCourseChangePaymentGate::assertLocked($sif,$web,$a,$allChannelProof,true);
        // Scope the exception to the already validated event and locked pair.
        $commercialEvidence=TransitionalCourseChangePaymentGate::commercialEvidence($web,$evidenceProviders,
            self::ordinaryOwnershipPolicy($sif,$web,$origin,$destination,$a,$allChannelProof),
            ['uuid_event'=>$event,'uuid_operation'=>$a['uuid_operation']??null,'replace_original_obligation'=>true]);
        $p=self::approvedPartition($a,$event,$actor,$origin,$destination);
        if ($p['reserve_parts']===[]) throw new \DomainException('REVIEW: use ordinary transfer');
        $repo=new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator());
        if ($repo->findByIdempotencyKey($sif,$p['input']['idempotency_key'],true)!==null)
            throw new \DomainException('REVIEW: recover original transfer intent, do not reserve again');
        $projection=new TransitionalEnrollmentPaymentProjection();
        if ($projection->capturePreEffectBaseline($sif,$web,[$origin,$destination])!=$p['baseline'])
            throw new \DomainException('REVIEW: changed original WEB baseline');
        $queue=new PendingRefundCases($sif);
        $snapshot=new TransitionalEnrollmentFundSnapshot();
        $held=$queue->reservations($origin);
        $source=$snapshot->read($sif,$origin,$commercialEvidence,$destination,'COURSE_CHANGE');
        self::assertSurplusPartition($p,$source,PendingRefundCases::availabilityForLots($source,$held));
        if (isset($p['invoice_scope_proposal'])) self::assertScopedSurplusAttribution($p,$source);
        self::locked($sif,$web);
        $sp='course2007_surplus_'.bin2hex(random_bytes(8));
        if ($sif->exec('SAVEPOINT '.$sp)===false) throw new \RuntimeException('Course change savepoint unavailable');
        try {
            $case=(new PendingRefundCourseChange($sif))->reserveBeforeTransfer($event,$actor,$a,$commercialEvidence);
            $current=$queue->reservations($origin); ksort($current,SORT_STRING);
            if ($case!==$a['case_id'] || $current!==$p['reserve_parts'])
                throw new \DomainException('REVIEW: surplus reservation differs');
            // The same outer savepoint covers FAC044 and either writer.
            // A scoped return still uses the original exact invoice manifest.
            $context=self::ownershipContext($a,$origin,$destination);
            $result=isset($p['invoice_scope_proposal'])
                ?$this->guard->transferScopedBatchAndPrepareProjectionInTransaction($sif,$web,$a,
                    $p['baseline'],$audit,$commercialEvidence,$context)
                :$this->guard->transferBatchAndPrepareProjectionInTransaction($sif,$p['input'],
                    $p['parts'],$p['roots'],$commercialEvidence,$p['baseline'],$audit,$web,$context);
            if (($result['idempotency_reused']??null)!==false)
                throw new \DomainException('REVIEW: unexpected monetary replay');
            $current=$queue->reservations($origin); ksort($current,SORT_STRING);
            if ($current!==$p['reserve_parts'])
                throw new \DomainException('REVIEW: surplus reservation changed during transfer');
            self::locked($sif,$web);
            if ($sif->exec('RELEASE SAVEPOINT '.$sp)===false)
                throw new \RuntimeException('Course change savepoint release failed');
            return $result+['surplus_case_id'=>$case];
        } catch (\Throwable $e) {
            try {
                if (!$sif->inTransaction() || $sif->exec('ROLLBACK TO SAVEPOINT '.$sp)===false
                    || $sif->exec('RELEASE SAVEPOINT '.$sp)===false || !$sif->inTransaction())
                    throw new \RuntimeException('Course change rollback uncertain');
            } catch (\Throwable $cleanup) {
                $failure=new \Prisma\Sif\Exception\OwningTransactionRollbackRequired($e,$cleanup);
                \Prisma\Sif\Database\TransactionRollbackState::mark($sif,$failure);
                throw $failure;
            }
            throw $e;
        }
    }

    /** Recover the original committed monetary batch, including a surplus
     * transfer whose first response was lost. No call to reserveDirect and
     * never fall back to a new debit. The caller owns CURS/FLOW/WEB locks and
     * the transaction, and must reread the durable original approval.
     * This is monetary verification only, not FAC044 or academic completion.
     */
    public function inspectCommittedTransfer(PDO $sif,PDO $web,string $event,string $actor,
        int $origin,int $destination,callable $readApproved,array $evidenceProviders,array $audit,\Closure $allChannelProof,bool $academicHandoff=false,bool $closedOrigin=false,bool $academicAck=false):array
    {
        self::locked($sif,$web);
        if ($origin<1 || $destination<1 || $origin===$destination || !self::uuid($event)
            || trim($actor)==='' || ($audit['actor_id']??null)!==$actor)
            throw new \DomainException('REVIEW: invalid course change identity');
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $a=$readApproved($sif,$web,$event,$actor);
        self::locked($sif,$web);
        TransitionalCourseChangeEventBinding::assertLocked($sif,$a,$event,$actor,$origin,$destination,$academicHandoff,$academicAck);
        TransitionalCourseChangeEventBinding::assertWebIdentity($sif,$web,$a,$origin,$destination,false,$closedOrigin);
        TransitionalCourseChangePaymentGate::assertLocked($sif,$web,$a,$allChannelProof,false);
        // Recovery must never create a debit, even if an unexpected guard path asks for evidence.
        TransitionalCourseChangePaymentGate::commercialEvidence($web,$evidenceProviders);
        $commercialEvidence=static function():never {
            throw new \DomainException('REVIEW: committed recovery cannot authorize a new debit');
        };
        $p=self::approvedPartition($a,$event,$actor,$origin,$destination);
        $repo=new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator());
        // Under the existing FLOW locks, absence is not permission to retry
        // the debit. An uncertain commit requires reconciliation by its owner.
        if ($repo->findByIdempotencyKey($sif,$p['input']['idempotency_key'],true)===null)
            throw new \DomainException('REVIEW: original committed transfer missing');
        // The shared replay verifies the exact immutable batch/CONSUMES and
        // requires its existing PREPARE. It does not backfill or create holds.
        $context=self::ownershipContext($a,$origin,$destination)+['original_approval'=>$a,
            'academic_handoff'=>$academicHandoff,'academic_ack'=>$academicAck];
        $result=isset($p['invoice_scope_proposal'])
            ?$this->guard->transferScopedBatchAndPrepareProjectionInTransaction($sif,$web,$a,
                $p['baseline'],$audit,$commercialEvidence,$context,true)
            :$this->guard->transferBatchAndPrepareProjectionInTransaction($sif,$p['input'],
                $p['parts'],$p['roots'],$commercialEvidence,$p['baseline'],$audit,$web,$context);
        if (($result['idempotency_reused']??null)!==true || !is_array($result['projection']??null))
            throw new \DomainException('REVIEW: expected committed monetary replay');
        $plan=self::assertRecoveryPlan($p,$result['projection']);
        $journal=(new TransitionalEnrollmentPaymentProjection())->load($sif,$plan['operation']);
        if ($journal===null || $journal['plan']!==$plan)
            throw new \DomainException('REVIEW: original projection journal missing or changed');
        self::locked($sif,$web);
        if (!$journal['acknowledged'])
            self::assertPendingProjectionReservations($sif,$a,$p,$actor,$origin,$destination);
        return ['status'=>$journal['acknowledged']?'MONETARY_ACKNOWLEDGED':'PROJECTION_PENDING',
            'projection'=>$plan,'approval_scope'=>TransitionalCourseChangePaymentGate::scope($a,false),
            'surplus_case_id'=>$p['reserve_parts']!==[]?$a['case_id']:null];
    }

    /** Bind the shared canonical projection to the original approved
     * partition, not to the current WEB amounts or an arbitrary operation ID.
     * The shared guard already verifies the precise movement/lot membership.
     */
    public static function assertRecoveryPlan(array $partition,array $projection):array
    {
        $p=TransitionalEnrollmentPaymentProjection::normalizeStored($projection);
        $origin=$partition['input']['source_enrollment_id'];
        $destination=$partition['input']['target_enrollment_id'];
        $n=array_sum($partition['parts']);
        $expected=[];
        foreach ([$origin=>-$n,$destination=>$n] as $id=>$delta) {
            $base=$partition['baseline'][$id];
            $expected[$id]=['enrollment_id'=>$id,'idpag'=>$base['idpag'],
                'before_cents'=>$base['before_cents'],'after_cents'=>$base['before_cents']+$delta];
        }
        ksort($expected,SORT_NUMERIC);
        if ($p['kind']!=='TRANSFER' || $p['rows']!==array_values($expected))
            throw new \DomainException('REVIEW: projection differs from approved course change');
        return $p;
    }

    /** After the owner closes the inspection transaction, delegate WEB/ACK
     * recovery to #2182 on dedicated fresh sessions. Never recreate the batch.
     * $verified is the server-side result of inspectCommittedTransfer, never
     * an HTTP argument. The owner must reconcile FAC044 and academic state
     * independently before finalizing the course change.
     */
    public static function recoverCommittedProjection(PDO $sif,PDO $web,array $verified,
        array $audit,callable $readApproved,\Closure $allChannelProof):array
    {
        if (getenv('SIF_ENV')!=='development' || $sif===$web || $sif->inTransaction()
            || $web->inTransaction() || !in_array($verified['status']??null,
                ['PROJECTION_PENDING','MONETARY_ACKNOWLEDGED'],true)
            || !is_array($verified['projection']??null) || !is_array($verified['approval_scope']??null))
            throw new \LogicException('Fresh DEV recovery connections and verified intent required');
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($verified['projection']);
        $scope=$verified['approval_scope'];
        if ($plan['kind']!=='TRANSFER' || ($scope['new_effect']??null)!==false
            || !self::uuid($scope['event']??null) || !is_string($scope['actor']??null)
            || trim($scope['actor'])==='' || ($audit['actor_id']??null)!==$scope['actor']
            || !is_int($scope['origin']??null) || !is_int($scope['destination']??null)
            || $scope['origin']<=0 || $scope['destination']<=0 || $scope['origin']===$scope['destination'])
            throw new \DomainException('REVIEW: invalid original course change recovery');
        $projector=new TransitionalEnrollmentPaymentProjection();
        $state=$projector->load($sif,$plan['operation'],false);
        if ($state===null || $state['plan']!==$plan)
            throw new \DomainException('REVIEW: recovery journal changed');
        if (!array_key_exists('surplus_case_id',$verified))
            throw new \DomainException('REVIEW: missing original surplus identity');
        $case=$verified['surplus_case_id'];
        $result=$projector->recover($sif,$web,$plan['operation'],$audit,
            static function(PDO $s, PDO $w,array $lockedPlan) use ($plan,$scope,$readApproved,$allChannelProof,$case):bool {
                if ($lockedPlan!==$plan) return false;
                $a=$readApproved($s,$w,$scope['event'],$scope['actor']);
                self::locked($s,$w);
                TransitionalCourseChangeEventBinding::assertLocked($s,$a,$scope['event'],$scope['actor'],
                    $scope['origin'],$scope['destination']);
                TransitionalCourseChangeEventBinding::assertWebIdentity($s,$w,$a,$scope['origin'],$scope['destination']);
                $p=self::approvedPartition($a,$scope['event'],$scope['actor'],$scope['origin'],$scope['destination']);
                if (TransitionalCourseChangePaymentGate::scope($a,false)!==$scope
                    || self::assertRecoveryPlan($p,$lockedPlan)!==$lockedPlan)
                    throw new \DomainException('REVIEW: original course change approval changed during recovery');
                TransitionalCourseChangePaymentGate::assertLocked($s,$w,$a,$allChannelProof,false);
                $originalCase=self::assertPendingProjectionReservations($s,$a,$p,$scope['actor'],$scope['origin'],$scope['destination']);
                if ($originalCase!==$case)
                    throw new \DomainException('REVIEW: original surplus identity changed during recovery');
                return true;
            });
        if (($result['status']??null)!=='ACKNOWLEDGED' || ($result['operation']??null)!==$plan['operation'])
            throw new \DomainException('REVIEW: monetary ACK not verified');
        return ['status'=>'MONETARY_ACKNOWLEDGED','operation'=>$plan['operation'],
            'reused'=>$result['reused'],'surplus_case_id'=>$verified['surplus_case_id']??null];
    }

    /** Before the first shared WEB ACK, preserve the exact original
     * FAC044 partition, including absence of a destination commitment.
     * The existing FAC044 evidence reader verifies case/history/ACL; this
     * consumer neither creates nor releases a reservation.
     */
    private static function assertPendingProjectionReservations(PDO $sif,array $approval,array $partition,
        string $actor,int $origin,int $destination):?string
    {
        $proof=$partition['reserve_parts']===[]?null:
            TransitionalCourseChangeSurplusEvidence::locked($sif,$approval,$partition,$actor,$origin,$destination);
        $queue=new PendingRefundCases($sif);
        return self::assertRecoveryReservations($partition,$approval['case_id']??null,$proof,
            $queue->reservations($origin),$queue->reservations($destination));
    }

    /** Pure guard of the already approved partition; no monetary calculation. */
    public static function assertRecoveryReservations(array $partition,?string $case,?array $proof,
        array $originHeld,array $destinationHeld):?string
    {
        $reserved=$partition['reserve_parts']??null;
        if (!is_array($reserved)) throw new \DomainException('REVIEW: missing approved reservation partition');
        ksort($reserved,SORT_STRING);ksort($originHeld,SORT_STRING);
        if ($originHeld!==$reserved||$destinationHeld!==[])
            throw new \DomainException('REVIEW: reservation changed before projection ACK');
        if ($reserved===[]) {
            if ($proof!==null) throw new \DomainException('REVIEW: unexpected FAC044 proof');
            return null;
        }
        if (!self::uuid($case)||$proof===null||($proof['case_id']??null)!==$case
            ||($proof['version']??null)!==1||($proof['lots']??null)!==$reserved
            ||($proof['reserved_cents']??null)!==array_sum($reserved))
            throw new \DomainException('REVIEW: original FAC044 reservation proof differs');
        return $case;
    }

    /** FAC044 owns the case and own reservation, never the selection reader.
     * Only the independently approved lot selection is supplied by the
     * private caller. This is REVIEW only until the atomic writer exists.
     */
    public static function massCancellationPlan(PDO $sif, PDO $web, int $origin, int $destination,
        string $edition, string $event, int $version, string $actor, callable $readApprovedSelection,
        array $evidenceProviders): array
    {
        return self::massCancellationHandoff($sif,$web,$origin,$destination,$edition,$event,$version,
            $actor,$readApprovedSelection,$evidenceProviders)['plan'];
    }

    private static function massCancellationHandoff(PDO $sif, PDO $web, int $origin, int $destination,
        string $edition, string $event, int $version, string $actor, callable $readApprovedSelection,
        array $evidenceProviders):array
    {
        self::locked($sif,$web);
        if ($origin<1 || $destination<1 || $origin===$destination || $version<1
            || !self::uuid($event) || trim($actor)==='')
            throw new \DomainException('REVIEW: invalid cancellation identity');
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $projector=new TransitionalEnrollmentPaymentProjection();
        $projector->assertNoPending($sif,[$origin,$destination]);
        $queue=new PendingRefundCases($sif);
        if (!is_callable([$queue,'lockedCourseCancellation']))
            throw new \LogicException('FAC044 locked cancellation handoff unavailable');
        $handoff=$queue->lockedCourseCancellation($edition,$origin,$event,$version,$actor);
        $held=$queue->reservations($origin);
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);$rows=[];
        foreach ($ids as $id) $rows[$id]=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        $from=$rows[$origin];$to=$rows[$destination];
        if ($from['state']!=='X'||$to['state']!=='0'||$to['payment_cents']!==0
            ||$from['idpag']===$to['idpag']||($to['price_cents']??0)<=0)
            throw new \DomainException('REVIEW: cancelled origin or staged destination changed');
        $academic=self::lockedMassAcademicIdentity($web,$rows,$origin,$destination);
        self::assertMassEdition($edition,$academic);
        $scope=TransitionalMassCourseChangeSelection::scope($handoff,$edition,$event,$version,$actor,$from,$to)
            +['academic_identity'=>$academic];
        // #2188 owns the persisted authorization. Use its original reader
        // contract, not the selection reader or a synthetic reconstruction.
        $readProducer=$evidenceProviders['cancellation_approval']??null;
        if (!$readProducer instanceof \Closure)
            throw new \LogicException('Original cancellation approval reader required');
        $scope['producer_approval_sha256']=TransitionalMassCourseChangeSelection::producerApprovalDigest(
            $scope,$handoff['own'],$readProducer($sif,$origin,$edition));
        self::locked($sif,$web);
        TransitionalMassCourseChangeSelection::assertBaseline($scope,
            $projector->capturePreEffectBaseline($sif,$web,$ids),$queue->reservations($destination));
        // Bind the independent selection to the original confirmed receipts,
        // invoice attribution, protection and ALL reservations, not just
        // the identifiers of the lots belonging to the current case.
        // REVIEW-only evidence: bind to the persisted cancellation approval
        // and locked staged pair. Selection approval remains mandatory below.
        $commercialEvidence=TransitionalCourseChangePaymentGate::commercialEvidence($web,$evidenceProviders,null,null,
            static function(PDO $lockedSif,PDO $lockedWeb,array $source,array $target)
                use ($sif,$web,$from,$to,$scope,$handoff,$readProducer,$origin,$edition,$queue,$event,$version,$actor,$held):bool {
                if ($lockedSif!==$sif || $lockedWeb!==$web
                    || !$sif->inTransaction() || !$web->inTransaction()
                    || $source!==$from || $target!==$to
                    || $queue->lockedCourseCancellation($edition,$origin,$event,$version,$actor)!==$handoff
                    || $queue->reservations($origin)!==$held) return false;
                return TransitionalMassCourseChangeSelection::producerApprovalDigest(
                    $scope,$handoff['own'],$readProducer($sif,$origin,$edition))===$scope['producer_approval_sha256']
                    && $sif->inTransaction() && $web->inTransaction();
            });
        $snapshot=new TransitionalEnrollmentFundSnapshot();
        $source=$snapshot->read($sif,$origin,$commercialEvidence,$destination,'COURSE_CHANGE_REVIEW');
        $view=PendingRefundCases::availabilityForLots($source,$held);
        $scope['economic_sha256']=self::massEconomicDigest($source,$view,$held);
        self::locked($sif,$web);
        $approved=$readApprovedSelection($sif,$web,$scope);
        self::locked($sif,$web);
        $selection=TransitionalMassCourseChangeSelection::validate($scope,$handoff['own'],$approved);
        if (TransitionalMassCourseChangeSelection::producerApprovalDigest(
            $scope,$handoff['own'],$readProducer($sif,$origin,$edition))!==$scope['producer_approval_sha256'])
            throw new \DomainException('REVIEW: original cancellation approval changed');
        self::locked($sif,$web);
        // Re-read the canonical case, not a caller-provided version or lot list.
        if ($queue->lockedCourseCancellation($edition,$origin,$event,$version,$actor)!==$handoff
            ||$queue->reservations($origin)!==$held)
            throw new \DomainException('REVIEW: reservation changed during approval');
        $source=$snapshot->read($sif,$origin,$commercialEvidence,$destination,'COURSE_CHANGE_REVIEW');
        $view=PendingRefundCases::availabilityForLots($source,$held);
        if (self::massEconomicDigest($source,$view,$held)!==$scope['economic_sha256'])
            throw new \DomainException('REVIEW: cancellation economic evidence changed during approval');
        // Independent readers must not silently change the approved rows or holds.
        self::locked($sif,$web);
        foreach ($ids as $id) {
            if (TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id)!==$rows[$id])
                throw new \DomainException('REVIEW: cancellation enrollment changed during evidence');
        }
        if ($queue->lockedCourseCancellation($edition,$origin,$event,$version,$actor)!==$handoff
            ||$queue->reservations($origin)!==$held)
            throw new \DomainException('REVIEW: cancellation reservation changed during evidence');
        TransitionalMassCourseChangeSelection::assertBaseline($scope,
            $projector->capturePreEffectBaseline($sif,$web,$ids),$queue->reservations($destination));
        if (self::lockedMassAcademicIdentity($web,$rows,$origin,$destination)!==$academic)
            throw new \DomainException('REVIEW: cancellation academic identity changed during evidence');
        $plan=TransitionalMassCancellationFundPlan::resolution($edition,$origin,$event,$handoff['case'],$version,
            $source,$view,$held,$handoff['own'],'TRANSFER',$selection['selected'],$destination,$selection['retention_agreed']);
        return compact('plan','scope','handoff','source','held','rows','selection');
    }

    /** Private economic owner for a direct CUR-010 cancellation reserve.
     * The caller must stage the destination and hold every existing CURS/FLOW/
     * WEB mutex; the independently signed approval is read here, not passed
     * from the UI. No generic debit, delivery, fiscal writer or WEB mutation.
     * The separate projector consumes the immutable PREPARE after commit.
     */
    public function transferMassCancellationApproved(PDO $sif,PDO $web,int $origin,int $destination,
        string $edition,string $cancellationEvent,int $version,string $actor,string $operationKey,
        array $evidenceProviders,array $audit,\Closure $allChannelProof):array
    {
        self::locked($sif,$web);
        if (($audit['actor_id']??null)!==$actor||preg_match('/^cc2007:[a-f0-9]{48}$/D',$operationKey)!==1)
            throw new \DomainException('REVIEW: invalid cancellation transfer identity');
        self::assertMassMutexes($sif,$web,$origin,$destination);
        return TransitionalCourseChangeOriginalApproval::withCurrent($operationKey,$actor,
            function(\Closure $read)use($sif,$web,$origin,$destination,$edition,$cancellationEvent,$version,$actor,$operationKey,$evidenceProviders,$audit,$allChannelProof):array {
                $a=$read($sif,$web,$operationKey,$actor);$digest=TransitionalCourseChangeEventBinding::digest($a);
                if (($a['approved']??null)!==true||($a['origin']??null)!==$origin||($a['destination']??null)!==$destination
                    ||($a['fiscal_resolved']??null)!==true||($a['fiscal_action']??null)!=='NONE'
                    ||($a['requires_invoice_scope']??null)!==false||array_key_exists('invoice_scope_proposal',$a)
                    ||!is_string($a['fiscal_evidence_ref']??null)||trim($a['fiscal_evidence_ref'])===''
                    ||strlen($a['fiscal_evidence_ref'])>160||($a['fee_cents']??null)!==0
                    ||!self::uuid($a['uuid_operation']??null)||$a['uuid_operation']===$cancellationEvent
                    ||!is_string($a['actor_name']??null)||trim($a['actor_name'])===''
                    ||!is_array($a['mass_selection']??null))
                    throw new \DomainException('REVIEW: missing signed cancellation transfer approval');
                $h=self::massCancellationHandoff($sif,$web,$origin,$destination,$edition,$cancellationEvent,$version,$actor,
                    static fn(PDO $s,PDO $w,array $scope):array=>$read($s,$w,$operationKey,$actor)['mass_selection'],
                    $evidenceProviders);
                $selection=$h['selection']['selected'];$plan=$h['plan'];$scope=$h['scope'];
                if (($plan['reason']??null)!=='RESERVED_TRANSFER_HANDOFF_NOT_WIRED'
                    ||($plan['selected_cents']??0)!==array_sum($selection)
                    ||$plan['selected_cents']>$scope['destination_price_cents']
                    ||$h['selection']['retention_agreed']!==false)
                    throw new \DomainException('REVIEW: cancellation transfer requires a distinct retention/fiscal decision');
                $roots=array_intersect_key($h['source']['receipt_roots_by_lot'],$selection);
                $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,[$origin,$destination]);
                TransitionalMassCourseChangeSelection::assertBaseline($scope,$baseline,[]);
                $context=['uuid_event'=>$cancellationEvent,'uuid_operation'=>$a['uuid_operation'],
                    'authorization_ref'=>'uc071-mass:'.$digest,'source_enrollment_id'=>$origin,'destination_enrollment_id'=>$destination,
                    'source_idpag'=>$scope['origin_idpag'],'destination_idpag'=>$scope['destination_idpag']];
                $channelScope=['event'=>$cancellationEvent,'actor'=>$actor,'origin'=>$origin,'destination'=>$destination,
                    'origin_idpag'=>$scope['origin_idpag'],'destination_idpag'=>$scope['destination_idpag'],
                    'approval_sha256'=>$digest,'new_effect'=>true];
                $fence=static function()use($sif,$web,$origin,$destination,$channelScope,$allChannelProof,$h):void {
                    self::assertMassMutexes($sif,$web,$origin,$destination);
                    foreach ($h['rows'] as $id=>$row)
                        if (TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id)!==$row)
                            throw new \DomainException('REVIEW: mass cancellation row changed');
                    self::assertMassPaymentFence($sif,$web,$channelScope,$allChannelProof);
                };
                $fence();
                $owner=static function(PDO $s,PDO $w,array $source,array $target)use($sif,$web,$h,$origin,$destination,
                    $fence,$read,$operationKey,$actor,$digest,$context,$evidenceProviders,$scope):?array {
                    if ($s!==$sif||$w!==$web||$source!==$h['rows'][$origin]||$target!==$h['rows'][$destination]
                        ||TransitionalCourseChangeEventBinding::digest($read($s,$w,$operationKey,$actor))!==$digest
                        ||TransitionalMassCourseChangeSelection::producerApprovalDigest($scope,$h['handoff']['own'],
                            $evidenceProviders['cancellation_approval']($s,$origin,$scope['edition']))!==$scope['producer_approval_sha256'])
                        return null;
                    $fence();
                    return ['operation'=>'COURSE_CHANGE','authorized'=>true]+$context;
                };
                $commercial=TransitionalCourseChangePaymentGate::commercialEvidence($web,$evidenceProviders,$owner,
                    ['uuid_event'=>$cancellationEvent,'uuid_operation'=>$a['uuid_operation']]);
                $queue=new PendingRefundCases($sif);
                return $queue->transferOwnCourseCancellation($edition,$origin,$cancellationEvent,$version,$actor,$a['actor_name'],
                    $destination,$operationKey,$a['uuid_operation'],$digest,$selection,$roots,$baseline,$h['source']['eligible_lots'],
                    function(PDO $db,array $payload,array $partition)use($sif,$web,$selection,$roots,$baseline,$audit,$commercial,$context,$fence):array {
                        if ($db!==$sif||$partition['selected_by_lot']!==$selection)
                            throw new \DomainException('REVIEW: changed cancellation partition');
                        $fence();
                        $result=$this->guard->transferBatchAndPrepareProjectionInTransaction($db,$payload,$selection,$roots,
                            $commercial,$baseline,$audit,$web,$context);
                        $fence();
                        return $result;
                    });
            });
    }

    /** Recover only a committed mass-transfer PREPARE. A missing/stale
     * anchor is not a NEW attempt. Fresh sessions remain owned by the shared
     * absolute-target projector; no academic, PAY issuance or email action. */
    public static function recoverMassCancellationProjection(PDO $sif,PDO $web,string $operationKey,string $actor,
        array $audit,\Closure $allChannelProof):array
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||$sif->inTransaction()||$web->inTransaction()
            ||($audit['actor_id']??null)!==$actor||preg_match('/^cc2007:[a-f0-9]{48}$/D',$operationKey)!==1)
            throw new \LogicException('Fresh DEV recovery connections required');
        foreach (['sif'=>$sif,'web'=>$web] as $kind=>$db) {
            if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
                ||$db->query('SELECT DATABASE()')->fetchColumn()!==$kind.'_dev')
                throw new \LogicException('Dedicated DEV recovery connections required');
        }
        return TransitionalCourseChangeOriginalApproval::withCurrent($operationKey,$actor,
            static function(\Closure $read)use($sif,$web,$operationKey,$actor,$audit,$allChannelProof):array {
                // Initial inspection is read only; acquire the actual locks
                // again in the shared projector before the first WEB effect.
                try {
                    if (!$sif->beginTransaction()||!$web->beginTransaction())
                        throw new \RuntimeException('Cancellation recovery inspection transaction unavailable');
                    $a=$read($sif,$web,$operationKey,$actor);
                    $verified=self::inspectMassCommitted($sif,$web,$a,$operationKey,$actor);
                } finally {
                    if ($web->inTransaction()) $web->rollBack();
                    if ($sif->inTransaction()) $sif->rollBack();
                }
                $plan=$verified['projection'];$scope=$verified['approval_scope'];
                if ($verified['status']==='MONETARY_ACKNOWLEDGED') return $verified+['reused'=>true];
                $result=(new TransitionalEnrollmentPaymentProjection())->recover($sif,$web,$plan['operation'],$audit,
                    static function(PDO $s,PDO $w,array $lockedPlan)use($read,$operationKey,$actor,$scope,$plan,$allChannelProof):bool {
                        if ($lockedPlan!==$plan) return false;
                        $a=$read($s,$w,$operationKey,$actor);
                        $v=self::inspectMassCommitted($s,$w,$a,$operationKey,$actor);
                        if ($v['approval_scope']!==$scope||$v['projection']!==$plan||$v['status']!=='PROJECTION_PENDING')
                            return false;
                        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($w,$scope['origin']);
                        $target=TransitionalEnrollmentCommercialEvidence::lockedIndividual($w,$scope['destination']);
                        if ($source['state']!=='X'||$target['state']!=='0'
                            ||$target['price_cents']!==$a['mass_selection']['scope']['destination_price_cents']) return false;
                        // Shared projector already owns CURS/FLOW/WEB-row
                        // locks; independent proof must cover every remaining
                        // payment writer rather than invent a lock or lease.
                        self::assertMassPaymentFence($s,$w,$scope,$allChannelProof,false);
                        return true;
                    });
                if (($result['status']??null)!=='ACKNOWLEDGED'||($result['operation']??null)!==$plan['operation'])
                    throw new \DomainException('REVIEW: cancellation projection ACK unavailable');
                return array_replace($verified,['status'=>'MONETARY_ACKNOWLEDGED','reused'=>$result['reused']]);
            });
    }

    private static function inspectMassCommitted(PDO $sif,PDO $web,array $approval,string $key,string $actor):array
    {
        self::locked($sif,$web);
        $mass=$approval['mass_selection']??null;$scope=$mass['scope']??null;
        $origin=$approval['origin']??null;$destination=$approval['destination']??null;
        if (!is_int($origin)||!is_int($destination)||$origin<1||$destination<1||$origin===$destination
            ||($approval['approved']??null)!==true||($approval['fiscal_resolved']??null)!==true
            ||($approval['fiscal_action']??null)!=='NONE'||($approval['requires_invoice_scope']??null)!==false
            ||!self::uuid($approval['uuid_operation']??null)||!is_array($mass)||!is_array($scope)
            ||($mass['approved']??null)!==true||($mass['retention_agreed']??null)!==false
            ||($scope['actor']??null)!==$actor||($scope['origin']??null)!==$origin||($scope['destination']??null)!==$destination
            ||!self::uuid($scope['case_id']??null)||!self::uuid($scope['event']??null)||$scope['event']===$approval['uuid_operation']
            ||!is_int($scope['version']??null)||$scope['version']<1||!is_string($scope['edition']??null)
            ||!is_array($mass['selected']??null)||$mass['selected']===[])
            throw new \DomainException('REVIEW: original cancellation recovery approval missing');
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);$rows=[];
        foreach ($ids as $id) $rows[$id]=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        $academic=self::lockedMassAcademicIdentity($web,$rows,$origin,$destination);
        self::assertMassEdition($scope['edition'],$academic);
        if (TransitionalCourseChangeEventBinding::digest(['academic'=>$academic])
            !==TransitionalCourseChangeEventBinding::digest(['academic'=>$scope['academic_identity']??null])
            ||$rows[$origin]['idpag']!==($scope['origin_idpag']??null)||$rows[$destination]['idpag']!==($scope['destination_idpag']??null))
            throw new \DomainException('REVIEW: original cancellation academic identity changed');
        $baseline=[$origin=>['idpag'=>$scope['origin_idpag'],'before_cents'=>$scope['origin_paid_cents']],
            $destination=>['idpag'=>$scope['destination_idpag'],'before_cents'=>0]];
        $digest=TransitionalCourseChangeEventBinding::digest($approval);
        $result=(new PendingRefundCases($sif))->inspectOwnCourseCancellationTransfer($scope['edition'],$origin,$scope['event'],
            $scope['version'],$actor,$destination,$key,$approval['uuid_operation'],$digest,$scope['case_id'],$mass['selected'],$baseline);
        return $result+['approval_scope'=>['event'=>$scope['event'],'actor'=>$actor,'origin'=>$origin,'destination'=>$destination,
            'origin_idpag'=>$scope['origin_idpag'],'destination_idpag'=>$scope['destination_idpag'],
            'approval_sha256'=>$digest,'new_effect'=>false]];
    }

    private static function assertMassMutexes(PDO $sif,PDO $web,int $origin,int $destination):void
    {
        self::locked($sif,$web);
        foreach (TransitionalCourseChangeOwner::lockPlan($origin,$destination) as [$kind,$name]) {
            $db=$kind==='sif'?$sif:$web;
            $q=$db->prepare('SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)');
            if (!$q->execute([$name])||(int)$q->fetchColumn()!==1)
                throw new \DomainException('REVIEW: missing cancellation transfer mutex');
        }
    }

    private static function assertMassPaymentFence(PDO $sif,PDO $web,array $scope,\Closure $proof,bool $requireOwnerMutexes=true):void
    {
        $q=$sif->prepare("SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,REASON_CODE,ACTOR_ID FROM payment_link_source_block
            WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND (SOURCE_ID=? OR IDPAG=?) LIMIT 3 FOR UPDATE");
        $q->execute([(string)$scope['origin'],$scope['origin_idpag']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1||$rows[0]['SOURCE_TYPE']!=='CURS'||(string)$rows[0]['SOURCE_ID']!==(string)$scope['origin']
            ||(string)$rows[0]['IDPAG']!==(string)$scope['origin_idpag']||$rows[0]['REASON_CODE']!=='WITHDRAWAL'
            ||trim((string)$rows[0]['ACTOR_ID'])==='')
            throw new \DomainException('REVIEW: original cancellation PAY revocation missing');
        $repo=new \Prisma\Sif\Repository\RedsysPaymentIntentRepository();
        foreach (['origin','destination'] as $side) foreach (['CURS','USOC_ALUMNE'] as $type) {
            if ($repo->findUnnotifiedBySource($sif,$type,(string)$scope[$side],true,null,true)!==[]
                ||$repo->findUnnotifiedByIdpag($sif,$type,$scope[$side.'_idpag'],true,true)!==[])
                throw new \DomainException('REVIEW: unresolved cancellation payment order');
        }
        $q=$sif->prepare("SELECT UUID_INTENT FROM redsys_payment_intent
            WHERE (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) OR IDPAG=? LIMIT 1 FOR UPDATE");
        $q->execute([(string)$scope['destination'],$scope['destination_idpag']]);
        if ($q->fetchColumn()!==false) throw new \DomainException('REVIEW: cancellation destination checkout exists');
        TransitionalCourseChangePaymentGate::assertChannelProof($scope,$proof($sif,$web,$scope));
        if ($requireOwnerMutexes) self::assertMassMutexes($sif,$web,$scope['origin'],$scope['destination']);
        else self::locked($sif,$web);
    }

    /** Bind actual WEB editions and student under the existing locks.
     * FAC044 still owns its opaque edition key. No raw DNI leaves this helper.
     */
    private static function lockedMassAcademicIdentity(PDO $web,array $moneyRows,int $origin,int $destination):array
    {
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);$rows=[];
        foreach ($ids as $id) {
            $q=$web->prepare('SELECT ID,IDPAG,ANY,MES,CURS,DNI FROM inscripcions WHERE ID=? FOR UPDATE');
            if (!$q||!$q->execute([$id])) throw new \RuntimeException('Academic identity unavailable');
            $result=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($result)!==1) throw new \DomainException('REVIEW: missing academic identity');
            $rows[$id]=$result[0];
        }
        return self::massAcademicIdentity($moneyRows,$rows,$origin,$destination);
    }

    /** Pure binding used by the private planner and regression tests. */
    public static function massAcademicIdentity(array $moneyRows,array $rows,int $origin,int $destination):array
    {
        if ($origin<1||$destination<1||$origin===$destination||count($rows)!==2)
            throw new \DomainException('REVIEW: invalid academic identity scope');
        $identity=[];$documents=[];
        foreach ([$origin,$destination] as $id) {
            $row=$rows[$id]??null;
            $idpag=$moneyRows[$id]['idpag']??null;
            if (!is_array($row)||!is_int($idpag)||$idpag<1
                ||(string)($row['ID']??'')!==(string)$id
                ||(string)($row['IDPAG']??'')!==(string)$idpag
                ||(!is_int($row['ANY']??null)&&!is_string($row['ANY']??null))
                ||preg_match('/^[0-9]{4}$/D',(string)$row['ANY'])!==1
                ||!is_string($row['MES']??null)||trim($row['MES'])===''
                ||!is_string($row['CURS']??null)||trim($row['CURS'])===''
                ||!is_string($row['DNI']??null)||trim($row['DNI'])==='')
                throw new \DomainException('REVIEW: invalid academic enrollment identity');
            $identity[$id]=['enrollment_id'=>$id,'idpag'=>$idpag,
                'edition'=>[(int)$row['ANY'],$row['MES'],$row['CURS']]];
            $documents[$id]=$row['DNI'];
        }
        if ($documents[$origin]!==$documents[$destination])
            throw new \DomainException('REVIEW: different academic student');
        ksort($identity,SORT_NUMERIC);
        return ['origin_edition'=>$identity[$origin]['edition'],
            'destination_edition'=>$identity[$destination]['edition'],
            'identity_sha256'=>hash('sha256',json_encode([$identity,$documents[$origin]],JSON_THROW_ON_ERROR))];
    }

    /** CUR-010 #2193 freezes the producer edition as YYYY:MM:CURS.
     * FAC044 uses that exact opaque string for its case origin key.
     * A matching case alone is insufficient if WEB now points elsewhere.
     * No aliases, normalization or fallback to another cancellation.
     */
    public static function assertMassEdition(string $edition,array $identity):void
    {
        $keys=[];
        foreach (['origin_edition','destination_edition'] as $field) {
            $parts=$identity[$field]??null;
            if (!is_array($parts)||!array_is_list($parts)||count($parts)!==3
                ||!is_int($parts[0])||$parts[0]<2000||$parts[0]>2099
                ||!is_string($parts[1])||!preg_match('/^(0[1-9]|1[0-2])$/D',$parts[1])
                ||!is_string($parts[2])||!preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$parts[2]))
                throw new \DomainException('REVIEW: unsupported CUR-010 edition identity');
            $keys[]=implode(':',$parts);
        }
        if ($edition!==$keys[0]||$keys[0]===$keys[1])
            throw new \DomainException('REVIEW: cancellation edition mismatch or identical destination edition');
    }

    /** Digest canonical server evidence without interpreting fiscal coverage.
     * The shared planner still owns reconciliation and lot attribution checks.
     * A changed receipt, invoice scope, protection or foreign hold invalidates
     * the original selection, even if the aggregate amounts are unchanged.
     */
    public static function massEconomicDigest(array $source,array $view,array $held):string
    {
        if (($view['status']??null)!=='CALCULATED'
            ||($source['receipts_verified']??null)!==true
            ||($source['owner_verified']??null)!==true
            ||!is_array($source['eligible_lots']??null)
            ||!is_array($source['receipt_roots_by_lot']??null)
            ||!is_array($source['receipt_attributions_by_lot']??null))
            throw new \DomainException('REVIEW: cancellation economic evidence unavailable');
        return TransitionalCourseChangeEventBinding::digest([
            'source'=>$source,'availability'=>$view,'held'=>$held,
        ]);
    }

    private static function locked(PDO $sif, PDO $web): void
    {
        if (getenv('SIF_ENV')!=='development' || $sif===$web || !$sif->inTransaction()
            || !$web->inTransaction() || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV SIF and WEB transactions required');
    }

    private static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }
}
