<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 authenticated commercial readiness diagnostics. Never returns
 * sensitive bytes, proof identifiers, prices, private paths or permission to
 * write, refund, issue fiscal correction, or create a credit balance.
 *
 * Domain rejects mean business review; infrastructure errors must propagate
 * as failures, not be misreported as an absent commercial artifact.
 */
final class LateDiscountPostpaymentApprovalReadinessService
{
    public function __construct(
        private array $allowedRoles,
        private DiscountEvidencePrivateStorage $storage
    ) {}

    /**
     * Caller acquires SIF transaction. Enrollment lock comes before request
     * and subsequent invoice/payment locks, matching canonical writers.
     */
    public function inspect(
        \PDO $db, array $actor, string $requestId,
        int $idInsc, string $uuidPayment
    ): array {
        if (!$db->inTransaction() || $idInsc < 1) {
            throw new \LogicException('UC090 readiness needs caller-owned transaction.');
        }
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())
            ->lockInscription($db, $idInsc);
        $intake = (new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db, $requestId, $idInsc, $uuidPayment);
        $identity = $actor['actor_id'] ?? null;
        if (!is_string($identity) || !is_array($actor['roles'] ?? null)
            || !array_is_list($actor['roles'])) {
            throw new \DomainException('UC090 reviewer identity is not authenticated.');
        }
        (new LateDiscountPostpaymentCaseAccess($this->allowedRoles))
            ->allowed($db, $identity, $actor['roles'], $intake);
        try {
            $rule = (new LateDiscountPostpaymentRuleRegistryReader())
                ->inspect($db, $intake);
        } catch (\DomainException) {
            return self::blocked($requestId, 'RULE_REVIEW_REQUIRED');
        }
        try {
            (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())
                ->inspect($db, $intake);
        } catch (\DomainException) {
            return self::blocked($requestId, 'FISCAL_SOURCE_REVIEW_REQUIRED');
        }
        try {
            $price = (new LateDiscountPostpaymentApprovedPriceReader())
                ->inspect($db, $intake, $rule, $identity);
        } catch (\DomainException) {
            return self::blocked($requestId, 'PRICE_REVIEW_REQUIRED');
        }
        try {
            $reader = new LateDiscountPostpaymentReviewedProofReader(
                fn(string $ref, string $hash, int $size): array =>
                    $this->storage->verifyPrivate($ref, $hash, $size)
            );
            $reader->inspect($db, $intake, $rule, $price, $identity);
        } catch (\DomainException) {
            return self::blocked($requestId, 'PRIVATE_EVIDENCE_REVIEW_REQUIRED');
        }
        // Final policy and journal still independently revalidate everything.
        return [
            'request_id' => $requestId,
            'status' => 'SOURCES_VERIFIED_NOT_GRANTED',
            'commercial_grant_recorded' => false,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    private static function blocked(string $request, string $status): array
    {
        return [
            'request_id' => $request,
            'status' => $status,
            'commercial_grant_recorded' => false,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }
}
