<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 prepayment gate: resolve requested discounts BEFORE showing a link.
 * Must be fed from a server-verified WEB/SIF enrollment and price snapshot;
 * no caller may treat this pure guard as payment-link authorization itself.
 */
final class LateDiscountPrepaymentLinkPolicy
{
    /** @return array{link_allowed:bool,reason:string} */
    public function assess(array $context): array
    {
        if (!is_bool($context['discount_requested'] ?? null)) {
            throw new \InvalidArgumentException('UC090 discount request state must be authoritative.');
        }
        if ($context['discount_requested'] === false) {
            return ['link_allowed' => true, 'reason' => 'NO_DISCOUNT_REQUESTED'];
        }
        $status = $context['discount_status'] ?? null;
        if (!is_string($status) || !in_array($status, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
            throw new \DomainException('UC090 requested discount has an unknown state.');
        }
        if ($status === 'PENDING') {
            return ['link_allowed' => false, 'reason' => 'DISCOUNT_REVIEW_PENDING'];
        }
        if ($status === 'APPROVED') {
            if (($context['approved_price_frozen'] ?? null) !== true) {
                return ['link_allowed' => false, 'reason' => 'APPROVED_PRICE_NOT_FROZEN'];
            }
            if (($context['confirmed_price_matches_approval'] ?? null) !== true) {
                return ['link_allowed' => false, 'reason' => 'APPROVED_PRICE_MISMATCH'];
            }
            return ['link_allowed' => true, 'reason' => 'APPROVED_PRICE_READY'];
        }
        if (($context['non_discount_offer_accepted'] ?? null) !== true
            || ($context['non_discount_price_frozen'] ?? null) !== true) {
            return ['link_allowed' => false, 'reason' => 'REJECTED_OFFER_RECONFIRMATION_REQUIRED'];
        }
        return ['link_allowed' => true, 'reason' => 'RECONFIRMED_NON_DISCOUNT_PRICE_READY'];
    }
}
