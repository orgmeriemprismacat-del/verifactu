<?php
declare(strict_types=1);

require_once __DIR__ . '/CoursePromotionSequentialQuote.php';
require_once __DIR__ . '/CourseTemporalStackedEvidence.php';
require_once __DIR__ . '/CourseTemporalPromotionEnrollment.php';
require_once __DIR__ . '/CourseTemporalStackedSnapshotEnrollment.php';

/**
 * UC-020c/d: a *strict* pre-IDPAG contract for ACUM=1 combinations.
 *
 * This does not authorize a claim, start an enrollment, or write a snapshot.
 * The owner of CourseRegistrationPromotionGuard / UC107 writer must supply
 * the uniquely validated, server-read promocions row and later CAS-claim it
 * under FOR UPDATE, preserving exact fingerprint and the original UC107 txn.
 * Calling build() is not evidence that a coupon was claimed.
 */
final class CourseTemporalStackedCheckoutPlan
{
    public static function assertReadyBeforeSideEffects(mysqli $db): void
    {
        CourseTemporalPromotionEnrollment::assertAvailable($db);
        CourseTemporalStackedSnapshotEnrollment::assertAvailable($db);
    }

    /**
     * Build a deterministic quote from a *validated* server-read code row.
     * No browser amount / mode / ACUM or client fingerprint is used.
     *
     * This method deliberately handles only the already-discounted ACUM=1
     * path. A non-accumulative code replacing an earlier discount is a
     * separate confirmed single-coupon path (90 versus previous 80).
     */
    public static function quote(
        array $temporalProof, array $validatedCouponRow
    ): array {
        if (($temporalProof['origin'] ?? null) !== 'PROMOCIO_TEMPORAL'
            || ($temporalProof['source_table'] ?? null) !== 'descomptes') {
            throw new RuntimeException('COURSE_STACKED_TEMPORAL_PROOF_REQUIRED');
        }
        foreach (['base_amount','net_amount','discount_amount'] as $key) {
            if (!isset($temporalProof[$key])) {
                throw new RuntimeException('COURSE_STACKED_TEMPORAL_PROOF_REQUIRED');
            }
        }
        if (!in_array($validatedCouponRow['ACUM'] ?? null, [1, '1'], true)) {
            throw new RuntimeException('COURSE_STACKED_ACUM1_REQUIRED');
        }
        $base = self::cents($temporalProof['base_amount']);
        $previous = self::cents($temporalProof['net_amount']);
        $discount = self::cents($temporalProof['discount_amount']);
        if ($base <= $previous || $previous <= 0 || $discount !== $base - $previous) {
            throw new RuntimeException('COURSE_STACKED_TEMPORAL_AMOUNT_INVALID');
        }
        $quote = CoursePromotionSequentialQuote::calculate($base, $previous, $validatedCouponRow);
        if (($quote['acum'] ?? null) !== 1
            || ($quote['previous_net_cents'] ?? null) !== $previous
            || ($quote['existing_reduction_cents'] ?? null) !== $discount
            || ($quote['final_net_cents'] ?? 0) <= 0
            || ($quote['raises_price_against_current'] ?? true) !== false
            || ($quote['replaces_existing_discount'] ?? true) !== false) {
            throw new RuntimeException('COURSE_STACKED_QUOTE_NOT_CONSISTENT');
        }
        return $quote;
    }

    /**
     * The final claim fingerprint MUST be derived from the row locked by
     * UC-020d's owner, not from quote() or from a browser field.
     */
    public static function freezeAfterClaim(
        array $temporalProof, array $quote, string $lockedCouponFingerprint,
        int $idInsc, int $idpag
    ): array {
        return CourseTemporalStackedEvidence::freeze(
            $temporalProof, $quote, $lockedCouponFingerprint, $idInsc, $idpag
        );
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $m) !== 1) {
            throw new RuntimeException('COURSE_STACKED_DECIMAL_REQUIRED');
        }
        return (int) $m[1] * 100 + (int) $m[2];
    }
}
