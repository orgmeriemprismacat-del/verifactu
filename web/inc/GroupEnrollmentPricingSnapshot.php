<?php

declare(strict_types=1);

/**
 * UC-016: immutable unit-price evidence for new GRUP enrollments.
 *
 * The source values are the original DECIMAL prices selected by the server,
 * not floats, browser payloads or prices re-fetched at invoice time.
 * write() must be invoked inside the same WEB transaction as inscripcions.
 */
final class GroupEnrollmentPricingSnapshot
{
    public static function quote(
        mixed $baseRaw,
        mixed $netRaw,
        mixed $minRaw,
        mixed $maxRaw,
        int $groupSize
    ): array {
        $base = self::cents($baseRaw);
        $net = self::cents($netRaw);
        $min = self::positiveInt($minRaw);
        $max = ($maxRaw === null || $maxRaw === '') ? null : self::positiveInt($maxRaw);
        if ($net <= 0 || $base < $net || $groupSize < $min
            || ($max !== null && ($max < $min || $groupSize > $max))) {
            throw new RuntimeException('GRUP frozen pricing is invalid for the selected group tier');
        }

        return [
            'base' => self::format($base),
            'discount' => self::format($base - $net),
            'net' => self::format($net),
            'source' => 'GROUP_TIER',
            'tier_min' => $min,
            'tier_max' => $max,
            'group_size' => $groupSize,
        ];
    }

    /** @return array{base:string,discount:string,net:string,source:string,tier_min:int,tier_max:?int,group_size:int} */
    public static function write(mysqli $db, int $idInsc, int $idpag, array $quote): array
    {
        if ($idInsc <= 0 || $idpag <= 0 || $quote['source'] !== 'GROUP_TIER') {
            throw new RuntimeException('GRUP pricing requires a real committed enrollment identity');
        }
        $expected = self::quote(
            $quote['base'],
            $quote['net'],
            $quote['tier_min'],
            $quote['tier_max'],
            $quote['group_size']
        );
        if ($expected !== $quote) {
            throw new RuntimeException('GRUP pricing payload is not canonical');
        }

        $read = $db->prepare(
            "SELECT A_PAGAR FROM inscripcions WHERE ID = ? AND IDPAG = ? AND TIPUS_INSC = 'G' FOR UPDATE"
        );
        if ($read === false) {
            throw new RuntimeException('Cannot lock new GRUP enrollment for frozen pricing');
        }
        try {
            $read->bind_param('ii', $idInsc, $idpag);
            if ($read->execute() !== true) {
                throw new RuntimeException('Cannot inspect persisted GRUP enrollment amount');
            }
            $raw = null;
            $read->bind_result($raw);
            if ($read->fetch() !== true || self::format(self::cents($raw)) !== $quote['net']) {
                throw new RuntimeException('GRUP enrollment amount differs from frozen price');
            }
        } finally {
            $read->close();
        }

        $base = $quote['base'];
        $discount = $quote['discount'];
        $net = $quote['net'];
        $source = $quote['source'];
        $min = $quote['tier_min'];
        $max = $quote['tier_max'];
        $groupSize = $quote['group_size'];
        $fingerprint = self::fingerprint($idInsc, $idpag, $quote);

        $insert = $db->prepare(
            'INSERT INTO group_enrollment_pricing_snapshot
             (ID_INSC, IDPAG, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
              DISCOUNT_SOURCE, TIER_MIN, TIER_MAX, GROUP_SIZE, SOURCE_SHA256)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if ($insert === false) {
            throw new RuntimeException('GRUP pricing snapshot table is unavailable');
        }
        try {
            $insert->bind_param(
                'iissssiiis', $idInsc, $idpag, $base, $discount, $net,
                $source, $min, $max, $groupSize, $fingerprint
            );
            if ($insert->execute() !== true || $insert->affected_rows !== 1) {
                throw new RuntimeException('Cannot persist immutable GRUP pricing');
            }
        } finally {
            $insert->close();
        }
        // The caller commits the enrollment and this row atomically.
        return $quote;
    }

    public static function fingerprint(int $idInsc, int $idpag, array $quote): string
    {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw new RuntimeException('GRUP fingerprint requires positive identities');
        }
        return hash('sha256', implode('|', [
            'GROUP_TIER_V1', (string) $idInsc, (string) $idpag,
            $quote['base'], $quote['discount'], $quote['net'],
            (string) $quote['tier_min'],
            $quote['tier_max'] === null ? 'NULL' : (string) $quote['tier_max'],
            (string) $quote['group_size'],
        ]));
    }

    private static function cents(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw new RuntimeException('GRUP price must be an original decimal string or integer');
        }
        $text = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $text) !== 1) {
            throw new RuntimeException('GRUP price contains subcents, exponent or invalid format');
        }
        $parts = explode('.', $text, 2);
        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    private static function positiveInt(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw new RuntimeException('GRUP price tier must be a positive integer');
        }
        $text = (string) $value;
        if (!preg_match('/^[1-9][0-9]{0,7}$/D', $text)) {
            throw new RuntimeException('GRUP price tier is invalid');
        }
        return (int) $text;
    }

    private static function format(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
