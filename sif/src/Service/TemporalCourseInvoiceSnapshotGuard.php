<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-020c defense-in-depth at the final invoice builder boundary.
 *
 * The signed Redsys intent, a manual legacy receipt and recovered operation
 * may reach LegacyCourseInvoicePayloadBuilder without a fresh WEB query.
 * This guard only rejects incomplete/inconsistent temporal commercial data.
 * It does NOT authenticate or replace the WEB fingerprint validation done by
 * TemporalCourseSnapshotPolicy at the original snapshot intake.
 */
final class TemporalCourseInvoiceSnapshotGuard
{
    public static function assertReady(array $snapshot): void
    {
        $inscription = $snapshot['inscription'] ?? null;
        $discount = $snapshot['discount'] ?? null;
        $type = is_array($inscription) ? (int) ($inscription['TIPUS_DESC'] ?? 0) : 0;
        $origin = is_array($discount) ? ($discount['origin'] ?? null) : null;
        $temporalType = $type >= 11 && $type <= 99;
        if (!$temporalType && $origin !== 'PROMOCIO_TEMPORAL') {
            return;
        }

        // Unknown source, forged caller snapshot or unapproved combination
        // must never generate a NET-only fiscal invoice for UC-020c.
        if (!$temporalType || !is_array($discount)
            || $origin !== 'PROMOCIO_TEMPORAL'
            || ($discount['mode'] ?? null) !== 'PERCENT'
            || ($discount['code'] ?? null) !== null
            || array_key_exists('components', $discount)
            || !self::positiveId($discount['id'] ?? null)
            || !is_array($inscription)) {
            throw SifException::conflict('Temporal course invoice requires original frozen discount');
        }

        $base = self::cents($discount['base'] ?? null);
        $reduction = self::cents($discount['amount'] ?? null);
        $net = self::cents($inscription['A_PAGAR'] ?? null);
        if ($base <= $net || $net <= 0 || $reduction <= 0
            || $base - $reduction !== $net) {
            throw SifException::conflict('Temporal course invoice frozen gross/net mismatch');
        }

        $pct = $discount['pct'] ?? null;
        if (!is_int($pct) || $pct < 1 || $pct >= 100
            || $base - intdiv($base * $pct + 50, 100) !== $net) {
            throw SifException::conflict('Temporal course invoice percent disagrees with frozen price');
        }

        $payment = $snapshot['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::conflict('Temporal course invoice requires payment contract');
        }
        if (array_key_exists('contract_total', $payment)
            && self::cents($payment['contract_total']) !== $net) {
            throw SifException::conflict('Temporal course invoice contract total differs from enrollment');
        }
        // A split receipt without a frozen contract cannot reconstruct
        // cumulative discount coverage from an untrusted current amount.
        if (!array_key_exists('contract_total', $payment)) {
            foreach (['paid_before', 'covered_before'] as $key) {
                if (isset($payment[$key]) && self::cents($payment[$key]) !== 0) {
                    throw SifException::conflict('Temporal course installment requires frozen contract total');
                }
            }
        }
    }

    private static function positiveId(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && preg_match('/^[1-9][0-9]{0,10}$/D', (string) $value) === 1;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $m) !== 1) {
            throw SifException::conflict('Temporal course invoice requires exact frozen cents');
        }
        return (int) $m[1] * 100 + (int) $m[2];
    }
}
