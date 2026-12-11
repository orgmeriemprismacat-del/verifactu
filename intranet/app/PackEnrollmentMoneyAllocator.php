<?php

declare(strict_types=1);

/**
 * UC-015 — deterministic commercial PACK enrollment allocation.
 * The authoritative MySQL DECIMAL prices arrive as text; amounts and discounts
 * are distributed proportionally in integer cents. Equal fractional remainders
 * are resolved by the established PACK_ORDINAL order. This is commercial price
 * allocation only: settlement continues to allocate actual funds in order.
 * This helper does not issue invoices, payments or alter a fiscal ledger.
 */
final class PackEnrollmentMoneyAllocator
{
    /**
     * @param list<string> $coursePrices Exact DB prices in PACK_ORDINAL order.
     * @return array{pack_cents:int,original_cents:int,discount_cents:int,pack_amount:string,original_amount:string,lines:list<array{original_cents:int,payable_cents:int,discount_cents:int,original:string,payable:string,discount:string,discount_percent:string}>}
     */
    public static function allocate(string $packPrice, array $coursePrices): array
    {
        if (!array_is_list($coursePrices)
            || count($coursePrices) < 2 || count($coursePrices) > 2000) {
            throw new RuntimeException('PACK_PRICE_SCOPE_INVALID');
        }

        $packCents = self::parseCents($packPrice);
        $originalCents = 0;
        $bases = [];
        foreach ($coursePrices as $price) {
            if (!is_string($price)) {
                throw new RuntimeException('PACK_PRICE_INVALID');
            }
            $base = self::parseCents($price);
            $originalCents += $base;
            $bases[] = $base;
        }
        if ($packCents > $originalCents) {
            throw new RuntimeException('PACK_PRICE_EXCEEDS_COMPONENTS');
        }

        // Hamilton / largest remainder: floor every exact quota, then
        // distribute the remaining cents by descending fractional remainder.
        // Never sort the returned lines: their original ordinal is authoritative.
        $quotas = [];
        $remainders = [];
        $floorSum = 0;
        foreach ($bases as $index => $base) {
            [$quota, $remainder] = $originalCents === 0
                ? [0, 0]
                : self::multiplyDivide($base, $packCents, $originalCents);
            $quotas[$index] = $quota;
            $remainders[$index] = $remainder;
            $floorSum += $quota;
        }
        $remaining = $packCents - $floorSum;
        $rank = array_keys($bases);
        usort($rank, static fn (int $a, int $b): int =>
            ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b)
        );
        foreach ($rank as $index) {
            if ($remaining === 0) {
                break;
            }
            if ($remainders[$index] === 0 || $quotas[$index] >= $bases[$index]) {
                throw new RuntimeException('PACK_PRICE_NOT_CONSERVED');
            }
            ++$quotas[$index];
            --$remaining;
        }

        $allocatedCents = 0;
        $lines = [];
        foreach ($bases as $index => $base) {
            $payable = $quotas[$index];
            $allocatedCents += $payable;
            $discount = $base - $payable;

            // Percentage has two decimals, rounded half-up using integers only.
            // One component is <= 9999999999.99 EUR, so *10000 is 64-bit safe.
            $percentHundredths = $base === 0 ? 0 : intdiv(
                $discount * 10000 + intdiv($base, 2), $base
            );
            $lines[] = [
                'original_cents' => $base,
                'payable_cents' => $payable,
                'discount_cents' => $discount,
                'original' => self::money($base),
                'payable' => self::money($payable),
                'discount' => self::money($discount),
                'discount_percent' => self::money($percentHundredths),
            ];
        }

        if ($remaining !== 0 || $allocatedCents !== $packCents) {
            throw new RuntimeException('PACK_PRICE_NOT_CONSERVED');
        }

        return [
            'pack_cents' => $packCents,
            'original_cents' => $originalCents,
            'discount_cents' => $originalCents - $packCents,
            'pack_amount' => self::money($packCents),
            'original_amount' => self::money($originalCents),
            'lines' => $lines,
        ];
    }

    /**
     * Exact floor(a*b/d) and remainder without overflowing a*b. The input
     * contract bounds each component and PACK to 10^12 cents, and d to
     * 2*10^15 cents. Doubling a remainder and adding b stay below 5*10^15;
     * the quotient is bounded by the PACK amount. No floats or extensions.
     *
     * @return array{int,int}
     */
    private static function multiplyDivide(int $a, int $b, int $d): array
    {
        if ($a === 0 || $b === 0) {
            return [0, 0];
        }
        if ($a <= intdiv(PHP_INT_MAX, $b)) {
            $product = $a * $b;
            return [intdiv($product, $d), $product % $d];
        }

        $quotient = 0;
        $remainder = 0;
        foreach (str_split(decbin($a)) as $bit) {
            $quotient *= 2;
            $remainder = $remainder * 2 + ($bit === '1' ? $b : 0);
            $quotient += intdiv($remainder, $d);
            $remainder %= $d;
        }
        return [$quotient, $remainder];
    }

    private static function parseCents(string $amount): int
    {
        // Reject negatives, exponents, commas, subcents and float encodings.
        // Accept leading zeros, as MySQL schemas may use DECIMAL/CHAR fields.
        if (preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw new RuntimeException('PACK_PRICE_INVALID');
        }
        $parts = explode('.', $amount, 2);
        return ((int) $parts[0]) * 100
            + (int) str_pad($parts[1] ?? '', 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
