<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: a post-payment discount is not an automatic bank refund or credit.
 *
 * This policy accepts a surplus verified by another authoritative service,
 * AFTER accounting for invoices, due balances and actual payment allocations.
 * A trusted caller must verify that the recorded choice came from the payer
 * (or authorized representative), not simply from an untrusted POST boolean.
 *
 * No database, bank, fiscal, credit or notification effects are performed.
 */
final class LateDiscountCustomerChoicePolicy
{
    public const REFUND = 'REFUND';
    public const CREDIT_BALANCE = 'CREDIT_BALANCE';

    /**
     * @return array{status:string,surplus_cents:int,customer_choice:?string,financial_effect_authorized:bool}
     */
    public function plan(int $verifiedSurplusCents, ?string $recordedChoice, bool $payerConsentVerified): array
    {
        if ($verifiedSurplusCents < 0) {
            throw new \InvalidArgumentException('UC090 surplus cannot be negative.');
        }
        if ($recordedChoice !== null
            && !in_array($recordedChoice, [self::REFUND, self::CREDIT_BALANCE], true)) {
            throw new \InvalidArgumentException('UC090 unknown customer choice.');
        }
        if ($verifiedSurplusCents === 0) {
            if ($recordedChoice !== null || $payerConsentVerified) {
                throw new \DomainException('UC090 cannot confirm a choice without verified surplus.');
            }
            return [
                'status' => 'NO_CONFIRMED_SURPLUS',
                'surplus_cents' => 0,
                'customer_choice' => null,
                'financial_effect_authorized' => false,
            ];
        }
        if ($recordedChoice === null) {
            if ($payerConsentVerified) {
                throw new \DomainException('UC090 payer consent has no linked choice.');
            }
            return [
                'status' => 'AWAITING_CUSTOMER_CHOICE',
                'surplus_cents' => $verifiedSurplusCents,
                'customer_choice' => null,
                'financial_effect_authorized' => false,
            ];
        }
        if (!$payerConsentVerified) {
            throw new \DomainException('UC090 choice requires verified payer consent.');
        }
        return [
            'status' => 'CHOICE_RECORDED_PENDING_SETTLEMENT',
            'surplus_cents' => $verifiedSurplusCents,
            'customer_choice' => $recordedChoice,
            'financial_effect_authorized' => false,
        ];
    }
}
