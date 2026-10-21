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
        // DEC-UC088: the existing single-receiver PACK intent MUST NOT
        // silently discard a newly supplied per-receiver payment scope.
        // The separate DS_ORDER/UUID_PAYMENT writer is not connected.
        if (is_array($raw)) {
            foreach (['recipient_payment_scope', 'confirmed_recipient_payment_scope',
                      'selected_inscription_ids', 'recipient_key'] as $field) {
                if (array_key_exists($field, $raw)) {
                    throw SifException::conflict(
                        'Per-recipient PACK consent requires independent payment staging'
                    );
                }
            }
        }
        $confirmation = CourseBillingConfirmationPolicy::normalize($raw);
        // Signed PAY -> SIF boundary: reject an otherwise valid 150-char
        // checkout name that AEAT NombreRazon (120 Unicode chars) cannot
        // represent. Enforce here even if a caller bypasses the PAY page.
        // This does not restrict the independently declared payer name.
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
        if ($idpag <= 0 || $packId <= 0 || !is_array($pack)
            || (int) ($pack['ID_PACK'] ?? 0) !== $packId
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
            if ((int) ($item['inscription']['IDPAG'] ?? 0) !== $idpag) {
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
