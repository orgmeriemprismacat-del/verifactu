<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * First manual F1 must use the SAME frozen commercial price/discount as the
 * locked SIF operation. In particular a caller cannot re-price a fraction
 * with arbitrary gross/discount while keeping the confirmed net CHARGE.
 *
 * CURS_PAYMENT is supported only when its immutable PRICE_SNAPSHOT_JSON
 * includes the original full-contract gross and discount. Legacy snapshots
 * without those fields must be manually reconciled, never guessed.
 */
final class ManualFirstFractionCommercialAmountGuard
{
    public function assertMatches(array $operation, array $resolved, array $payload,?string $paidBefore='0.00'): void
    {
        $type = $operation['SOURCE_TYPE'] ?? null;
        if ($type === 'CURS') {
            $gross = $operation['GROSS_AMOUNT'] ?? null;
            $discount = $operation['DISCOUNT_AMOUNT'] ?? null;
            $net = $operation['NET_AMOUNT'] ?? null;
        } elseif ($type === 'CURS_PAYMENT') {
            try {
                $price = json_decode((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''), true, 24, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw SifException::conflict('UC023 frozen payment event price snapshot is malformed');
            }
            if (!is_array($price) || ($price['source'] ?? null) !== 'legacy_pending_balance'
                || !is_string($price['contract_total'] ?? null)) {
                throw SifException::conflict('UC023 frozen payment event price is not authoritative');
            }
            $gross = $price['contract_gross'] ?? null;
            $discount = $price['contract_discount'] ?? null;
            $net = $price['contract_total'];
        } else {
            throw SifException::conflict('UC023 first manual receipt belongs to unsupported commercial source');
        }
        if (!is_string($gross) || !is_string($discount) || !is_string($net)
            || !is_string($resolved['contract_total'] ?? null)
            || !is_string($payload['payment']['amount'] ?? null)
            || !is_string($payload['totals']['total'] ?? null)
            || $net !== $resolved['contract_total']
            || ($operation['CURRENCY'] ?? null) !== 'EUR') {
            throw SifException::conflict('UC023 fiscal totals have no matching frozen commercial contract');
        }

        if($paidBefore===null||($paidBefore==='0.00'&&($price['schema']??null)==='UC023_MANUAL_LATER_V1')
            ||($paidBefore!=='0.00'&&(($price['schema']??null)!==Uc023LaterCommercialSnapshotProducer::SCHEMA
            ||($price['paid_before']??null)!==$paidBefore)))
            throw SifException::conflict('UC023 later paid baseline differs from frozen source');
        $slice = (new CourseInstallmentDiscountAllocator())->allocate(
            $gross, $discount, $net, $paidBefore, $payload['payment']['amount']
        );
        $totals = $payload['totals'] ?? [];
        if (($totals['import_base'] ?? null) !== $slice['import_base']
            || ($totals['discount'] ?? null) !== $slice['discount_amount']
            || ($totals['taxable_base'] ?? null) !== $slice['total']
            || ($totals['total'] ?? null) !== $slice['total']
            || !is_array($payload['lines'] ?? null)
            || !is_array($payload['lines'][0] ?? null)
            || ($payload['lines'][0]['total'] ?? null) !== $slice['import_base']
            || ($payload['lines'][0]['source_type'] ?? null) !== 'INSCRIPCIO'
            || !is_int($payload['lines'][0]['source_id'] ?? null)
            || ($payload['lines'][0]['source_id'] ?? null) !== ($payload['relations'][0]['source_id'] ?? null)) {
            throw SifException::conflict('UC023 manual fiscal gross/discount/net does not match SIF-frozen contract');
        }
    }
}

