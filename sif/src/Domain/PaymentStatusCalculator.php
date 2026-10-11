<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

final class PaymentStatusCalculator
{
    public function calculate(string $invoiceTotal, string $charges, string $refunds): string
    {
        $totalCents = $this->toCents($invoiceTotal);
        $chargeCents = $this->toCents($charges);
        $refundCents = $this->toCents($refunds);
        $netCents = $chargeCents - $refundCents;

        if ($refundCents > 0 && $netCents <= 0) {
            return 'REFUNDED';
        }

        if ($refundCents > 0) {
            return 'PARTIALLY_REFUNDED';
        }

        if ($netCents === 0) {
            return 'PENDING';
        }

        if ($netCents < $totalCents) {
            return 'PARTIAL';
        }

        if ($netCents > $totalCents) {
            return 'OVERPAID';
        }

        return 'PAID';
    }

    private function toCents(string $amount): int
    {
        $normalized = str_replace(',', '.', trim($amount));
        // Limit to 15 integral digits to keep cents in a signed 64-bit PHP int.
        // A fractional third digit must fail closed, never be truncated.
        if (preg_match('/^-?\d{1,15}(?:\.\d{1,2})?$/D', $normalized) !== 1) {
            throw SifException::validation('Invalid payment status monetary amount');
        }
        $negative = str_starts_with($normalized, '-');
        if ($negative) {
            $normalized = substr($normalized, 1);
        }

        [$whole, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $cents = ((int) $whole * 100) + (int) str_pad($decimal, 2, '0');
        return $negative ? -$cents : $cents;
    }
}
