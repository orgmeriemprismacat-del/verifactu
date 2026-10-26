<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fiscal recipient for an online gift purchase is confirmed BEFORE a SIF intent.
 * The gift ID, charged amount and gift-code fingerprint are rebuilt from the
 * legacy database. The browser cannot submit a different commercial object.
 */
final class GiftBillingConfirmationPolicy
{
    public static function normalize(mixed $input, array $trustedSnapshot): array
    {
        $confirmed = CourseBillingConfirmationPolicy::normalize($input);
        $gift = $trustedSnapshot['gift'] ?? null;
        $scope = is_array($input) ? ($input['gift_scope'] ?? null) : null;
        if (!is_array($gift) || !is_array($scope)) {
            throw SifException::validation('Gift billing confirmation scope is missing');
        }
        $giftId = (int) ($gift['ID'] ?? 0);
        $amount = self::canonicalMoney($gift['IMPORT'] ?? null);
        $code = trim((string) ($gift['CODI'] ?? ''));
        if ($giftId <= 0 || $code === ''
            || !is_int($scope['gift_id'] ?? null)
            || $scope['gift_id'] !== $giftId
            || !is_string($scope['amount'] ?? null)
            || $scope['amount'] !== $amount
            || !is_string($scope['code_sha256'] ?? null)
            || !hash_equals(hash('sha256', $code), $scope['code_sha256'])) {
            throw SifException::conflict('Gift billing confirmation does not match authoritative gift');
        }
        $confirmed['gift_scope'] = [
            'gift_id' => $giftId,
            'amount' => $amount,
            'code_sha256' => hash('sha256', $code),
        ];
        return $confirmed;
    }

    public static function assertSameFrozen(array $storedSnapshot, array $confirmed): void
    {
        CourseBillingConfirmationPolicy::assertSameFrozen($storedSnapshot, $confirmed);
        $storedScope = $storedSnapshot['confirmed_gift_scope'] ?? null;
        $expectedScope = $confirmed['gift_scope'] ?? null;
        // MySQL JSON reorders these flat object keys. Keep strict values,
        // types and the full key set when replaying the frozen gift identity.
        if (is_array($storedScope)) { ksort($storedScope, SORT_STRING); }
        if (is_array($expectedScope)) { ksort($expectedScope, SORT_STRING); }
        if (!is_array($storedScope) || !is_array($expectedScope)
            || $storedScope !== $expectedScope) {
            throw SifException::conflict('Gift retry changed the original confirmed gift scope');
        }
    }

    private static function canonicalMoney(mixed $value): string
    {
        $raw = trim((string) $value);
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid authoritative gift amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return $whole . '.' . str_pad($fraction, 2, '0');
    }
}
