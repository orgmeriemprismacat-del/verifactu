<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * UC090 locked commercial-grant -> immutable SIF lots -> payer CANDIDATE.
 *
 * The narrow F1/single-line path is intentional. Multiple invoices, mixed
 * discounts and shared lots require independent fiscal/payer reconstruction.
 * A declared checkout payer is NOT authenticated bank owner or consent.
 * No action or returned flag authorizes any financial/fiscal write.
 */
final class LateDiscountPostpaymentEconomicReviewService
{
    /**
     * @param \Closure(\PDO,string,array):array $readDeclaredPayerForCharge
     *   Trusted PAY/WEB reconciler: UUID_PAYMENT -> party_key, origin.
     *   Must never return customer POST or a fiscal recipient as a payer.
     */
    public function __construct(private \Closure $readDeclaredPayerForCharge) {}

    /** Use SIF-frozen payment/intent lineage, never user-entered payer IDs. */
    public static function withCanonicalDeclaredPayerSource(): self
    {
        $reader = new LateDiscountChargeDeclaredPayerSource();
        return new self(
            static fn(\PDO $db,string $charge,array $coverage):array =>
                $reader->inspect($db,$charge)
        );
    }

    public function inspect(
        \PDO $db, string $intakeRequestId, string $approvalId,
        int $idInsc, string $uuidPayment
    ): array {
        if (!$db->inTransaction() || $idInsc < 1) {
            throw new \LogicException('UC090 economic review requires SIF transaction.');
        }
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $idInsc);
        $intake = (new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db, $intakeRequestId, $idInsc, $uuidPayment);
        $sourceRef = $intake['source_ref'] ?? null;
        if (!is_string($sourceRef) || !preg_match('/^UC090\.REQUEST\.[a-f0-9]{64}$/D', $sourceRef)) {
            throw new \DomainException('UC090 economic source is not frozen intake.');
        }
        $grant = (new LateDiscountPostpaymentApprovalEvidenceReader())
            ->inspectWithIntakeCoverage(
                $db, $intakeRequestId, $approvalId, $sourceRef, $uuidPayment, $idInsc
            );
        if (($grant['status'] ?? null) !== 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || ($grant['intake_binding']['status'] ?? null) !== 'BOUND_PENDING_FISCAL'
            || ($grant['fiscal_effect_authorized'] ?? null) !== false
            || ($grant['financial_effect_authorized'] ?? null) !== false) {
            throw new \DomainException('UC090 incomplete commercial grant/binding cannot be reconciled.');
        }
        // The F1 source deliberately fails on multiple original invoice lines
        // or already-rectified documents. That is a review queue, not zero cash.
        $f1 = (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db, $intake);
        $before = $grant['before_net_cents'] ?? null;
        $after = $grant['after_net_cents'] ?? null;
        $reduction = $grant['candidate_reduction_cents'] ?? null;
        if (!is_int($before) || !is_int($after) || !is_int($reduction)
            || $before !== ($f1['before_net_cents'] ?? null)
            || $after < 0 || $after >= $before || $before - $after !== $reduction
            || ($grant['line_ref'] ?? null) !== ($f1['line_ref'] ?? null)
            || ($grant['source_snapshot_hash'] ?? null) !== ($intake['source_fingerprint'] ?? null)) {
            throw new \DomainException('UC090 economic preview must match frozen line price.');
        }
        $coverage = (new LateDiscountPostpaymentCoverageJournal())
            ->inspectFrozenEvidenceForPreview($db, $grant);
        if (($coverage['status'] ?? null) !== 'FROZEN_EVIDENCE_PREVIEW_ONLY'
            || ($coverage['reconciliation_complete'] ?? null) !== false
            || ($coverage['financial_effect_authorized'] ?? null) !== false
            || ($coverage['fiscal_effect_authorized'] ?? null) !== false
            || !self::hash($coverage['source_fingerprint'] ?? null)
            || !self::hash($coverage['recorded_evidence_hash'] ?? null)
            || !is_array($coverage['evidence']['fund_movements'] ?? null)) {
            throw new \DomainException('UC090 SIF frozen financial graph cannot be inspected.');
        }
        $payers = [];
        $charges = [];
        foreach ($coverage['evidence']['fund_movements'] as $fund) {
            if (!is_array($fund)) throw new \DomainException('UC090 malformed frozen fund node.');
            $line = $fund['ID_FACTURA_LINIA'] ?? null;
            $invoice = $fund['UUID_FACTURA'] ?? null;
            if ((string)$line !== (string)$f1['invoice_line_id']
                || strtolower((string)$invoice) !== $f1['invoice_uuid']) continue;
            if (($fund['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION') {
                // The adapter will also block refunds/reversals/credit
                // consumption; do not attempt to force a positive result.
                continue;
            }
            $charge = self::uuid($fund['UUID_PAYMENT'] ?? null);
            $charges[$charge] = true;
        }
        if ($charges === [] || count($charges) > 200) {
            throw new \DomainException('UC090 original line lacks bounded confirmed lot sources.');
        }
        ksort($charges, SORT_STRING);
        foreach ($charges as $charge => $_) {
            $owner = ($this->readDeclaredPayerForCharge)($db, $charge, $coverage);
            if (!is_array($owner)
                || !is_string($owner['party_key'] ?? null)
                || preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $owner['party_key']) !== 1
                || !in_array($owner['origin'] ?? null,
                    ['PAY_CHECKOUT_DECLARED','MANUAL_BANK_REVIEWED'], true)) {
                throw new \DomainException('UC090 missing trusted declared payer lineage.');
            }
            $payers[$charge] = [
                'party_key'=>$owner['party_key'], 'origin'=>$owner['origin']
            ];
        }
        $quote = [[
            'line_ref'=>$f1['line_ref'],
            'invoice_uuid'=>$f1['invoice_uuid'],
            'invoice_line_id'=>$f1['invoice_line_id'],
            'id_insc'=>$idInsc,
            'net_before_cents'=>$before,
            'net_after_cents'=>$after,
        ]];
        $candidate = (new LateDiscountFrozenLotPreviewAdapter())
            ->inspect($coverage, $quote, $payers, $reduction);
        if (($candidate['reconciliation_complete'] ?? null) !== false
            || ($candidate['payer_verified'] ?? null) !== false
            || ($candidate['financial_effect_authorized'] ?? null) !== false
            || ($candidate['fiscal_effect_authorized'] ?? null) !== false
            || ($candidate['approved_reduction_cents'] ?? null) !== $reduction
            || !is_int($candidate['remaining_debt_cents'] ?? null)
            || !is_int($candidate['candidate_surplus_cents'] ?? null)) {
            throw new \DomainException('UC090 economic preview attempted to grant unverified funds.');
        }
        // A genuine customer choice cannot be opened from this result alone.
        // Fiscal outcome, verified bank owner and full settlement proof are
        // intentionally kept distinct from the candidate calculation.
        return [
            'status'=>'PAYER_AND_FISCAL_REVIEW_REQUIRED',
            'intake_request_id'=>$intakeRequestId,
            'approval_id'=>$approvalId,
            'id_insc'=>$idInsc,
            'invoice_uuid'=>$f1['invoice_uuid'],
            'approved_reduction_cents'=>$reduction,
            'remaining_debt_cents'=>$candidate['remaining_debt_cents'],
            'candidate_surplus_cents'=>$candidate['candidate_surplus_cents'],
            'shared_line_surplus_cents'=>$candidate['unallocated_shared_surplus_cents'] ?? null,
            'candidate_status'=>$candidate['status'] ?? null,
            'candidate_fingerprint'=>$candidate['preview_input_fingerprint'] ?? null,
            'coverage_fingerprint'=>$coverage['source_fingerprint'],
            'reconciliation_complete'=>false,
            'bank_payer_verified'=>false,
            'customer_choice_authorized'=>false,
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
        ];
    }

    private static function hash(mixed $raw): bool
    {
        return is_string($raw) && preg_match('/^[a-f0-9]{64}$/D', $raw) === 1;
    }

    private static function uuid(mixed $raw): string
    {
        if (!is_string($raw)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $raw) !== 1) {
            throw new \DomainException('UC090 invalid confirmed lot CHARGE UUID.');
        }
        return strtolower($raw);
    }
}
