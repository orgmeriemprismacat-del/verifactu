<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Deterministically prorates the original approved gross/discount snapshot
 * across receipts without binary floating point or accumulated cent drift.
 *
 * The caller must provide the previous confirmed SIF balance (not a browser
 * or legacy projection) and preserve the original gross/net pricing evidence.
 */
final class CourseFractionDiscountAllocator
{
    public function apportion(
        array $discount,
        string $contractTotal,
        string $paidBefore,
        string $received
    ): array {
        $gross = $this->cents($discount['base'] ?? null);
        $totalDiscount = $this->cents($discount['amount'] ?? null);
        $net = $this->cents($contractTotal);
        $paid = $this->cents($paidBefore);
        $receipt = $this->cents($received);

        if ($gross <= 0 || $totalDiscount < 0 || $net <= 0
            || $gross - $totalDiscount !== $net
            || $receipt <= 0 || $paid >= $net || $paid + $receipt > $net
        ) {
            throw SifException::conflict('Frozen course discount does not match fiscal payment balance');
        }

        $discountToDate = $this->proportionalCents($totalDiscount, $paid, $net);
        $discountAfter = $this->proportionalCents($totalDiscount, $paid + $receipt, $net);
        $fractionDiscount = $discountAfter - $discountToDate;
        $fractionGross = $receipt + $fractionDiscount;

        if ($fractionDiscount < 0 || $fractionGross > $gross) {
            throw SifException::conflict('Invalid course fractional discount amount');
        }

        $result = $discount;
        $result['contract_gross'] = $this->money($gross);
        $result['contract_discount'] = $this->money($totalDiscount);
        $result['contract_net'] = $this->money($net);
        $result['base'] = $this->money($fractionGross);
        $result['amount'] = $this->money($fractionDiscount);
        $result['allocation_version'] = 'CUMULATIVE_CENTS_V1';
        return $result;
    }

    private function proportionalCents(int $total, int $paid, int $net): int
    {
        if ($paid === 0) {
            return 0;
        }
        if ($paid === $net) {
            return $total;
        }
        $whole = intdiv($total, $net);
        $rem = $total % $net;
        if ($rem > 0 && $paid > intdiv(PHP_INT_MAX - intdiv($net, 2), $rem)) {
            throw SifException::conflict('Course discount amount exceeds safe decimal calculation range');
        }
        return ($whole * $paid) + intdiv($rem * $paid + intdiv($net, 2), $net);
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount) && !is_int($amount)) {
            throw SifException::validation('Course fractional amount must be an exact decimal string');
        }
        $raw = trim((string) $amount);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid exact course fractional EUR amount');
        }
        [$euros, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
