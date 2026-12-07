<?php
declare(strict_types=1);

/**
 * UC-020d. Conservative classification of read-only WEB evidence.
 * Neither USED=1 nor the legacy PAGAMENT column proves a settled SIF charge.
 * This policy never authorizes release, reuse, cancellation or an invoice.
 */
final class CoursePromotionClaimAudit
{
    public const METRICS = [
        'snapshot_count', 'missing_enrollment_count', 'idpag_mismatch_count',
        'net_mismatch_count', 'code_mismatch_count', 'legacy_unpaid_count',
        'legacy_positive_payment_count', 'legacy_invalid_payment_count',
    ];

    /** @return array{status:string,requires_review:bool} */
    public static function classify(array $row): array
    {
        $used = self::nonNegativeInt($row['USED'] ?? null);
        if ($used === null || $used > 1) {
            return self::result('REVIEW_UNKNOWN_USED_STATE');
        }
        $counts = [];
        foreach (self::METRICS as $key) {
            $count = self::nonNegativeInt($row[$key] ?? null);
            if ($count === null) {
                return self::result('REVIEW_INCOMPLETE_EVIDENCE');
            }
            $counts[$key] = $count;
        }
        $n = $counts['snapshot_count'];
        if ($n > 1) {
            return self::result('REVIEW_MULTIPLE_SNAPSHOTS');
        }
        if ($counts['missing_enrollment_count'] > 0) {
            return self::result('REVIEW_MISSING_ENROLLMENT');
        }
        if ($counts['idpag_mismatch_count'] > 0 || $counts['net_mismatch_count'] > 0
            || $counts['code_mismatch_count'] > 0) {
            return self::result('REVIEW_INCONSISTENT_SNAPSHOT');
        }
        if ($n === 0) {
            // May be an older, valid redemption without the additive snapshot.
            return self::result($used === 1 ? 'REVIEW_USED_WITHOUT_NEW_SNAPSHOT' : 'NO_NEW_APPLICATION');
        }
        if ($used !== 1) {
            return self::result('REVIEW_SNAPSHOT_WITHOUT_USED_CLAIM');
        }
        if ($counts['legacy_invalid_payment_count'] > 0
            || $counts['legacy_unpaid_count'] + $counts['legacy_positive_payment_count'] !== 1) {
            return self::result('REVIEW_LEGACY_PAYMENT_UNCLEAR');
        }
        if ($counts['legacy_unpaid_count'] === 1) {
            // UC-106 allows an enrollment to remain unpaid without auto expiry.
            return self::result('REVIEW_ENROLLED_UNPAID_NO_AUTO_RELEASE');
        }
        // Positive legacy PAGAMENT does not prove SIF ledger/payment/callback.
        return self::result('REVIEW_LEGACY_PAYMENT_NOT_SIF_CONFIRMED');
    }

    /** @param iterable<array<string,mixed>> $rows
     *  @return array{total:int,requires_review:int,by_status:array<string,int>}
     */
    public static function summarize(iterable $rows): array
    {
        $summary = ['total' => 0, 'requires_review' => 0, 'by_status' => []];
        foreach ($rows as $row) {
            $decision = self::classify($row);
            $summary['total']++;
            if ($decision['requires_review']) {
                $summary['requires_review']++;
            }
            $key = $decision['status'];
            $summary['by_status'][$key] = ($summary['by_status'][$key] ?? 0) + 1;
        }
        ksort($summary['by_status']);
        return $summary;
    }

    /**
     * Report anomalies that are invisible when the audit starts at promocions:
     * UNIQUE snapshots referencing a missing promotion, and duplicate codes.
     * Counts are aggregated; never return coupons, IDPAG or holder details.
     * @return array{counts:array<string,int>,requires_review:bool}
     */
    public static function summarizeIntegrity(array $metrics): array
    {
        $names = ['orphan_unique_snapshot_count', 'duplicate_promotion_code_groups'];
        $counts = [];
        foreach ($names as $name) {
            $value = self::nonNegativeInt($metrics[$name] ?? null);
            if ($value === null) {
                throw new RuntimeException('COURSE_PROMOTION_AUDIT_INTEGRITY_INVALID');
            }
            $counts[$name] = $value;
        }
        return [
            'counts' => $counts,
            'requires_review' => $counts['orphan_unique_snapshot_count'] > 0
                || $counts['duplicate_promotion_code_groups'] > 0,
        ];
    }

    private static function nonNegativeInt(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $text = (string) $value;
        if (!preg_match('/^(0|[1-9][0-9]{0,10})$/D', $text)) {
            return null;
        }
        $integer = (int) $text;
        return $integer >= 0 && (string) $integer === $text ? $integer : null;
    }

    /** @return array{status:string,requires_review:bool} */
    private static function result(string $status): array
    {
        return ['status' => $status, 'requires_review' => $status !== 'NO_NEW_APPLICATION'];
    }
}
