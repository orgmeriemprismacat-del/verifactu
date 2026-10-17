<?php
declare(strict_types=1);

require_once __DIR__ . '/CourseTemporalClaimedCouponQuote.php';
require_once __DIR__ . '/CourseTemporalStackedEvidence.php';

/**
 * UC-020c/020d: one-request handoff between the owner UC020d CAS and the
 * UC020c two-row WEB snapshot writer, within the SAME outer UC107 transaction.
 *
 * This is not a transaction manager or a payment gate. The owner must:
 *  - preflight both WEB snapshot schemas and validate the price BEFORE IDPAG/SMTP;
 *  - start the UC107 InnoDB transaction before calling claim();
 *  - use the same mysqli connection for both methods;
 *  - insert inscripcions with exactly the final net between the two calls;
 *  - call assertPairWritten() before UC107 commit and rollback on ANY error.
 *
 * The only claim is CourseRegistrationPromotionGuard::claimUnique(), owned
 * by UC020d (#1052); no second CAS or mutable catalogue lookup is added.
 * No live route calls this class until the owner integrates it and E2E passes.
 */
final class CourseTemporalStackedClaimTicket
{
    private bool $pairAttempted = false;
    private bool $pairWritten = false;

    private function __construct(
        private readonly mysqli $connection,
        private readonly array $temporalProof,
        private readonly array $quote,
        private readonly string $couponRowFingerprint,
        private readonly int $finalNetCents
    ) {}

    /**
     * Read-only schema/engine preflight, to be called by the UC107 owner
     * BEFORE allocating IDPAG, sending SMTP or writing any enrollment.
     * Only delegates to existing #978 readers; never supplies fallback tables.
     */
    public static function assertBeforeReservation(mysqli $db): void
    {
        // The old main/UC020c copy of CourseRegistrationPromotionGuard lacks
        // row-fingerprint CAS. A method named claimUnique is NOT sufficient.
        self::assertFingerprintCasOwnerLoaded();
        if (!is_callable(['CourseRegistrationPromotionGuard', 'assertTransactionalTables'])
            || !class_exists('CourseTemporalPromotionEnrollment', false)
            || !class_exists('CourseTemporalStackedSnapshotEnrollment', false)
            || !is_callable(['CourseTemporalPromotionEnrollment', 'assertAvailable'])
            || !is_callable(['CourseTemporalStackedSnapshotEnrollment', 'assertAvailable'])) {
            throw new RuntimeException('COURSE_STACKED_SNAPSHOT_PREFLIGHT_UNAVAILABLE');
        }
        // Validate the UC020d claim tables/locking assumptions as well.
        CourseRegistrationPromotionGuard::assertTransactionalTables($db);
        CourseTemporalPromotionEnrollment::assertAvailable($db);
        CourseTemporalStackedSnapshotEnrollment::assertAvailable($db);
    }

    /**
     * Validate the server-side offer and confirmed amount BEFORE the CAS.
     * The caller MUST have started the academic transaction; this method
     * does not begin/commit one and cannot prove the outer transaction scope.
     */
    public static function claim(
        mysqli $db, array $validatedUniquePromotion, array $temporalProof,
        string $confirmedFinalNet
    ): self {
        // Fail closed even if a caller skipped assertBeforeReservation().
        // No backwards-compatible fallback to main's legacy claimUnique.
        self::assertFingerprintCasOwnerLoaded();
        $candidate = CourseTemporalClaimedCouponQuote::fromValidatedUnique(
            $validatedUniquePromotion, $temporalProof
        );
        $quote = $candidate['quote'];
        $final = self::cents($confirmedFinalNet);
        if ($final <= 0 || $final !== ($quote['final_net_cents'] ?? null)) {
            throw new RuntimeException('COURSE_STACKED_PRICE_RECONFIRM');
        }
        // Explicit dependency on the UC020d owner, NEVER a replacement CAS.
        // The mandatory owner contract was checked before quote validation.
        // This call stays in the outer UC107 transaction and is the only CAS.
        // An exception means there is no ticket; the outer UC107 must roll
        // back the transaction and report a controlled reconfirmation/error.
        CourseRegistrationPromotionGuard::claimUnique($db, $validatedUniquePromotion);
        return new self(
            $db, $temporalProof, $quote,
            $candidate['coupon_row_fingerprint'], $final
        );
    }

    /**
     * Called once, only AFTER UC107 has persisted the enrollment row.
     * On failure the ticket is irreversibly spent in this PHP request:
     * never retry after a partial INSERT without rolling back the owner TX.
     *
     * @return array<string,mixed> non-authenticating evidence for comparison
     */
    public function insertPair(
        mysqli $db, int $idInsc, int $idpag, string $enrollmentNet
    ): array {
        if ($this->pairAttempted) {
            throw new RuntimeException('COURSE_STACKED_TICKET_ALREADY_USED');
        }
        // Even an invalid attempt cannot be retried within the request.
        $this->pairAttempted = true;
        if ($db !== $this->connection || $idInsc <= 0 || $idpag <= 0) {
            throw new RuntimeException('COURSE_STACKED_TRANSACTION_CONTEXT_CHANGED');
        }
        if (self::cents($enrollmentNet) !== $this->finalNetCents) {
            throw new RuntimeException('COURSE_STACKED_ENROLLMENT_NET_CHANGED');
        }
        $row = CourseTemporalStackedEvidence::freeze(
            $this->temporalProof, $this->quote,
            $this->couponRowFingerprint, $idInsc, $idpag
        );
        if (!class_exists('CourseTemporalStackedSnapshotEnrollment', false)
            || !is_callable(['CourseTemporalStackedSnapshotEnrollment', 'insertPair'])) {
            throw new RuntimeException('COURSE_STACKED_WRITER_NOT_LOADED');
        }
        // Existing UC020c writer owns both immutable inserts and re-read;
        // never catch its exception or fall back to a single/net-only row.
        CourseTemporalStackedSnapshotEnrollment::insertPair(
            $db, $this->temporalProof, $row, $idInsc, $idpag
        );
        $this->pairWritten = true;
        return $row;
    }

    /** Guard called by UC107 before it commits the existing transaction. */
    public function assertPairWritten(): void
    {
        if (!$this->pairWritten) {
            throw new RuntimeException('COURSE_STACKED_PAIR_NOT_WRITTEN');
        }
    }

    /**
     * Require the UC020d CAS-capable owner before any coupon consumption.
     * The legacy guard in main/#978 has claimUnique() but not the fingerprint
     * comparer nor the strict ACUM contract. This is a CODE-version gate,
     * not a substitute for the owner's SELECT FOR UPDATE / UPDATE ... USED=1.
     */
    private static function assertFingerprintCasOwnerLoaded(): void
    {
        if (!class_exists('CourseRegistrationPromotionGuard', false)
            || !is_callable(['CourseRegistrationPromotionGuard', 'claimUnique'])
            || !is_callable(['CourseRegistrationPromotionGuard', 'singleCodeAccumulation'])
            || !class_exists('CoursePromotionClaimFingerprint', false)
            || !is_callable(['CoursePromotionClaimFingerprint', 'matches'])) {
            throw new RuntimeException('COURSE_STACKED_FINGERPRINT_CAS_OWNER_REQUIRED');
        }
    }

    private static function cents(string $amount): int
    {
        if (preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $amount, $m) !== 1) {
            throw new RuntimeException('COURSE_STACKED_MONEY_INVALID');
        }
        return (int) $m[1] * 100 + (int) $m[2];
    }
}
