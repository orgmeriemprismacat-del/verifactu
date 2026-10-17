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
        $rawType = is_array($inscription) ? ($inscription['TIPUS_DESC'] ?? null) : null;
        $origin = is_array($discount) ? ($discount['origin'] ?? null) : null;
        $temporalType = self::isExactTemporalType($rawType);

        // A caller cannot evade UC020c by relabeling the inscription or
        // top-level origin while still presenting the frozen temporal pair.
        // Generic component discounts that contain no temporal source and
        // carry no stacked checksum remain in their own fiscal pathways.
        $hasStackedMarker = is_array($discount)
            && array_key_exists('stacked_composite_fingerprint', $discount);
        $hasTemporalPart = false;
        if (is_array($discount) && is_array($discount['components'] ?? null)) {
            foreach ($discount['components'] as $piece) {
                if (is_array($piece)
                    && ($piece['origin'] ?? null) === 'PROMOCIO_TEMPORAL') {
                    $hasTemporalPart = true;
                    break;
                }
            }
        }
        if (!$temporalType && $origin !== 'PROMOCIO_TEMPORAL'
            && !$hasStackedMarker && !$hasTemporalPart) {
            return;
        }
        if (!$temporalType) {
            throw SifException::conflict('Temporal course fiscal origin/type mismatch');
        }

        // A verified, WEB-frozen ACUM=1 pair is a separate contract from
        // the historic single temporal discount. Never relax the old path.
        if (is_array($discount) && array_key_exists('components', $discount)) {
            self::assertTrustedStackedComponents($snapshot);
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

    /**
     * Defense in depth for the ACUM=1 two-component fiscal projection.
     * The upstream repository MUST have read both WEB rows and called
     * TemporalCourseStackedSnapshotPolicy::fromRows; a digest in an array
     * is NOT an authentication token or permission to bypass that reader.
     *
     * This final guard runs for signed Redsys intent, manual invoice and
     * recovery calls that may not have direct access to WEB anymore.
     */
    public static function assertTrustedStackedComponents(array $snapshot): void
    {
        $inscription = $snapshot['inscription'] ?? null;
        $discount = $snapshot['discount'] ?? null;
        $payment = $snapshot['payment'] ?? null;
        if (getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') !== '1'
            || !is_array($inscription) || !is_array($discount) || !is_array($payment)
            || !self::isExactTemporalType($inscription['TIPUS_DESC'] ?? null)
            || ($discount['origin'] ?? null) !== 'PROMOCIO_TEMPORAL'
            || ($discount['mode'] ?? null) !== 'PERCENT'
            || !array_key_exists('code', $discount) || $discount['code'] !== null
            || !self::positiveId($discount['id'] ?? null)
            || !is_int($discount['pct'] ?? null)
            || !isset($discount['stacked_composite_fingerprint'])
            || !is_string($discount['stacked_composite_fingerprint'])
            || preg_match('/^[0-9a-f]{64}$/D',
                $discount['stacked_composite_fingerprint']) !== 1) {
            throw SifException::conflict('Frozen stacked course proof is missing or invalid');
        }

        $components = $discount['components'] ?? null;
        if (!is_array($components) || !array_is_list($components) || count($components) !== 2
            || !is_array($components[0]) || !is_array($components[1])) {
            throw SifException::conflict('Frozen stacked course requires exactly two reductions');
        }
        [$temporal, $coupon] = $components;
        $base = self::cents($discount['base'] ?? null);
        $total = self::cents($discount['amount'] ?? null);
        $net = self::cents($inscription['A_PAGAR'] ?? null);
        $first = self::cents($temporal['amount'] ?? null);
        $second = self::cents($coupon['amount'] ?? null);
        $firstNet = $base - $first;
        if ($base <= 0 || $first <= 0 || $second <= 0 || $firstNet <= 0
            || $net <= 0 || $firstNet - $second !== $net
            || $first + $second !== $total || $base - $total !== $net) {
            throw SifException::conflict('Frozen stacked reductions do not match course payable');
        }
        $originalPct = $discount['pct'];
        if ($originalPct < 1 || $originalPct >= 100
            || intdiv($base * $originalPct + 50, 100) !== $first
            || ($temporal['origin'] ?? null) !== 'PROMOCIO_TEMPORAL'
            || ($temporal['mode'] ?? null) !== 'PERCENT'
            || !array_key_exists('code', $temporal) || $temporal['code'] !== null
            || ($temporal['id'] ?? null) !== $discount['id']
            || ($temporal['pct'] ?? null) !== $originalPct) {
            throw SifException::conflict('Frozen original temporal component is inconsistent');
        }
        $mode = $coupon['mode'] ?? null;
        $pct = $coupon['pct'] ?? null;
        if (($coupon['origin'] ?? null) !== 'CODI_PROMO'
            || !self::positiveId($coupon['id'] ?? null)
            || !is_string($coupon['code'] ?? null)
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $coupon['code']) !== 1
            || !in_array($mode, ['PERCENT', 'AMOUNT', 'FIXED'], true)
            || ($mode === 'PERCENT'
                && (!is_int($pct) || $pct < 1 || $pct >= 100
                    || intdiv($firstNet * $pct + 50, 100) !== $second))
            || ($mode !== 'PERCENT' && $pct !== null)) {
            throw SifException::conflict('Frozen stacked coupon component is inconsistent');
        }

        $paymentAmount = self::cents($payment['amount'] ?? null);
        if ($paymentAmount <= 0 || $paymentAmount > $net) {
            throw SifException::conflict('Frozen stacked receipt amount invalid');
        }
        // An explicitly present null is malformed fiscal coverage, never
        // equivalent to a missing optional zero-before field.
        $paidBefore = array_key_exists('paid_before', $payment)
            ? self::cents($payment['paid_before']) : 0;
        if ($paymentAmount + $paidBefore > $net) {
            throw SifException::conflict('Stacked receipt exceeds frozen contract coverage');
        }
        if (isset($payment['covered_before'])
            && self::cents($payment['covered_before']) > 0
            && !array_key_exists('paid_before', $payment)) {
            // The fiscal component allocator consumes paid_before. Do not
            // silently treat earlier ledger coverage as zero when a signed
            // or recovered payment supplies only covered_before.
            throw SifException::conflict('Stacked coverage requires paid-before ledger evidence');
        }
        if ($paymentAmount < $net
            && (!array_key_exists('contract_total', $payment)
                || !array_key_exists('paid_before', $payment))) {
            // A partial receipt without the actual original frozen
            // commercial contract and ledger coverage must not allocate
            // the whole discount again as though the fraction were a
            // complete one-off course.
            throw SifException::conflict('Stacked installment requires contract and coverage');
        }
        if (array_key_exists('contract_total', $payment)
            && self::cents($payment['contract_total']) !== $net) {
            throw SifException::conflict('Frozen stacked payment contract differs from WEB');
        }
        if (!array_key_exists('contract_total', $payment)) {
            foreach (['paid_before', 'covered_before'] as $key) {
                if (isset($payment[$key]) && self::cents($payment[$key]) !== 0) {
                    throw SifException::conflict('Stacked installment requires frozen contract total');
                }
            }
        }
    }

    /** Prevent '20garbage', float and boolean coercions at fiscal boundary. */
    private static function isExactTemporalType(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && preg_match('/^(?:1[1-9]|[2-9][0-9])$/D', (string) $value) === 1;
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
