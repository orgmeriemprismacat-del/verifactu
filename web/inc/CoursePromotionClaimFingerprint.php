<?php
declare(strict_types=1);

/**
 * UC-020d — binds a server-validated unique coupon to the exact WEB row.
 * The fingerprint is transient; never log it or expose holder identity.
 * A claim must lock/reload and compare the row before marking USED=1.
 */
final class CoursePromotionClaimFingerprint
{
    private const FIELDS = [
        'ID', 'CODI_DESCOMPTE', 'DNI', 'MES', 'CURS', 'PERCENTATGE',
        'USED', 'DATAI', 'DATAF', 'TIPUS_CALC', 'PREU', 'PREU_FIX', 'ACUM',
    ];

    /** @param array<string,mixed> $row */
    public static function fingerprint(array $row): string
    {
        $normalized = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $row)) {
                throw new RuntimeException('COURSE_PROMOTION_CLAIM_EVIDENCE_INCOMPLETE');
            }
            $value = $row[$field];
            if ($value !== null && !is_scalar($value)) {
                throw new RuntimeException('COURSE_PROMOTION_CLAIM_EVIDENCE_INVALID');
            }
            $normalized[] = $value === null ? null : (string) $value;
        }
        return hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));
    }

    /** @param array<string,mixed> $lockedRow */
    public static function matches(mixed $expected, array $lockedRow): bool
    {
        return is_string($expected)
            && preg_match('/^[a-f0-9]{64}$/D', $expected) === 1
            && hash_equals($expected, self::fingerprint($lockedRow));
    }
}
