<?php

declare(strict_types=1);

/**
 * UC-015 — deterministic commercial PACK enrollment allocation.
 * The authoritative MySQL DECIMAL prices arrive as text; amounts and discounts
 * are distributed as integer cents, using proportional original tariffs; PACK order breaks cent ties.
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

        $shares = self::splitCents($packCents, $bases);
        $allocatedCents = 0;
        $lines = [];
        foreach ($bases as $i => $base) {
            $payable = $shares[$i];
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

        if ($allocatedCents !== $packCents) {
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

    /** Exact largest-remainder allocation. Ties follow input order. */
    public static function splitCents(int $total, array $bases): array
    {
        if (!array_is_list($bases) || count($bases) < 2 || count($bases) > 2000) {
            throw new RuntimeException('PACK_PRICE_SCOPE_INVALID');
        }
        foreach ($bases as $v) {
            if (!is_int($v) || $v < 0 || $v > 999999999999) {
                throw new RuntimeException('PACK_PRICE_INVALID');
            }
        }
        $sum = array_sum($bases);
        if ($total < 0 || $total > $sum || $total > 999999999999) {
            throw new RuntimeException('PACK_PRICE_EXCEEDS_COMPONENTS');
        }
        if ($sum === 0) return array_fill(0, count($bases), 0);
        $shares = $remainders = [];
        foreach ($bases as $base) {
            [$q, $r] = self::mulDiv($total, $base, $sum);
            $shares[] = $q;
            $remainders[] = $r;
        }
        $order = array_keys($shares);
        usort($order, static fn(int $a, int $b): int => ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b));
        $left = $total - array_sum($shares);
        if ($left < 0 || $left >= count($shares)) throw new RuntimeException('PACK_PRICE_NOT_CONSERVED');
        for ($i = 0; $i < $left; ++$i) ++$shares[$order[$i]];
        return $shares;
    }

    /** Quotient and remainder without overflowing the 64-bit product. */
    private static function mulDiv(int $a, int $b, int $d): array
    {
        if ($b === 0 || $a === 0) return [0, 0];
        if ($a <= intdiv(PHP_INT_MAX, $b)) {
            $p = $a * $b;
            return [intdiv($p, $d), $p % $d];
        }
        $q = $r = 0;
        $bq = intdiv($a, $d); $br = $a % $d;
        while ($b > 0) {
            if ($b & 1) {
                $r += $br; $q += $bq + intdiv($r, $d); $r %= $d;
            }
            $b = intdiv($b, 2);
            if ($b === 0) break;
            $br *= 2; $bq = 2 * $bq + intdiv($br, $d); $br %= $d;
        }
        return [$q, $r];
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
