<?php
declare(strict_types=1);

/**
 * UC-020c: pure immutable evidence for a *verified* two-part commercial
 * decision. Caller (#967) must have won the unique-code CAS, locked the
 * exact promocions row and obtained its DB-row fingerprint in the same WEB
 * enrollment transaction BEFORE inserting this evidence.
 *
 * No query, claim, INSERT, invoice or permission is performed here. This
 * cannot authorize checkout by itself and must not consume values from POST.
 */
final class CourseTemporalStackedEvidence
{
    public static function freeze(
        array $temporalProof,
        array $quote,
        string $couponRowFingerprint,
        int $idInsc,
        int $idpag
    ): array {
        if ($idInsc <= 0 || $idpag <= 0
            || ($temporalProof['origin'] ?? null) !== 'PROMOCIO_TEMPORAL'
            || ($temporalProof['source_table'] ?? null) !== 'descomptes'
            || ($quote['source_table'] ?? null) !== 'promocions'
            || ($quote['acum'] ?? null) !== 1
            || ($quote['replaces_existing_discount'] ?? null) !== false
            || ($quote['raises_price_against_current'] ?? null) !== false) {
            throw new RuntimeException('COURSE_STACKED_SOURCE_INVALID');
        }
        $temporalFingerprint = $temporalProof['rule_fingerprint'] ?? null;
        $quoteFingerprint = $quote['quote_fingerprint'] ?? null;
        foreach ([$temporalFingerprint, $quoteFingerprint, $couponRowFingerprint] as $fingerprint) {
            if (!is_string($fingerprint)
                || preg_match('/^[0-9a-f]{64}$/D', $fingerprint) !== 1) {
                throw new RuntimeException('COURSE_STACKED_SOURCE_FINGERPRINT_REQUIRED');
            }
        }
        $base = self::cents($temporalProof['base_amount'] ?? null);
        $previous = self::cents($temporalProof['net_amount'] ?? null);
        $first = self::cents($temporalProof['discount_amount'] ?? null);
        $id = $quote['promotion_id'] ?? null;
        $code = $quote['promotion_code'] ?? null;
        $mode = $quote['tipus_calc'] ?? null;
        $pct = $quote['promotion_percentage'] ?? null;
        if (!is_int($id) || $id <= 0
            || !is_string($code) || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code) !== 1
            || !is_int($mode) || !in_array($mode, [0, 1, 2], true)
            || ($mode === 0 && (!is_int($pct) || $pct < 1 || $pct >= 100))
            || ($mode !== 0 && $pct !== null)) {
            throw new RuntimeException('COURSE_STACKED_COUPON_INVALID');
        }
        foreach ([
            'original_base_cents' => $base,
            'previous_net_cents' => $previous,
            'promotion_basis_cents' => $previous,
            'existing_reduction_cents' => $first,
        ] as $field => $expected) {
            if (($quote[$field] ?? null) !== $expected) {
                throw new RuntimeException('COURSE_STACKED_PRICE_MISMATCH');
            }
        }
        $cut = $quote['promotion_reduction_cents'] ?? null;
        $total = $quote['total_reduction_cents'] ?? null;
        $final = $quote['final_net_cents'] ?? null;
        if (!is_int($cut) || !is_int($total) || !is_int($final)
            || $base <= $previous || $previous <= 0
            || $first !== $base - $previous
            || $cut <= 0 || $final <= 0
            || $previous - $cut !== $final
            || $total !== $first + $cut || $base - $total !== $final
            || ($mode === 0 && $cut !== intdiv($previous * $pct + 50, 100))) {
            throw new RuntimeException('COURSE_STACKED_COMPONENTS_INVALID');
        }

