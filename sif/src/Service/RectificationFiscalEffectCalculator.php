<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure calculation of the fiscal change represented by a rectifying invoice.
 *
 * The result is NOT a payment, refundable balance, receivable or bank refund.
 * The originalTotal passed in S mode must come from an immutable fiscal source,
 * never from a client field or a sum of cash received.
 */
final class RectificationFiscalEffectCalculator
{
    private const LIMIT_CENTS = 99999999999999;

    public function effect(
        string $mode,
        string $rectifyingInvoiceTotal,
        ?string $originalInvoiceTotal = null
    ): string {
        $normalizedMode = strtoupper(trim($mode));
        if (!in_array($normalizedMode, ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
            throw SifException::validation('Invalid mode for rectification fiscal effect');
        }

        $currentCents = $this->cents($rectifyingInvoiceTotal);
        if ($normalizedMode === 'DIFERENCIES') {
            // An I invoice represents the signed difference already.
            return $this->amount($currentCents);
        }

        if ($originalInvoiceTotal === null) {
            throw SifException::validation(
                'Substitution fiscal effect requires an immutable original invoice total'
            );
        }

        // An S invoice states the corrected FINAL amount. It is not itself
        // an additional sale and its facial amount must not be summed as cash.
        $originalCents = $this->cents($originalInvoiceTotal);
        $effect = $currentCents - $originalCents;
        if (abs($effect) > self::LIMIT_CENTS) {
            throw SifException::validation('Rectification fiscal effect exceeds supported precision');
        }

        return $this->amount($effect);
    }

    private function cents(string $amount): int
    {
        // Strict, exact two-decimal arithmetic: no float, exponent or rounding.
        if ($amount !== trim($amount)
            || preg_match('/^-?(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D', $amount) !== 1
        ) {
            throw SifException::validation('Invalid exact rectification monetary amount');
        }

        $negative = str_starts_with($amount, '-');
        $unsigned = $negative ? substr($amount, 1) : $amount;
        [$whole, $decimal] = array_pad(explode('.', $unsigned, 2), 2, '');
        $cents = ((int) $whole * 100) + (int) str_pad($decimal, 2, '0');
        if ($negative && $cents === 0) {
            throw SifException::validation('Signed negative zero is not a fiscal amount');
        }

        return $negative ? -$cents : $cents;
    }

    private function amount(int $cents): string
    {
        $negative = $cents < 0 ? '-' : '';
        $absolute = abs($cents);
        return $negative . intdiv($absolute, 100) . '.'
            . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
