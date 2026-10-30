<?php
declare(strict_types=1);

/**
 * UC-020c/020d — pure, exact-cent calculation for an already VERIFIED
 * server-read promocions row. DEC-UC020C-2026-10-17-02.
 *
 * This class neither authorizes coupon usage nor performs a claim: the
 * caller/owner (#967) must validate holder, applicability, current window,
 * USED=0, canonical code and row fingerprint under the enrollment lock.
 * Do not accept a browser payload as the $codeRow.
 */
final class CoursePromotionSequentialQuote
{
    /**
     * @return array<string,int|string|bool|array<string,int>>
     * @param array<string,mixed> $codeRow From verified WEB promocions.
     */
    public static function calculate(
        int $baseCents, int $preexistingNetCents, array $codeRow
    ): array {
        if ($baseCents <= 0 || $preexistingNetCents <= 0
            || $preexistingNetCents > $baseCents || $baseCents > 99999999999) {
            throw new RuntimeException('COURSE_PROMOTION_BASE_INVALID');
        }
        $id = self::uint($codeRow['ID'] ?? null, 'COURSE_PROMOTION_ROW_ID_INVALID');
        if ($id <= 0) {
            throw new RuntimeException('COURSE_PROMOTION_ROW_ID_INVALID');
        }
        $code = $codeRow['CODI_DESCOMPTE'] ?? null;
        if (!is_string($code) || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code) !== 1) {
            throw new RuntimeException('COURSE_PROMOTION_CODE_INVALID');
        }
        $acum = self::uint($codeRow['ACUM'] ?? null, 'COURSE_PROMOTION_ACUM_INVALID');
        if ($acum !== 0 && $acum !== 1) {
            throw new RuntimeException('COURSE_PROMOTION_ACUM_INVALID');
        }
        $mode = self::uint($codeRow['TIPUS_CALC'] ?? null, 'COURSE_PROMOTION_MODE_INVALID');
        if (!in_array($mode, [0, 1, 2], true)) {
            throw new RuntimeException('COURSE_PROMOTION_MODE_INVALID');
        }
        if (self::uint($codeRow['USED'] ?? null, 'COURSE_PROMOTION_ALREADY_CLAIMED') !== 0) {
            throw new RuntimeException('COURSE_PROMOTION_ALREADY_CLAIMED');
        }
        // VALID_NOW must be obtained by a SQL expression evaluated in the
        // same MySQL session/transaction; never from DateTime/PHP or POST.
        if (self::uint($codeRow['VALID_NOW'] ?? null,
                'COURSE_PROMOTION_SOURCE_NOT_CURRENT') !== 1) {
            throw new RuntimeException('COURSE_PROMOTION_SOURCE_NOT_CURRENT');
        }

        $basis = $acum === 1 ? $preexistingNetCents : $baseCents;
        if ($mode === 0) {
            $pct = self::uint($codeRow['PERCENTATGE'] ?? null,
                'COURSE_PROMOTION_PERCENT_INVALID');
            if ($pct < 1 || $pct >= 100) {
                throw new RuntimeException('COURSE_PROMOTION_PERCENT_INVALID');
            }
            // The promotion's percentage is always on its own selected
            // basis, which may be the original base OR the already-net.
            $reduction = intdiv($basis * $pct + 50, 100);
        } elseif ($mode === 1) {
            $pct = null;
            $reduction = self::cents($codeRow['PREU'] ?? null,
                'COURSE_PROMOTION_AMOUNT_INVALID');
        } else {
            $pct = null;
            // TIPUS_CALC=2 is an ABSOLUTE final price, not an amount off.
            // Never raise an already discounted customer's price.
            $fixed = self::cents($codeRow['PREU_FIX'] ?? null,
                'COURSE_PROMOTION_FIXED_INVALID');
            $reduction = $basis - $fixed;
        }
        if ($reduction <= 0 || $reduction >= $basis) {
            throw new RuntimeException('COURSE_PROMOTION_NET_NOT_PAYABLE');
        }

        $final = $basis - $reduction;
        $first = $acum === 1 ? $baseCents - $preexistingNetCents : 0;
        $total = $baseCents - $final;
        if ($first < 0 || $total !== $first + $reduction || $total >= $baseCents) {
            throw new RuntimeException('COURSE_PROMOTION_COMPONENTS_MISMATCH');
        }

        // Checksum for comparing a quote to a locked reread, NOT a signature,
        // not fiscal provenance and not a substitute for the coupon CAS.
        $canonical = [
            'UC020C:CODE:QUOTE:v1', $id, $code, $acum, $mode, $pct,
            $baseCents, $preexistingNetCents, $basis,
            $first, $reduction, $total, $final,
        ];
        return [
            'source_table' => 'promocions',
            'promotion_id' => $id,
            'promotion_code' => $code,
            'acum' => $acum,
            'tipus_calc' => $mode,
            'promotion_percentage' => $pct,
            'original_base_cents' => $baseCents,
            'previous_net_cents' => $preexistingNetCents,
            'promotion_basis_cents' => $basis,
            'existing_reduction_cents' => $first,
            'promotion_reduction_cents' => $reduction,
            'total_reduction_cents' => $total,
            'final_net_cents' => $final,
            // ACUM=0 intentionally REPLACES the earlier reduction. That can
            // even result in a higher quote (e.g. 80 -> 90). The checkout
            // must explicitly re-confirm the new amount, never switch it
            // behind the customer's back.
            'replaces_existing_discount' => $acum === 0 && $preexistingNetCents < $baseCents,
            'raises_price_against_current' => $acum === 0 && $final > $preexistingNetCents,
            'components_cents' => [
                'existing' => $first,
                'promotion' => $reduction,
            ],
            'quote_fingerprint' => hash(
                'sha256', json_encode($canonical, JSON_THROW_ON_ERROR)
            ),
        ];
    }

    private static function uint(mixed $value, string $error): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^(0|[1-9][0-9]{0,11})$/D', (string) $value) !== 1) {
            throw new RuntimeException($error);
        }
        return (int) $value;
    }

    private static function cents(mixed $value, string $error): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException($error);
        }
        $string = (string) $value;
        if (preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $string, $m) !== 1) {
            throw new RuntimeException($error);
        }
        return (int) $m[1] * 100
            + (int) str_pad($m[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }
}