        // Compare the exact output of the authoritative pure pricing engine.
        // This checksum is not a signature or proof of coupon ownership.
        $quoted = ['UC020C:CODE:QUOTE:v1', $id, $code, 1, $mode, $pct,
            $base, $previous, $previous, $first, $cut, $total, $final];
        if (!hash_equals(hash('sha256', json_encode($quoted, JSON_THROW_ON_ERROR)),
            $quoteFingerprint)) {
            throw new RuntimeException('COURSE_STACKED_QUOTE_CHANGED');
        }
        $canonical = [
            'UC020C:STACKED:ENROLLMENT:v1', $idInsc, $idpag,
            $temporalFingerprint, $couponRowFingerprint, $quoteFingerprint,
            $id, $code, 1, $mode, $pct, $base, $previous,
            $first, $cut, $total, $final,
        ];
        return [
            'ID_INSC' => $idInsc, 'IDPAG' => $idpag,
            'TEMPORAL_RULE_FINGERPRINT' => $temporalFingerprint,
            'COUPON_ROW_FINGERPRINT' => $couponRowFingerprint,
            'QUOTE_FINGERPRINT' => $quoteFingerprint,
            'COUPON_ID' => $id, 'COUPON_CODE' => $code,
            'COUPON_ACUM' => 1, 'COUPON_MODE' => $mode,
            'COUPON_PERCENT' => $pct,
            'BASE_AMOUNT' => self::money($base),
            'TEMPORAL_NET_AMOUNT' => self::money($previous),
            'TEMPORAL_DISCOUNT_AMOUNT' => self::money($first),
            'COUPON_BASIS_AMOUNT' => self::money($previous),
            'COUPON_DISCOUNT_AMOUNT' => self::money($cut),
            'TOTAL_DISCOUNT_AMOUNT' => self::money($total),
            'FINAL_NET_AMOUNT' => self::money($final),
            'COMPOSITE_FINGERPRINT' => hash(
                'sha256', json_encode($canonical, JSON_THROW_ON_ERROR)
            ),
        ];
    }

    /**
     * Verify all monetary and checksum fields again at the DB boundary.
     * Never trust an array of values merely because it resembles a quote.
     */
    public static function assertMatches(
        array $row, array $temporalProof, int $idInsc, int $idpag
    ): void {
        $originalNet = self::cents($temporalProof['net_amount'] ?? null);
        $firstDiscount = self::cents($temporalProof['discount_amount'] ?? null);
        $base = self::cents($temporalProof['base_amount'] ?? null);
        $cut = self::cents($row['COUPON_DISCOUNT_AMOUNT'] ?? null);
        $final = self::cents($row['FINAL_NET_AMOUNT'] ?? null);
        $total = self::cents($row['TOTAL_DISCOUNT_AMOUNT'] ?? null);
        $quote = [
            'source_table' => 'promocions',
            'promotion_id' => $row['COUPON_ID'] ?? null,
            'promotion_code' => $row['COUPON_CODE'] ?? null,
            'acum' => $row['COUPON_ACUM'] ?? null,
            'tipus_calc' => $row['COUPON_MODE'] ?? null,
            'promotion_percentage' => $row['COUPON_PERCENT'] ?? null,
            'original_base_cents' => $base,
            'previous_net_cents' => $originalNet,
            'promotion_basis_cents' => $originalNet,
            'existing_reduction_cents' => $firstDiscount,
            'promotion_reduction_cents' => $cut,
            'total_reduction_cents' => $total,
            'final_net_cents' => $final,
            'quote_fingerprint' => $row['QUOTE_FINGERPRINT'] ?? null,
            'replaces_existing_discount' => false,
            'raises_price_against_current' => false,
        ];
        $reconstructed = self::freeze(
            $temporalProof, $quote, $row['COUPON_ROW_FINGERPRINT'] ?? '',
            $idInsc, $idpag
        );
        if ($row !== $reconstructed) {
            throw new RuntimeException('COURSE_STACKED_SNAPSHOT_REVALIDATION_FAILED');
        }
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $m) !== 1) {
            throw new RuntimeException('COURSE_STACKED_DECIMAL_INVALID');
        }
        return (int) $m[1] * 100 + (int) $m[2];
    }

    private static function money(int $amount): string
    {
        return intdiv($amount, 100) . '.'
            . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
