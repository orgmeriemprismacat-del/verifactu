<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Pure VERIFY-ONLY counterpart of WEB CourseTemporalStackedEvidence.
 * Only accept rows loaded from a WEB-owned, append-only stacked snapshot,
 * paired with the WEB temporal snapshot and the original inscription.
 *
 * This does not claim a coupon, read mutable catalogs, authenticate a user
 * or enable fiscal issuance. The PAY reader and final invoice gate remain OFF
 * until the #967 atomic claim + dual writer and MySQL E2E are integrated.
 */
final class TemporalCourseStackedSnapshotPolicy
{
    public static function fromRows(
        array $stacked,
        array $temporalRow,
        array $inscription,
        array $course,
        int $idpag
    ): array {
        $inscriptionId = self::uint($inscription['ID'] ?? null);
        if ($inscriptionId <= 0 || $idpag <= 0
            || self::uint($stacked['ID_INSC'] ?? null) !== $inscriptionId
            || self::uint($stacked['IDPAG'] ?? null) !== $idpag
            || self::uint($stacked['COUPON_ACUM'] ?? null) !== 1) {
            throw SifException::conflict('Stacked coupon snapshot does not identify this enrollment');
        }
        $firstNet = self::cents($stacked['TEMPORAL_NET_AMOUNT'] ?? null);
        $base = self::cents($stacked['BASE_AMOUNT'] ?? null);
        $firstDiscount = self::cents($stacked['TEMPORAL_DISCOUNT_AMOUNT'] ?? null);
        $basis = self::cents($stacked['COUPON_BASIS_AMOUNT'] ?? null);
        $second = self::cents($stacked['COUPON_DISCOUNT_AMOUNT'] ?? null);
        $total = self::cents($stacked['TOTAL_DISCOUNT_AMOUNT'] ?? null);
        $final = self::cents($stacked['FINAL_NET_AMOUNT'] ?? null);
        if ($base <= $firstNet || $firstNet <= 0
            || $firstDiscount <= 0 || $firstDiscount !== $base - $firstNet
            || $basis !== $firstNet || $second <= 0 || $second >= $basis
            || $total !== $firstDiscount + $second
            || $final <= 0 || $final !== $basis - $second
            || $base - $total !== $final
            || self::cents($inscription['A_PAGAR'] ?? null) !== $final) {
            throw SifException::conflict('Stacked coupon amounts differ from frozen WEB enrollment');
        }
        // The existing temporal policy validates against the FIRST net. It
        // must not compare it directly with inscripcions.A_PAGAR after the
        // approved sequential coupon reduces the final payable amount.
        $originalContext = $inscription;
        $originalContext['A_PAGAR'] = self::money($firstNet);
        $original = TemporalCourseSnapshotPolicy::fromRow(
            $temporalRow, $originalContext, $course, $idpag
        );
        if (self::cents($original['base']) !== $base
            || self::cents($original['amount']) !== $firstDiscount) {
            throw SifException::conflict('Stacked coupon does not match the original temporal proof');
        }

        $originalFingerprint = self::fingerprint($temporalRow['RULE_FINGERPRINT'] ?? null);
        $storedOriginal = self::fingerprint($stacked['TEMPORAL_RULE_FINGERPRINT'] ?? null);
        $couponRowFp = self::fingerprint($stacked['COUPON_ROW_FINGERPRINT'] ?? null);
        $quoteFp = self::fingerprint($stacked['QUOTE_FINGERPRINT'] ?? null);
        if (!hash_equals($originalFingerprint, $storedOriginal)) {
            throw SifException::conflict('Stacked coupon points to a different temporal rule');
        }
        $id = self::uint($stacked['COUPON_ID'] ?? null);
        $code = $stacked['COUPON_CODE'] ?? null;
        $mode = self::uint($stacked['COUPON_MODE'] ?? null);
        $pct = ($stacked['COUPON_PERCENT'] ?? null) === null
            ? null : self::uint($stacked['COUPON_PERCENT']);
        if ($id <= 0 || !is_string($code)
            || preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $code) !== 1
            || !in_array($mode, [0, 1, 2], true)
            || ($mode === 0 && ($pct === null || $pct < 1 || $pct >= 100))
            || ($mode !== 0 && $pct !== null)
            || ($mode === 0 && intdiv($basis * $pct + 50, 100) !== $second)) {
            throw SifException::conflict('Invalid frozen stacked coupon identity or amount');
        }
        $quote = ['UC020C:CODE:QUOTE:v1', $id, $code, 1, $mode, $pct,
            $base, $firstNet, $firstNet, $firstDiscount, $second, $total, $final];
        if (!hash_equals(
            hash('sha256', json_encode($quote, JSON_THROW_ON_ERROR)), $quoteFp
        )) {
            throw SifException::conflict('Frozen stacked coupon quote changed');
        }
        $canonical = [
            'UC020C:STACKED:ENROLLMENT:v1',
            $inscriptionId, $idpag, $originalFingerprint, $couponRowFp, $quoteFp,
            $id, $code, 1, $mode, $pct, $base, $firstNet,
            $firstDiscount, $second, $total, $final,
        ];
        if (!hash_equals(hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR)),
            self::fingerprint($stacked['COMPOSITE_FINGERPRINT'] ?? null))) {
            throw SifException::conflict('Frozen stacked commercial evidence fingerprint mismatch');
        }
        $couponMode = [0 => 'PERCENT', 1 => 'AMOUNT', 2 => 'FIXED'][$mode];
        return [
            'base' => self::money($base),
            'amount' => self::money($total),
            'origin' => 'PROMOCIO_TEMPORAL',
            'mode' => 'PERCENT',
            'code' => null,
            'id' => $original['id'],
            'pct' => $original['pct'],
            // Components are ONLY candidate fiscal inputs until the caller
            // authenticates their rows through the locked WEB reader/claim.
            'components' => [
                [
                    'origin' => 'PROMOCIO_TEMPORAL',
                    'text' => 'Descompte promocional temporal',
                    'amount' => self::money($firstDiscount),
                    'mode' => 'PERCENT', 'pct' => $original['pct'],
                    'id' => $original['id'], 'code' => null,
                ],
                [
                    'origin' => 'CODI_PROMO', 'text' => 'Codi promocional ' . $code,
                    'amount' => self::money($second),
                    'mode' => $couponMode, 'pct' => $pct,
                    'id' => $id, 'code' => $code,
                ],
            ],
            'stacked_composite_fingerprint' => self::fingerprint(
                $stacked['COMPOSITE_FINGERPRINT']
            ),
            'internal_reason' => 'WEB immutable two-component evidence verified; no fiscal cutover',
        ];
    }

    private static function uint(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^(0|[1-9][0-9]{0,11})$/D', (string) $value) !== 1) {
            throw SifException::conflict('Invalid stacked coupon numeric identifier');
        }
        return (int) $value;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $m) !== 1) {
            throw SifException::conflict('Invalid stacked coupon money value');
        }
        return (int) $m[1] * 100 + (int) $m[2];
    }

    private static function fingerprint(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^[0-9a-f]{64}$/D', $value) !== 1) {
            throw SifException::conflict('Invalid stacked coupon fingerprint');
        }
        return $value;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
