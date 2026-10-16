<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * No new PACK/GRUP atomic Redsys intent without SIF-validated PAY consent.
 * This does not replace the channel-specific billing/scope policies.
 * Historic receipts are handled independently by the original worker.
 */
final class SharedAtomicIntentConfirmationGate
{
    public function assertConfirmed(
        array $snapshot,
        string $sourceType,
        int $idpag,
        string $amount
    ): void {
        $scopeKey = match ($sourceType) {
            'PACK' => 'confirmed_pack_scope',
            'GRUP' => 'confirmed_group_scope',
            default => throw SifException::validation('Unsupported shared fiscal checkout'),
        };
        $billing = $snapshot['confirmed_billing'] ?? null;
        $payer = $snapshot['declared_payer'] ?? null;
        $scope = $snapshot[$scopeKey] ?? null;
        $timestamp = $snapshot['billing_confirmed_at'] ?? null;

        if ($idpag < 1
            || !is_array($billing)
            || !is_string($billing['name'] ?? null)
            || trim($billing['name']) === ''
            || !is_string($billing['nif'] ?? null)
            || trim($billing['nif']) === ''
            || !is_array($payer)
            || ($payer['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
            || !is_string($payer['name'] ?? null)
            || trim($payer['name']) === ''
            || !is_string($payer['document'] ?? null)
            || trim($payer['document']) === ''
            || !is_array($scope)
            || ($scope['idpag'] ?? null) !== $idpag
            || ($scope['amount'] ?? null) !== $amount
            || !is_array($scope['inscription_ids'] ?? null)
            || $scope['inscription_ids'] === []
            || !is_string($timestamp)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $timestamp) !== 1
            || isset($snapshot[$sourceType === 'PACK' ? 'confirmed_group_scope' : 'confirmed_pack_scope'])) {
            throw SifException::conflict(
                'Atomic shared checkout requires complete frozen PAY fiscal consent and payer'
            );
        }
        // Channel-specific GroupBillingConfirmationPolicy / PackBillingConfirmationPolicy
        // already validates all inscription IDs and checksum before this boundary.
        // Use exactly the same PERSON/ENTITY rule as the settlement worker.
        // Otherwise Redsys could charge an unsupported declared payer and
        // only then fail to post its first immutable CHARGE.
        SharedDeclaredPayerIdentityPolicy::classify($payer['document']);
    }
}
