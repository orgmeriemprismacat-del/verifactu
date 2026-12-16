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

    /** Validate the narrow unscoped full-transfer handoff; other branches stay REVIEW.
     * No inference of fiscal approval from equal price, a receipt or a manifest.
     * Reuse the FAC044 surplus policy rather than recomputing it here.
     */
    public static function approvedTransfer(array $a, string $event, string $actor, int $origin, int $destination): array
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
        // The current guarded writer cannot atomically consume a FAC044 own
        // reservation. Do not release one, create another or move its remainder.
        // Fee allocation also requires a separately approved treatment.
        if ($split['reserved']!==0 || $amounts['fee']!==0 || $amounts['paid']<=0
            || $amounts['price']<=0) {
            throw new \DomainException('REVIEW: reserved surplus or fee requires joint handoff');
        }
        $parts=$a['parts']; $roots=$a['roots']; $baseline=$a['baseline'];
        $ids=array_keys($baseline); sort($ids,SORT_NUMERIC);
        $expected=[$origin,$destination]; sort($expected,SORT_NUMERIC);
        if ($ids!==$expected || ($baseline[$origin]['before_cents']??null)!==$amounts['paid']
            || ($baseline[$destination]['before_cents']??null)!==0
            || !is_int($baseline[$origin]['idpag']??null) || $baseline[$origin]['idpag']<=0
            || !is_int($baseline[$destination]['idpag']??null) || $baseline[$destination]['idpag']<=0
            || $baseline[$origin]['idpag']===$baseline[$destination]['idpag']
            || $parts===[] || count($parts)>256 || array_diff_key($parts,$roots)!==[]
            || array_diff_key($roots,$parts)!==[]) {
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
        if ($total!==$amounts['paid']) throw new \DomainException('REVIEW: incomplete paid amount');
        return ['input'=>[
            'source_enrollment_id'=>$origin,'target_enrollment_id'=>$destination,
            'idempotency_key'=>$a['operation_key'],'uuid_operation'=>$a['uuid_operation'],
            'amount'=>intdiv($total,100).'.'.str_pad((string)($total%100),2,'0',STR_PAD_LEFT),
        ],'parts'=>$parts,'roots'=>$roots,'baseline'=>$baseline];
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
