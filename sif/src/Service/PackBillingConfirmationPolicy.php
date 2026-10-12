<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Validates the PACK fiscal confirmation against the ordered commercial
 * inscriptions. Current one-invoice flow MUST refuse divergent receivers.
 */
final class PackBillingConfirmationPolicy
{
    public static function normalize(mixed $input, array $trusted, int $idpag, string $paymentAmount): array
    {
        $confirmation = CourseBillingConfirmationPolicy::normalize($input);
        $scope = is_array($input) ? ($input['pack_scope'] ?? null) : null;
        $pack = $trusted['pack'] ?? null;
        $items = $trusted['items'] ?? null;
        $receiver = $trusted['billing'] ?? null;
        if (!is_array($scope) || !is_array($pack) || !is_array($items)
            || !is_array($receiver) || count($items) < 2 || count($items) > 2000) {
            throw SifException::validation('PACK billing confirmation requires a homogeneous multi-inscription snapshot');
        }
        $packId = (int) ($pack['ID_PACK'] ?? 0);
        if ($packId <= 0 || $idpag <= 0 || !preg_match('/^\d{1,10}\.\d{2}$/D', $paymentAmount)) {
            throw SifException::validation('Invalid PACK confirmation identity or amount');
        }

        $ids = [];
        $ordinals = [];
        $canonicalBase = null;
        foreach ($items as $item) {
            $inscription = is_array($item) ? ($item['inscription'] ?? null) : null;
            $ordinal = is_array($item) ? ($item['ordinal'] ?? null) : null;
            if (!is_array($inscription) || (!is_int($ordinal) && !is_string($ordinal))
                || !ctype_digit((string) $ordinal) || (int) $ordinal <= 0) {
                throw SifException::validation('Invalid PACK confirmation item or ordinal');
            }
            $ordinal = (int) $ordinal;
            $id = (int) ($inscription['ID'] ?? 0);
            if ($id <= 0 || isset($ordinals[$ordinal]) || (int) ($inscription['IDPAG'] ?? 0) !== $idpag) {
                throw SifException::conflict('PACK confirmation has duplicate or mismatched inscriptions');
            }
            $ordinals[$ordinal] = true;
            $base = [
                'name' => trim((string) ($inscription['NOM'] ?? '') . ' ' . (string) ($inscription['COGNOMS'] ?? '')),
                'nif' => trim((string) ($inscription['DNI'] ?? '')),
                'address' => trim((string) ($inscription['ADRECA'] ?? '')),
                'cp' => trim((string) ($inscription['Codi_Postal'] ?? '')),
                'city' => trim((string) ($inscription['Poblacio'] ?? '')),
                'email' => trim((string) ($inscription['CORREU'] ?? '')),
                'country' => 'ES',
            ];
            if ($canonicalBase === null) {
                $canonicalBase = $base;
            } elseif ($base !== $canonicalBase) {
                throw SifException::conflict(
                    'PACK has multiple fiscal recipients; a single confirmed invoice is not allowed'
                );
            }
            $ids[$ordinal] = $id;
        }
        ksort($ids, SORT_NUMERIC);
        $expectedOrdinal = 1;
        foreach (array_keys($ids) as $ordinal) {
            if ($ordinal !== $expectedOrdinal++) {
                throw SifException::conflict('PACK confirmation has missing or noncontiguous ordinals');
            }
        }
        if ($canonicalBase !== $receiver) {
            throw SifException::conflict('PACK billing receiver differs from authoritative inscription data');
        }
        $ordered = array_values($ids);
        if (!is_int($scope['pack_id'] ?? null) || $scope['pack_id'] !== $packId
            || !is_int($scope['idpag'] ?? null) || $scope['idpag'] !== $idpag
            || !is_string($scope['amount'] ?? null) || $scope['amount'] !== $paymentAmount
            || !is_array($scope['inscription_ids'] ?? null)
            || $scope['inscription_ids'] !== $ordered) {
            throw SifException::conflict('PACK confirmation does not cover the authoritative exact scope');
        }
        $confirmation['pack_scope'] = [
            'idpag' => $idpag, 'pack_id' => $packId,
            'amount' => $paymentAmount, 'inscription_ids' => $ordered,
        ];
        return $confirmation;
    }

    public static function assertSameFrozen(array $oldSnapshot, array $confirmation): void
    {
        CourseBillingConfirmationPolicy::assertSameFrozen($oldSnapshot, $confirmation);
        if (!is_array($oldSnapshot['confirmed_pack_scope'] ?? null)
            || $oldSnapshot['confirmed_pack_scope'] !== $confirmation['pack_scope']) {
            throw SifException::conflict('PACK retry changed confirmed commercial coverage');
        }
    }
}
