<?php
declare(strict_types=1);

/**
 * UC-020c: pure proof of an already selected WEB descomptes catalogue row.
 *
 * This helper is deliberately NOT a selector, a payment authorization or a
 * fiscal writer. The caller must choose one applicable row server-side and
 * provide UNIX_TIMESTAMP(DATAI/DATAF) from the same MySQL read. No browser
 * prices, coupon claims or local-time parsing are accepted as evidence.
 */
final class CourseTemporalPromotionProof
{
    /**
     * @param array<string,mixed> $row Selected descomptes row with
     *   ID, ID_PREU, TIPUS, CURS, MES, PERCENTATGE, PREU,
     *   START_EPOCH=UNIX_TIMESTAMP(DATAI), END_EPOCH=UNIX_TIMESTAMP(DATAF).
     * @return array<string,int|string|null> Commercial evidence, not a fiscal receipt.
     */
    public static function fromSelectedRow(
        array $row,
        int $priceId,
        string $courseCode,
        string $hours,
        string $edition,
        string $baseAmount,
        int $evaluatedAtEpoch
    ): array {
        if ($priceId <= 0 || $courseCode === '' || $hours === '' || $edition === ''
            || $evaluatedAtEpoch < 0) {
            throw new RuntimeException('COURSE_TEMPORAL_CONTEXT_INVALID');
        }
        $id = self::unsigned($row['ID'] ?? null, 'COURSE_TEMPORAL_RULE_ID_INVALID');
        $sourcePriceId = self::unsigned($row['ID_PREU'] ?? null, 'COURSE_TEMPORAL_PRICE_ID_INVALID');
        $type = self::unsigned($row['TIPUS'] ?? null, 'COURSE_TEMPORAL_TYPE_INVALID');
        if ($id <= 0 || $sourcePriceId !== $priceId || $type < 11 || $type > 99) {
            throw new RuntimeException('COURSE_TEMPORAL_RULE_NOT_APPLICABLE');
        }

        $courseScope = $row['CURS'] ?? null;
        $editionScope = $row['MES'] ?? null;
        if (!is_string($courseScope) || !is_string($editionScope)
            || !in_array($courseScope, ['TOTS', $courseCode, $hours], true)
            || !in_array($editionScope, ['TOTS', $edition], true)) {
            throw new RuntimeException('COURSE_TEMPORAL_SCOPE_INVALID');
        }

        // MySQL TIMESTAMP is an instant. Passing epoch seconds avoids a PHP
        // versus MySQL session-timezone discrepancy around DST transitions.
        $starts = self::unsigned($row['START_EPOCH'] ?? null, 'COURSE_TEMPORAL_WINDOW_INVALID');
        $ends = ($row['END_EPOCH'] ?? null) === null ? null
            : self::unsigned($row['END_EPOCH'], 'COURSE_TEMPORAL_WINDOW_INVALID');
        if (($ends !== null && $ends < $starts) || $evaluatedAtEpoch < $starts
            || ($ends !== null && $evaluatedAtEpoch > $ends)) {
            throw new RuntimeException('COURSE_TEMPORAL_NOT_CURRENT');
        }

        $base = self::cents($baseAmount);
        $net = self::cents($row['PREU'] ?? null);
        // A zero-net offer has no Redsys receipt, so the current UC-020c
        // payment-driven fiscal handoff cannot issue it safely. Fail closed
        // until a separate zero-consideration flow is explicitly approved.
        if ($base <= 0 || $net <= 0 || $net >= $base) {
            throw new RuntimeException('COURSE_TEMPORAL_PRICE_INVALID');
        }
        $pct = self::unsigned($row['PERCENTATGE'] ?? null, 'COURSE_TEMPORAL_PERCENT_INVALID');
        if ($pct < 1 || $pct >= 100) {
            throw new RuntimeException('COURSE_TEMPORAL_PERCENT_INVALID');
        }
        // Approved UC-020c rule: PERCENTATGE is the percentage off the
        // original base tariff, never a flag for a fixed-amount reduction.
        // Round the reduction half-up once in integer cents.
        if ($base - intdiv($base * $pct + 50, 100) !== $net) {
            throw new RuntimeException('COURSE_TEMPORAL_PERCENT_MISMATCH');
        }
        $canonical = [
            'UC020C:ENROLLMENT:v2', $id, $sourcePriceId, $type, $courseScope, $editionScope,
            $courseCode, $hours, $edition,
            $starts, $ends, $pct, $base, $net,
        ];
        return [
            'origin' => 'PROMOCIO_TEMPORAL',
            'source_table' => 'descomptes',
            'discount_id' => $id,
            'discount_type' => $type,
            'price_id' => $sourcePriceId,
            'course_scope' => $courseScope,
            'edition_scope' => $editionScope,
            // Immutable selection context; future edits to curs.HORES,
            // curs.ID_PREU or an edition's pricing cannot retroactively
            // reclassify an already-accepted course promotion.
            'enrollment_course_code' => $courseCode,
            'enrollment_hours' => $hours,
            'enrollment_edition' => $edition,
            'valid_from_epoch' => $starts,
            'valid_to_epoch' => $ends,
            'evaluated_at_epoch' => $evaluatedAtEpoch,
            'base_amount' => self::amount($base),
            'discount_amount' => self::amount($base - $net),
            'net_amount' => self::amount($net),
            'discount_pct' => $pct,
            'mode' => 'PERCENT',
            'rule_fingerprint' => hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR)),
        ];
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException('COURSE_TEMPORAL_MONEY_INVALID');
        }
        $money = trim((string) $value);
        if (!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D', $money, $m)) {
            throw new RuntimeException('COURSE_TEMPORAL_MONEY_INVALID');
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function unsigned(mixed $value, string $error): int
    {
        if ((!is_int($value) && !is_string($value))
            || !preg_match('/^(0|[1-9][0-9]{0,11})$/D', (string) $value)) {
            throw new RuntimeException($error);
        }
        return (int) $value;
    }
}
