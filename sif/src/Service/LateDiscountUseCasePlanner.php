<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 read-only composition. All inputs must be built by trusted readers;
 * no fiscal/payment effects and no binding to a browser-provided payer flag.
 */
final class LateDiscountUseCasePlanner
{
    public function __construct(
        private LateDiscountPrepaymentLinkPolicy $prepayment,
        private LateDiscountSettlementPreview $settlement,
        private LateDiscountCustomerChoicePolicy $choice
    ) {}

    /** @return array{status:string,reason:string,may_show_link:bool} */
    public function beforePayment(array $authoritativeDiscountState): array
    {
        $result = $this->prepayment->assess($authoritativeDiscountState);
        return [
            'status' => $result['link_allowed'] ? 'READY_FOR_CHECKOUT_REVALIDATION' : 'HOLD_PAYMENT_LINK',
            'reason' => $result['reason'],
            // An independent checkout guard MUST revalidate identity, amount and intent.
            'may_show_link' => false,
        ];
    }

    /**
     * Inspect persisted SIF N:M coverage after verifying immutable snapshot
     * against current locked evidence; returns only a candidate, never funds.
     *
     * The caller must supply independently checked commercial line quotes
     * and payment-payer provenance from server-owned readers, not HTTP fields.
     */
    public function afterPaymentFromFrozenCoverage(
        \PDO $sif, array $validatedApproval, array $frozenQuotes,
        array $payerByCharge, int $approvedReductionCents
    ): array {
        $coverage = (new LateDiscountPostpaymentCoverageJournal())
            ->inspectFrozenEvidenceForPreview($sif, $validatedApproval);
        return (new LateDiscountFrozenLotPreviewAdapter())
            ->inspect($coverage, $frozenQuotes, $payerByCharge, $approvedReductionCents);
    }

    /**
     * Candidate-only N:M preview for several receipts/payers per frozen line.
     * The caller must supply complete authoritative, locked line and fund
     * lineage. This method never grants a right to refund or create credit.
     */
    public function afterPaymentWithFundLots(array $frozenLines, array $fundLots, int $approvedReductionCents): array
    {
        return (new LateDiscountMultiPayerSettlementPreview())->preview(
            $frozenLines, $fundLots, $approvedReductionCents
        );
    }

    /**
     * @param list<array<string,mixed>> $authoritativeLines
     * @return array{status:string,payers:array<string,array<string,mixed>>,financial_effect_authorized:bool}
     */
    public function afterPayment(array $authoritativeLines): array
    {
        $result = $this->settlement->preview($authoritativeLines);
        $payers = [];
        foreach ($result['by_payer'] as $key => $entry) {
            if ($entry['candidate_surplus_cents'] > 0 && $entry['remaining_debt_cents'] > 0) {
                // Do not implicitly net separate invoices/inscriptions.
                $state = 'MIXED_DEBT_SURPLUS_REVIEW';
            } else {
                $state = $this->choice->plan((int) $entry['candidate_surplus_cents'], null, false)['status'];
            }
            $payers[$key] = [
                'state' => $state,
                'remaining_debt_cents' => $entry['remaining_debt_cents'],
                'candidate_surplus_cents' => $entry['candidate_surplus_cents'],
                'line_refs' => $entry['line_refs'],
            ];
        }
        return [
            'status' => 'REVIEW_REQUIRED',
            'payers' => $payers,
            'financial_effect_authorized' => false,
        ];
    }
}
