<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** FAC044 receiver of an already committed individual commercial reduction.
 * UC090's pending-fiscal grant is NOT a fiscal or payment authorization.
 * Do not change A_PAGAR or release its frozen funds in this adapter. */
final class PendingRefundPriceReductionSource
{
    private static function guard(bool $ok):void
    {
        if (!$ok) throw new \DomainException('REVIEW: price reduction not independently established');
    }

    /** Resolve immutable grant + intake + coverage from the existing UC090 owner. */
    public static function read(PDO $sif,PDO $web,array $row,string $payment,array $ref):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        self::guard(count($ref)===3 && CourseReceiptOwnershipJournal::uuid($ref['intake_request_id']??null)
            && is_string($ref['approval_id']??null) && is_string($ref['source_ref']??null)
            && CourseReceiptOwnershipJournal::uuid($payment));
        $grant=(new LateDiscountPostpaymentApprovalEvidenceReader())->inspectWithIntakeCoverage(
            $sif,$ref['intake_request_id'],$ref['approval_id'],$ref['source_ref'],$payment,$row['enrollment_id']);
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        return self::protection($row,$payment,$ref,$grant);
    }

    /** Pure binding used by the producer and fresh receiver. No effect. */
    public static function protection(array $row,string $payment,array $ref,array $grant):array
    {
        $coverage=$grant['sif_coverage']??[];
        $binding=$grant['intake_binding']??[];
        $before=$grant['before_net_cents']??null;$after=$grant['after_net_cents']??null;
        $amount=$grant['candidate_reduction_cents']??null;
        $invoices=$coverage['invoice_uuids']??[];
        $line=$grant['line_ref']??null;
        self::guard(count($ref)===3 && CourseReceiptOwnershipJournal::uuid($ref['intake_request_id']??null)
            && ($grant['status']??null)==='COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            && ($grant['approval_id']??null)===($ref['approval_id']??null)
            && ($grant['source_ref']??null)===($ref['source_ref']??null)
            && ($binding['status']??null)==='BOUND_PENDING_FISCAL'
            && ($binding['intake_request_id']??null)===$ref['intake_request_id']
            && ($binding['approval_id']??null)===$ref['approval_id']
            && ($grant['id_insc']??null)===($row['enrollment_id']??null)
            && ($grant['idpag']??null)===($row['idpag']??null)
            && ($grant['uuid_payment']??null)===$payment
            && in_array($row['state']??null,['0','1','M'],true)
            && is_int($before) && is_int($after) && is_int($amount)
            && $after>=0 && $before>$after && $before-$after===$amount
            && ($row['price_cents']??null)===$after
            && is_int($row['payment_cents']??null) && $row['payment_cents']>$after
            && ($coverage['current_matches_recorded']??null)===true
            && ($coverage['approval_id']??null)===$ref['approval_id']
            && is_array($invoices) && count($invoices)===1 && CourseReceiptOwnershipJournal::uuid($invoices[0]??null)
            && is_array($coverage['payment_uuids']??null) && in_array($payment,$coverage['payment_uuids'],true)
            && is_string($line) && preg_match('/^UC090\.LINIA\.([1-9][0-9]{0,9})$/D',$line,$m)===1
            && CourseReceiptOwnershipJournal::sha($grant['snapshot_fingerprint']??null)
            && CourseReceiptOwnershipJournal::sha($coverage['coverage_fingerprint']??null)
            && CourseReceiptOwnershipJournal::sha($binding['intake_source_hash']??null));
        $scope=['source'=>$ref,'payment'=>$payment,'invoice'=>$invoices[0],'line_id'=>(int)$m[1],
            'reduction_cents'=>$amount,'grant_sha256'=>$grant['snapshot_fingerprint'],
            'coverage_sha256'=>$coverage['coverage_fingerprint'],'intake_sha256'=>$binding['intake_source_hash']];
        return ['enrollment_id'=>$row['enrollment_id'],'idpag'=>$row['idpag'],'state'=>$row['state'],
            'protected_cents'=>$after,'approved'=>true,'basis'=>'VERIFIED_ACTIVE_OBLIGATION',
            'evidence_ref'=>'uc090-reduction-v1:'.hash('sha256',json_encode($scope,JSON_THROW_ON_ERROR)),
            'reduction'=>$scope];
    }

    /** A signed approval must bind the same original payment, invoice/line
     * and maximum commercial reduction. The snapshot separately checks funds. */
    public static function assertRequest(array $request,array $protection):void
    {
        $r=$protection['reduction']??null;
        self::guard(is_array($r) && ($request['kind']??null)==='PRICE_REDUCTION'
            && ($request['uuid_payment']??null)===($r['payment']??null)
            && ($request['uuid_factura']??null)===($r['invoice']??null)
            && ($request['line_id']??null)===($r['line_id']??null)
            && is_int($r['reduction_cents']??null) && $r['reduction_cents']>0
            && is_int($request['eligible_cents']??null) && $request['eligible_cents']<=$r['reduction_cents']
            && ($request['reduction_ref']??null)===($protection['evidence_ref']??null)
            && ($protection['evidence_ref']??null)==='uc090-reduction-v1:'.hash('sha256',json_encode($r,JSON_THROW_ON_ERROR)));
    }
}
