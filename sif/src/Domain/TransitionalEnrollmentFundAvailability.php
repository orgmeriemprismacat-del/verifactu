<?php
declare(strict_types=1);

namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

/**
 * Transitional read-only monetary availability. No new ledger, credit or invoice.
 * All amounts must come from the authoritative, reconciled server-side snapshot.
 * This result is an upper bound, NOT authorization to execute a transfer/refund.
 */
final class TransitionalEnrollmentFundAvailability
{
    public static function calculate(
        int $ledgerCents,
        int $webPaymentCents,
        ?int $protectedCents,
        ?int $reservedCents,
        bool $originalReceiptsVerified,
        bool $economicOwnerVerified
    ): array {
        if ($ledgerCents < 0 || $webPaymentCents < 0
            || ($protectedCents !== null && $protectedCents < 0)
            || ($reservedCents !== null && $reservedCents < 0)) {
            throw SifException::validation('Negative transitional enrollment amount');
        }

        // Null means unknown, not zero. Never make historical or unverified
        // money available simply because a commercial projection shows it.
        if (!$originalReceiptsVerified || !$economicOwnerVerified
            || $protectedCents === null || $reservedCents === null
            || $ledgerCents !== $webPaymentCents) {
            return self::review($ledgerCents, 'UNRECONCILED_EVIDENCE');
        }
        // protectedCents is the current enforceable price/retention, not
        // invoice face value. A prepayment invoice can exceed real receipts.
        $protected = min($ledgerCents, $protectedCents);
        $released = $ledgerCents - $protected;
        if ($reservedCents > $released) {
            return self::review($ledgerCents, 'RESERVATION_EXCEEDS_RELEASED_FUNDS');
        }

        return [
            'status' => 'CALCULATED',
            'held_cents' => $ledgerCents,
            'protected_cents' => $protected,
            'reserved_cents' => $reservedCents,
            'available_cents' => $released - $reservedCents,
            'reason' => null,
        ];
    }

    private static function review(int $held, string $reason): array
    {
        return [
            'status' => 'REVIEW',
            'held_cents' => $held,
            'protected_cents' => null,
            'reserved_cents' => null,
            'available_cents' => 0,
            'reason' => $reason,
        ];
    }
}
