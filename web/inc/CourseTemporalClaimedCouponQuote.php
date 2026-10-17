<?php
declare(strict_types=1);

require_once __DIR__ . '/CoursePromotionSequentialQuote.php';

/**
 * UC-020c ↔ UC-020d: PURE adapter for the already server-validated UNIQUE
 * result from CourseRegistrationPromotionGuard / CourseRegistrationPriceGuard.
 *
 * This does not check a live coupon, authorize its use, perform CAS, freeze a
 * snapshot or accept any input from POST. The outer UC107 transaction must
 * invoke the UC020d lock/CAS claim on the SAME validated result before saving
 * the two WEB proofs. Hashes here are correlation checks, not signatures.
 */
final class CourseTemporalClaimedCouponQuote
{
    /** @return array{quote:array<string,mixed>,coupon_row_fingerprint:string,base_tariff_proof:string} */
    public static function fromValidatedUnique(array $promotion, array $temporalProof): array
    {
        $fp = $promotion['row_fingerprint'] ?? null;
        $tariffFp = $promotion['base_price_proof'] ?? null;
        if (($temporalProof['source_table'] ?? null) !== 'descomptes'
            || ($temporalProof['origin'] ?? null) !== 'PROMOCIO_TEMPORAL'
            || ($promotion['kind'] ?? null) !== 'UNIQUE'
            || ($promotion['acum'] ?? null) !== 1
            || !is_int($promotion['id'] ?? null) || $promotion['id'] <= 0
            || !is_string($promotion['code'] ?? null)
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $promotion['code']) !== 1
            || !self::fingerprint($fp) || !self::fingerprint($tariffFp)
            || !self::fingerprint($temporalProof['rule_fingerprint'] ?? null)
            || !is_int($promotion['base_price_id'] ?? null)
            || ($promotion['base_price_id'] !== ($temporalProof['price_id'] ?? null))) {
            throw new RuntimeException('COURSE_STACKED_VALIDATED_SOURCE_REQUIRED');
        }
        $base = self::money($temporalProof['base_amount'] ?? null);
        $previous = self::money($temporalProof['net_amount'] ?? null);
        $first = self::money($temporalProof['discount_amount'] ?? null);
        $solo = $promotion['net_cents'] ?? null;
        if ($base <= 0 || $previous <= 0 || $previous >= $base
            || $first !== $base - $previous
            || !is_int($promotion['base_price_cents'] ?? null)
            || $base !== $promotion['base_price_cents']
            || !is_int($solo) || $solo <= 0 || $solo >= $base) {
            throw new RuntimeException('COURSE_STACKED_VALIDATED_PRICE_MISMATCH');
        }
        $mode = $promotion['mode'] ?? null;
        $pct = $promotion['pct'] ?? null;
        if (!in_array($mode, ['PERCENT','AMOUNT','FIXED'], true)) {
            throw new RuntimeException('COURSE_STACKED_VALIDATED_MODE_INVALID');
        }
        if ($mode === 'PERCENT') {
            if (!is_int($pct) || $pct < 1 || $pct >= 100
                || $solo !== $base - intdiv($base * $pct + 50, 100)) {
                throw new RuntimeException('COURSE_STACKED_VALIDATED_PERCENT_MISMATCH');
            }
        } elseif ($pct !== null) {
            throw new RuntimeException('COURSE_STACKED_VALIDATED_PERCENT_MISMATCH');
        }
        $row = [
            'ID' => $promotion['id'],
            'CODI_DESCOMPTE' => $promotion['code'],
            // These flags are NOT re-read here: UC020d's validated result
            // must be claimed atomically under lock by the outer caller.
            'ACUM' => 1, 'USED' => 0, 'VALID_NOW' => 1,
            'TIPUS_CALC' => ['PERCENT'=>0,'AMOUNT'=>1,'FIXED'=>2][$mode],
            'PERCENTATGE' => $mode === 'PERCENT' ? $pct : null,
            'PREU' => $mode === 'AMOUNT' ? self::amount($base - $solo) : null,
            'PREU_FIX' => $mode === 'FIXED' ? self::amount($solo) : null,
        ];
        $quote = CoursePromotionSequentialQuote::calculate($base, $previous, $row);
        if (($quote['original_base_cents'] ?? null) !== $base
            || ($quote['existing_reduction_cents'] ?? null) !== $first
            || ($quote['source_table'] ?? null) !== 'promocions') {
            throw new RuntimeException('COURSE_STACKED_VALIDATED_QUOTE_MISMATCH');
        }
        return [
            'quote' => $quote,
            'coupon_row_fingerprint' => $fp,
            'base_tariff_proof' => $tariffFp,
        ];
    }

    private static function fingerprint(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{64}$/D', $value) === 1;
    }

    private static function money(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $m) !== 1) {
            throw new RuntimeException('COURSE_STACKED_VALIDATED_MONEY_INVALID');
        }
        return (int)$m[1] * 100 + (int)$m[2];
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents,100) . '.' . str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
}
