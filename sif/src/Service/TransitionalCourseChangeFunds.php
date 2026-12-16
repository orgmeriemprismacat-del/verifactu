<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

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
        if ($origin<1 || $destination<1 || $origin===$destination || trim($actor)===''
            || ($a['event']??null)!==$event || !self::uuid($event) || ($a['actor']??null)!==$actor
            || ($a['origin']??null)!==$origin || ($a['destination']??null)!==$destination
            || ($a['origin_kind']??null)!=='COURSE_CHANGE'
            || ($a['approved']??null)!==true || ($a['fiscal_resolved']??null)!==true
            || ($a['requires_invoice_scope']??null)!==false || !is_bool($a['consent']??null)
            || !is_array($a['amounts']??null) || !is_array($a['parts']??null)
            || !is_array($a['roots']??null) || !is_array($a['baseline']??null)
            || !is_string($a['operation_key']??null) || trim($a['operation_key'])!==$a['operation_key']
            || $a['operation_key']==='' || strlen($a['operation_key'])>160
            || preg_match('/[\x00-\x1f\x7f]/',$a['operation_key'])
            || !self::uuid($a['uuid_operation']??null)) {
            throw new \DomainException('REVIEW: missing approved course change handoff');
        }
        $amounts=$a['amounts'];
        $split=PendingRefundCourseChange::split($amounts,$a['consent']);
        // Management fees require their own authorized allocation and scope.
        if ($amounts['fee']!==0 || $amounts['paid']<=0 || $amounts['price']<=0) {
            throw new \DomainException('REVIEW: fee or unsupported amount');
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
        return ['input'=>[
            'source_enrollment_id'=>$origin,'target_enrollment_id'=>$destination,
            'idempotency_key'=>$a['operation_key'],'uuid_operation'=>$a['uuid_operation'],
            'amount'=>intdiv($total,100).'.'.str_pad((string)($total%100),2,'0',STR_PAD_LEFT),
        ],'parts'=>$parts,'roots'=>$roots,'baseline'=>$baseline,'reserve_parts'=>$reserve,
            'decision'=>$split['decision']];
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

    /** Execute the existing unscoped batch writer and PREPARE in the same SIF
     * transaction. The original durable baseline is required even on replay;
     * #2182 rechecks it against locked WEB for a new debit. No commit here.
     * A returned projection is NOT a completed course change: the owner must
     * commit SIF and recover the shared projection before academic completion.
     */
    public function transferApproved(PDO $sif, PDO $web, string $event, string $actor,
        int $origin, int $destination, callable $readApproved, callable $commercialEvidence, array $audit): array
    {
        self::locked($sif,$web);
        if ($origin<1 || $destination<1 || $origin===$destination || !self::uuid($event)
            || trim($actor)==='' || ($audit['actor_id']??null)!==$actor) {
            throw new \DomainException('REVIEW: invalid course change identity');
        }
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $a=$readApproved($sif,$web,$event,$actor);
        self::locked($sif,$web);
        $p=self::approvedTransfer($a,$event,$actor,$origin,$destination);
        return $this->guard->transferBatchAndPrepareProjectionInTransaction($sif,$p['input'],
            $p['parts'],$p['roots'],$commercialEvidence,$p['baseline'],$audit,$web);
    }

    /** New ordinary change with an excess to return or decide later.
     * Reserve BEFORE debit while WEB and the ledger agree, then call the same
     * writer and projector. Both writes share one outer savepoint.
     * Do not use the post-transfer FAC044 receiver (it assumes a reconciled
     * WEB residual and retained money at origin). reserveDirect is its
     * existing canonical reservation API, not a second reservation store.
     * This entry is for a NEW monetary effect only. A committed retry must
     * recover the original journal; never create another hold.
     */
    public function transferWithSurplus(PDO $sif,PDO $web,string $event,string $actor,
        int $origin,int $destination,callable $readApproved,callable $commercialEvidence,array $audit):array
    {
        self::locked($sif,$web);
        if ($origin<1 || $destination<1 || $origin===$destination || !self::uuid($event)
            || trim($actor)==='' || ($audit['actor_id']??null)!==$actor)
            throw new \DomainException('REVIEW: invalid course change identity');
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        $a=$readApproved($sif,$web,$event,$actor);
        self::locked($sif,$web);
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
        $source=$snapshot->read($sif,$origin,$commercialEvidence,$destination);
        self::assertSurplusPartition($p,$source,PendingRefundCases::availabilityForLots($source,$held));
        $lots=[];
        foreach ($p['reserve_parts'] as $lot=>$n) $lots[$lot]=['enrollment_id'=>$origin,'cents'=>$n];
        $display=$a['display'];
        unset($display['notes']);
        $display['origin']='Canvi de curs';
        $display['kept_at_origin_cents']=0;
        $display['destination_enrollment_id']=$destination;
        ksort($display,SORT_STRING);
        self::locked($sif,$web);
        $sp='course2007_surplus_'.bin2hex(random_bytes(8));
        if ($sif->exec('SAVEPOINT '.$sp)===false) throw new \RuntimeException('Course change savepoint unavailable');
        try {
            $case=$queue->reserveDirect($a['case_id'],'CANVI:'.$event,$actor,$a['actor_name'],$display,
                $lots,$a['grants'],$p['decision'],$commercialEvidence);
            $current=$queue->reservations($origin); ksort($current,SORT_STRING);
            if ($case!==$a['case_id'] || $current!==$p['reserve_parts'])
                throw new \DomainException('REVIEW: surplus reservation differs');
            $result=$this->guard->transferBatchAndPrepareProjectionInTransaction($sif,$p['input'],
                $p['parts'],$p['roots'],$commercialEvidence,$p['baseline'],$audit,$web);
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
                throw new \RuntimeException('Rollback owning SIF transaction required',0,$e);
            }
            throw $e;
        }
    }

    /** Existing mass-cancellation case, never infer from X or the #2179 summary.
     * FAC044 supplies the locked case/version and its own per-lot reservation.
     * This is the shared REVIEW proposal only, not a way to consume the hold.
     */
    public static function massCancellationPlan(PDO $sif, PDO $web, int $origin, int $destination,
        string $edition, string $event, int $version, callable $readApprovedCase,
        callable $commercialEvidence): array
    {
        self::locked($sif,$web);
        if ($origin<1 || $destination<1 || $origin===$destination || $version<1)
            throw new \DomainException('REVIEW: invalid cancellation identity');
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin,$destination]);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$origin,$destination]);
        $held=(new PendingRefundCases($sif))->reservations($origin);
        $a=$readApprovedCase($sif,$web,$edition,$event,$origin,$destination,$version);
        self::locked($sif,$web);
        if (($a['approved']??null)!==true || !is_array($a['case']??null)
            || !is_array($a['own']??null) || !is_array($a['selected']??null)
            || !is_bool($a['retention_agreed']??null))
            throw new \DomainException('REVIEW: missing FAC044 case handoff');
        $source=(new TransitionalEnrollmentFundSnapshot())->read($sif,$origin,$commercialEvidence,$destination);
        $view=PendingRefundCases::availabilityForLots($source,$held);
        return TransitionalMassCancellationFundPlan::resolution($edition,$origin,$event,$a['case'],$version,
            $source,$view,$held,$a['own'],'TRANSFER',$a['selected'],$destination,$a['retention_agreed']);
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
