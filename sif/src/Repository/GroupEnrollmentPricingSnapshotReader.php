<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * UC-016: read immutable WEB group prices instead of rebuilding historic
 * discounts from today's mutable tariff tables.
 *
 * Integration point: LegacyGroupSnapshotRepository (owned by UC-016 #976).
 * This class has no fiscal-writing path, and legacy groups without snapshots
 * remain explicitly distinguishable from groups enrolled with this feature.
 */
final class GroupEnrollmentPricingSnapshotReader
{
    public function enrich(\PDO $web, int $idpag, array $items): array
    {
        if ($idpag <= 0 || $items === []) {
            throw SifException::validation('Invalid group pricing read scope');
        }
        $read = $web->prepare(
            'SELECT ID_INSC, IDPAG, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                    DISCOUNT_SOURCE, TIER_MIN, TIER_MAX, GROUP_SIZE, SOURCE_SHA256
             FROM group_enrollment_pricing_snapshot WHERE IDPAG = ?'
        );
        $read->execute([$idpag]);
        $rows = $read->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::conflict('Cannot load the original group price evidence');
        }
        if ($rows === []) {
            // Deliberately no backfill from current tariff. Old invoices and
            // historic prices require separate evidence/reconciliation.
            return $items;
        }
        if (count($rows) !== count($items)) {
            throw SifException::conflict('Incomplete frozen group price evidence');
        }

        $byInscription = [];
        foreach ($rows as $row) {
            $insc = self::positiveId($row['ID_INSC'] ?? null);
            if ((string) ($row['IDPAG'] ?? '') !== (string) $idpag || isset($byInscription[$insc])) {
                throw SifException::conflict('Group price evidence has wrong or duplicated identities');
            }
            $byInscription[$insc] = $row;
        }

        $found = [];
        foreach ($items as &$item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                throw SifException::validation('Invalid group snapshot item');
            }
            $insc = self::positiveId($item['inscription']['ID'] ?? null);
            if (!isset($byInscription[$insc]) || isset($found[$insc])) {
                throw SifException::conflict('Group snapshot lacks original price of one participant');
            }
            $found[$insc] = true;
            $row = $byInscription[$insc];
            $base = self::cents($row['BASE_AMOUNT'] ?? null);
            $discount = self::cents($row['DISCOUNT_AMOUNT'] ?? null);
            $net = self::cents($row['NET_AMOUNT'] ?? null);
            if ($net <= 0 || $base < $net || $base - $net !== $discount
                || ($row['DISCOUNT_SOURCE'] ?? null) !== 'GROUP_TIER') {
                throw SifException::conflict('Invalid immutable group price arithmetic');
            }
            $actual = self::cents($item['inscription']['A_PAGAR'] ?? null);
            if ($actual !== $net) {
                throw SifException::conflict('Current WEB enrollment disagrees with immutable group price');
            }
            $min = self::positiveId($row['TIER_MIN'] ?? null);
            $max = ($row['TIER_MAX'] ?? null) === null ? null : self::positiveId($row['TIER_MAX']);
            $size = self::positiveId($row['GROUP_SIZE'] ?? null);
            if ($size < $min || ($max !== null && ($max < $min || $size > $max))) {
                throw SifException::conflict('Invalid frozen group price tier');
            }
            $raw = [
                'GROUP_TIER_V1', (string) $insc, (string) $idpag,
                self::money($base), self::money($discount), self::money($net),
                (string) $min, $max === null ? 'NULL' : (string) $max, (string) $size,
            ];
            $expected = hash('sha256', implode('|', $raw));
            if (!is_string($row['SOURCE_SHA256'] ?? null)
                || !hash_equals($expected, strtolower($row['SOURCE_SHA256']))) {
                throw SifException::conflict('Group price provenance fingerprint is invalid');
            }
            $item['inscription']['IMPORT_BASE'] = self::money($base);
            $item['inscription']['DESC_IMPORT'] = self::money($discount);
            $item['inscription']['DESC_ORIGEN'] = 'GROUP_TIER';
            $item['inscription']['DESC_MODE'] = 'AMOUNT';
        }
        unset($item);
        return $items;
    }

    private static function cents(mixed $raw): int
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw SifException::conflict('Invalid persisted group price type');
        }
        $text = (string) $raw;
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $text)) {
            throw SifException::conflict('Invalid persisted group price precision');
        }
        [$euros,$pennies] = explode('.', $text, 2);
        return (int) $euros * 100 + (int) $pennies;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function positiveId(mixed $raw): int
    {
        if (!is_int($raw) && !is_string($raw)) {
            throw SifException::conflict('Invalid group pricing identity type');
        }
        $text = (string) $raw;
        if (preg_match('/^[1-9][0-9]{0,12}$/D', $text) !== 1
            || filter_var($text, FILTER_VALIDATE_INT) === false) {
            throw SifException::conflict('Invalid group pricing identity');
        }
        return (int) $text;
    }
}
