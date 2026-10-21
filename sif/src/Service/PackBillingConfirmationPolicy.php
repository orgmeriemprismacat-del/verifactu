<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Signed PAY -> SIF boundary for currently supported full-charge PACK purchases.
 * The snapshot is authoritative only because it was rebuilt server-side by PAY
 * and delivered by the authenticated internal API. Not an independent SIF DB read.
 */
final class PackBillingConfirmationPolicy
{
    public static function normalize(mixed $raw, array $trustedSnapshot, int $idpag, int $packId, string $amount): array
    {
        if (is_array($raw)) {
            SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($raw);
        }
        // F-01: the single-recipient settlement must not silently discard a
        // fiscal-recipient map submitted by PAY. A true multi-recipient
        // confirmation needs its own SIF-verified immutable scope and worker.
        if (is_array($raw)) {
            // These maps have no legitimate place in a single-recipient
            // confirmation, even nested under billing/payer. A generic
            // normalization that drops unknown fields is NOT fiscal consent.
            foreach ([$raw, $raw['billing'] ?? null, $raw['payer'] ?? null] as $candidate) {
                if (!is_array($candidate)) continue;
                foreach (['recipients', 'pack_recipients', 'fiscal_recipients',
                    'billing_by_inscription', 'recipient_by_inscription',
                    'confirmed_pack_recipients', 'confirmed_recipients',
                    'confirmed_fiscal_recipients', 'billing_recipients',
                    'recipient_partitions', 'recipient_map', 'recipient_key'] as $field) {
                    if (array_key_exists($field, $candidate)) {
                        throw SifException::conflict(
                            'PACK multi-recipient billing is not enabled for this fiscal confirmation'
                        );
                    }
                }
            }
        }
        $confirmation = CourseBillingConfirmationPolicy::normalize($raw);
        // The PAY editing form may accept a broader user name, but the
        // immutable AEAT recipient NombreRazon must be <=120 Unicode scalars.
        // The declared payer has an independent bound and is not truncated.
        $recipientName = $confirmation['billing']['name'];
        $recipientCharacters = preg_match_all('/./us', $recipientName);
        if (!is_int($recipientCharacters) || $recipientCharacters > 120) {
            throw SifException::validation('PACK fiscal recipient exceeds AEAT NombreRazon limit');
        }
        if (!is_array($raw) || !is_array($raw['pack_scope'] ?? null)) {
            throw SifException::validation('PACK fiscal confirmation is required');
        }
        $scope = $raw['pack_scope'];
        $expected = self::scope($trustedSnapshot, $idpag, $packId, $amount);
        if ($scope !== $expected) {
            throw SifException::conflict('PACK fiscal scope changed or incomplete');
        }
        $confirmation['pack_scope'] = $expected;
        return $confirmation;
    }

    public static function scope(array $snapshot, int $idpag, int $packId, string $amount): array
    {
        $pack = $snapshot['pack'] ?? null;
        $items = $snapshot['items'] ?? null;
        $packSourceId = is_array($pack) ? ($pack['ID_PACK'] ?? null) : null;
        if ($idpag <= 0 || $packId <= 0 || !is_array($pack)
            || ($packSourceId !== $packId && $packSourceId !== (string) $packId)
            || !is_array($items) || count($items) < 2 || count($items) > 2000
            || !preg_match('/^[0-9]{1,10}\\.[0-9]{2}$/D', $amount)) {
            throw SifException::validation('Invalid PACK fiscal scope');
        }
        $ids = [];
        foreach ($items as $item) {
            $id = is_array($item) && is_array($item['inscription'] ?? null)
                ? ($item['inscription']['ID'] ?? null) : null;
            if (!is_int($id) || $id <= 0 || isset($ids[$id])) {
                throw SifException::conflict('Invalid or duplicate PACK inscription identity');
            }
            $memberPayment = $item['inscription']['IDPAG'] ?? null;
            if ($memberPayment !== $idpag && $memberPayment !== (string) $idpag) {
                throw SifException::conflict('PACK inscription belongs to another payment');
            }
            $ids[$id] = true;
        }
        $ids = array_keys($ids);
        sort($ids, SORT_NUMERIC);
        $encoded = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        return [
            'idpag' => $idpag,
            'pack_id' => $packId,
            'amount' => $amount,
            'inscription_ids' => $ids,
            'snapshot_sha256' => hash('sha256', $encoded),
        ];
    }

    public static function assertSameFrozen(array $frozen, array $confirmation): void
    {
        CourseBillingConfirmationPolicy::assertSameFrozen($frozen, $confirmation);
        if (!is_array($frozen['confirmed_pack_scope'] ?? null)
            || $frozen['confirmed_pack_scope'] !== $confirmation['pack_scope']
            || !is_string($frozen['billing_confirmed_at'] ?? null)
            || $frozen['billing_confirmed_at'] === '') {
            throw SifException::conflict('Pending PACK intent has different or missing fiscal consent');
        }
    }
}
