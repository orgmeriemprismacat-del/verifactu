<?php
declare(strict_types=1);

/**
 * UC-020c/020d coordination: the authority for cumulative eligibility is
 * promocions.ACUM from the exact server-read coupon row. It is NOT inferred
 * from descomptes.TIPUS, a browser flag, or a meeting-code row.
 *
 * DEC-UC020C-2026-10-17-02 now defines the approved arithmetic:
 * ACUM=1 applies the code on the already-discounted net; ACUM=0 applies
 * it to the original base without stacking. CoursePromotionSequentialQuote
 * implements these exact-cent cases. The unique-code claim and immutable
 * two-component WEB/PAY snapshot remain unavailable and fail closed.
 */
final class CourseTemporalPromotionAccumulationPolicy
{
    public static function assertAccumulable(string $sourceTable, mixed $acum): void
    {
        if ($sourceTable !== 'promocions' || !in_array($acum, [1, '1'], true)) {
            throw new RuntimeException('COURSE_TEMPORAL_STACKING_REQUIRES_ACUM_1');
        }
    }

    /**
     * Negative preflight only: even ACUM=1 will not start a stacked checkout.
     * This SELECT is not an eligibility decision and never marks USED=1.
     * Must run before IDPAG allocation, SMTP or any enrollment write.
     */
    public static function rejectIncompleteStack(
        mysqli $db, mixed $uniqueClaim, mixed $meetingClaim
    ): never {
        if (!is_string($uniqueClaim) || !is_string($meetingClaim)) {
            throw new RuntimeException('COURSE_TEMPORAL_STACKING_INPUT_INVALID');
        }
        if (trim($meetingClaim) !== '') {
            // trobades has no qualifying promocions.ACUM row.
            self::assertAccumulable('trobades', null);
        }

        $code = trim(explode('|', trim($uniqueClaim), 2)[0] ?? '');
        if (preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code) !== 1) {
            throw new RuntimeException('COURSE_TEMPORAL_STACKING_INPUT_INVALID');
        }

        $stmt = $db->prepare(
            'SELECT ID, CODI_DESCOMPTE, ACUM FROM promocions WHERE CODI_DESCOMPTE = ?'
        );
        if (!$stmt) {
            throw new RuntimeException('COURSE_TEMPORAL_STACKING_ACUM_READ_FAILED');
        }
        try {
            $stmt->bind_param('s', $code);
            if (!$stmt->execute()) {
                throw new RuntimeException('COURSE_TEMPORAL_STACKING_ACUM_READ_FAILED');
            }
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('COURSE_TEMPORAL_STACKING_SOURCE_AMBIGUOUS');
            }
            $stmt->bind_result($id, $storedCode, $acum);
            if (!$stmt->fetch() || (int) $id <= 0
                || !is_string($storedCode) || !hash_equals($code, $storedCode)) {
                throw new RuntimeException('COURSE_TEMPORAL_STACKING_SOURCE_INVALID');
            }
            self::assertAccumulable('promocions', $acum);
        } finally {
            $stmt->close();
        }

        // The sequential calculation IS approved and implemented in
        // CoursePromotionSequentialQuote: ACUM=1 uses the current net.
        // What remains unavailable is the atomic claim + immutable dual
        // WEB/SIF evidence, not the pricing formula. Refuse checkout until
        // that complete integration is present (owner #967).
        throw new RuntimeException('COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY');
    }
}
