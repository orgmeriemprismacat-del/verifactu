<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * PACK WEB projection is only an optimistic checkout precondition.
 * SIF's locked fiscal ledger decides whether a new fraction is collectable.
 * This pure guard runs under the caller's SIF transaction before DS_ORDER.
 */
final class PackSharedProjectedBalanceGuard
{
    public static function assertMatches(
        array $snapshot,
        string $contractTotal,
        string $sifPaidBefore,
        string $requestedAmount
    ): void {
        $contract = self::cents($contractTotal);
        $paid = self::cents($sifPaidBefore);
        $receipt = self::cents($requestedAmount);
        if ($contract <= 0 || $paid > $contract
            || $receipt <= 0 || $receipt > $contract - $paid) {
            throw SifException::conflict('PACK receipt exceeds locked fiscal obligation');
        }

        $webPaid = $snapshot['legacy_paid_before'] ?? null;
        $webPending = $snapshot['legacy_pending_amount'] ?? null;
        $fraction = $receipt < $contract || $paid > 0;
        if ($fraction && (!is_string($webPaid) || !is_string($webPending))) {
            throw SifException::conflict('PACK fraction requires reconciled WEB/SIF balance before Redsys');
        }
        if ($webPaid !== null || $webPending !== null) {
            if (!is_string($webPaid) || !is_string($webPending)
                || self::cents($webPaid) !== $paid
                || self::cents($webPending) !== $contract - $paid) {
                throw SifException::conflict('PACK WEB balance differs from locked SIF ledger before Redsys');
            }
        }
    }

    private static function cents(string $amount): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('PACK fiscal reconciliation requires exact cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
