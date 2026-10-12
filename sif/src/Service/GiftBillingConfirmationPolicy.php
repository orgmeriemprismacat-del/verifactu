<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Authoritative SIF contract for UC-017 billing confirmation. */
final class GiftBillingConfirmationPolicy
{
    public static function normalize(mixed $raw, int $giftId, string $amount): array
    {
        $data = CourseBillingConfirmationPolicy::normalize($raw);
        $scope = is_array($raw) ? ($raw['gift_scope'] ?? null) : null;
        if (!is_array($scope)
            || !is_int($scope['gift_id'] ?? null)
            || $scope['gift_id'] !== $giftId
            || !is_string($scope['amount'] ?? null)
            || !hash_equals($amount, $scope['amount'])) {
            throw SifException::conflict('Gift billing confirmation does not match authoritative gift and amount');
        }
        $data['gift_scope'] = ['gift_id' => $giftId, 'amount' => $amount];
        return $data;
    }

    public static function assertSameFrozen(array $snapshot, array $confirmation): void
    {
        CourseBillingConfirmationPolicy::assertSameFrozen($snapshot, $confirmation);
        if (!is_array($snapshot['confirmed_gift_scope'] ?? null)
            || $snapshot['confirmed_gift_scope'] !== $confirmation['gift_scope']
            || !is_string($snapshot['billing_confirmed_at'] ?? null)
            || $snapshot['billing_confirmed_at'] === '') {
            throw SifException::conflict('Existing gift intent has different or absent fiscal confirmation');
        }
    }
}
