<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


/**
 * UC-118: read-only, authoritative check of the one-course WEB group offer.
 * The proposal shown earlier in the browser is never repriced silently.
 * No IDPAG allocation, insertion, email or fiscal effect is performed here.
 */
final class Uc118GroupCurrentPriceGuard
{
    /** @return array{priceId:int,min:int,max:?int,price:string,base:string} */
    public function loadCurrent($db, string $course, int $year, string $edition, int $members, bool $lockRows = false): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,10}$/D', $course)
            || $year < 2000 || $year > 2199
            || !preg_match('/^[A-Za-z0-9]{1,2}$/D', $edition)
            || $members < 3 || $members > 500) {
            throw new RuntimeException('UC118_GROUP_COURSE_SCOPE_INVALID');
        }

        // Used twice: a non-locking preflight before the first SMTP and a
        // locking recheck inside the existing WEB enrollment transaction.
        // FOR UPDATE must never be relied on outside an active transaction.
        $lockSuffix = $lockRows ? ' FOR UPDATE' : '';

        $courseRows = $this->rows($db,
            'SELECT ID_PREU, HORES FROM curs WHERE CURS = ? AND ANY = ? AND MES = ? AND PUBLIC = 1 ' .
            "AND ESTAT NOT IN ('0','T') LIMIT 2" . $lockSuffix,
            'sis', [$course, $year, $edition], 2);
        if (count($courseRows) !== 1) {
            throw new RuntimeException('UC118_GROUP_COURSE_NOT_AVAILABLE');
        }
        $priceRaw = $courseRows[0][0];
        if ((!is_string($priceRaw) && !is_int($priceRaw))
            || preg_match('/^[1-9][0-9]*$/D', (string) $priceRaw) !== 1
            || (string) (int) $priceRaw !== (string) $priceRaw) {
            // Never wrap an invalid/overflowed ID_PREU into a different tariff.
            throw new RuntimeException('UC118_GROUP_PRICE_SOURCE_INVALID');
        }
        $priceId = (int) $priceRaw;
        $courseHours = $courseRows[0][1];

        $baseRows = $this->rows($db,
            'SELECT IMPORT FROM preu WHERE ID = ? AND DATAI <= CURRENT_TIMESTAMP '
            . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2' . $lockSuffix,
            'i', [$priceId], 1);
        if (count($baseRows) !== 1) {
            throw new RuntimeException('UC118_GROUP_BASE_PRICE_AMBIGUOUS');
        }

        $tierRows = $this->rows($db,
            'SELECT CURS, MES, NUM_ALUMN_MIN, NUM_ALUMN_MAX, PREU FROM descomptes_grup '
            . 'WHERE ID_PREU = ? AND NUM_ALUMN_MIN <= ? '
            . 'AND (NUM_ALUMN_MAX IS NULL OR NUM_ALUMN_MAX = 0 OR NUM_ALUMN_MAX >= ?) '
            . 'AND DATAI <= CURRENT_TIMESTAMP '
            . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2' . $lockSuffix,
            'iii', [$priceId, $members, $members], 5);
        if (count($tierRows) !== 1) {
            throw new RuntimeException('UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS');
        }
        [$tierCourse, $tierEdition, $min, $max, $unitPrice] = $tierRows[0];
        // Never select an unrelated legacy CURS/MES scope by ID_PREU alone.
        // A TOTS rule is eligible, but if more than one row applies the
        // count==1 guard above rejects ambiguity without inventing priority.
        require_once PrismaWebLayout::path('inc/Uc118GroupTierScopeGuard.php');
        Uc118GroupTierScopeGuard::assertApplicable(
            $tierCourse, $tierEdition, $course, $edition, $courseHours
        );
        return [
            'priceId' => $priceId,
            'min' => self::bound($min),
            'max' => self::maxBound($max),
            'price' => (string) $unitPrice,
            'base' => (string) $baseRows[0][0],
        ];
    }

    /**
     * Validate rows of ONE price ID before saving them in the WEB session.
     * The displayed tier list must be the same unambiguous pricing scope
     * that the server will later read for this course/edition.
     *
     * @param array<int,array{0:mixed,1:mixed,2:mixed}> $rows
     * @return array<int,array{0:int,1:?int,2:string}>
     */
    public static function normalizeActiveTiers(array $rows): array
    {
        if (!$rows) {
            throw new RuntimeException('UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS');
        }
        $tiers = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 3) {
                throw new RuntimeException('UC118_GROUP_TIER_INVALID');
            }
            $min = self::bound($row[0] ?? null);
            $max = self::maxBound($row[1] ?? null);
            if ($max !== null && $max < $min) {
                throw new RuntimeException('UC118_GROUP_TIER_INVALID');
            }
            $price = (string) ($row[2] ?? '');
            self::cents($price);
            foreach ($tiers as $tier) {
                if (($tier[1] === null || $min <= $tier[1])
                    && ($max === null || $tier[0] <= $max)) {
                    throw new RuntimeException('UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS');
                }
            }
            $tiers[] = [$min, $max, $price];
        }
        return $tiers;
    }

    /**
     * The browser may suggest a course/edition but cannot switch the
     * server-side group to another course. No database read is needed.
     */
    public static function assertSelectedEdition(
        string $sessionCourse,
        $requestedCourse,
        $year,
        $edition
    ): void {
        if (!is_string($requestedCourse) || $requestedCourse === ''
            || $sessionCourse === '' || !hash_equals($sessionCourse, $requestedCourse)
            || !(is_int($year) || is_string($year))
            || !preg_match('/^(20[0-9]{2}|21[0-9]{2})$/D', (string) $year)
            || !is_string($edition) || $edition === ''
            || strlen($edition) > 2
            || !preg_match('/^[a-zA-Z0-9]{1,2}$/D', $edition)) {
            throw new DomainException('UC118_GROUP_EDITION_SELECTION_INVALID');
        }
    }

    /**
     * Price category is part of the accepted commercial quote, even when
     * two tariff categories happen to share identical euro amounts.
     */
    public static function assertSamePriceId($quotedPriceId, $currentPriceId): void
    {
        if (!is_int($quotedPriceId) || !is_int($currentPriceId)
            || $quotedPriceId <= 0 || $currentPriceId <= 0
            || $quotedPriceId !== $currentPriceId) {
            throw new DomainException('UC118_GROUP_OFFER_STALE');
        }
    }

    /** @param array{min:mixed,max:mixed,price:mixed,base:mixed} $offered
     *  @param array{min:mixed,max:mixed,price:mixed,base:mixed} $current */
    public static function assertSameOffer(array $offered, array $current, int $members): void
    {
        $oldMin = self::bound($offered['min'] ?? null);
        $newMin = self::bound($current['min'] ?? null);
        $oldMax = self::maxBound($offered['max'] ?? null);
        $newMax = self::maxBound($current['max'] ?? null);
        if ($members < 3 || $oldMin > $members || ($oldMax !== null && $oldMax < $members)
            || $newMin > $members || ($newMax !== null && $newMax < $members)) {
            throw new RuntimeException('UC118_GROUP_TIER_INVALID');
        }
        if ($oldMin !== $newMin || $oldMax !== $newMax
            || self::cents($offered['price'] ?? null) !== self::cents($current['price'] ?? null)
            || self::cents($offered['base'] ?? null) !== self::cents($current['base'] ?? null)) {
            throw new DomainException('UC118_GROUP_OFFER_STALE');
        }
    }

    /**
     * Total informatiu i de correu, sense producte monetari amb float.
     * Preserva el format llegat (1.234,56) i omet ,00 com Numero.
     */
    public static function formatGroupTotal($unitPrice, int $members): string
    {
        if ($members < 1 || $members > 1000000) {
            throw new RuntimeException('UC118_GROUP_MEMBER_COUNT_INVALID');
        }
        $unitCents = self::cents($unitPrice);
        $total = $unitCents * $members;
        $euros = intdiv($total, 100);
        $remainder = $total % 100;
        $whole = preg_replace('/\\B(?=(\\d{3})+(?!\\d))/', '.', (string) $euros);
        return $remainder === 0 ? $whole : $whole . ',' . str_pad((string) $remainder, 2, '0', STR_PAD_LEFT);
    }

    private static function bound($value): int
    {
        if (!(is_int($value) || is_string($value))
            || !preg_match('/^(0|[1-9][0-9]{0,8})$/D', (string) $value)) {
            throw new RuntimeException('UC118_GROUP_TIER_BOUND_INVALID');
        }
        return (int) $value;
    }

    private static function maxBound($value): ?int
    {
        // The legacy WEB tiers use either NULL or numeric 0 as an open upper bound.
        return $value === null || $value === 0 || $value === '0' ? null : self::bound($value);
    }

    public static function cents($amount): int
    {
        if (!(is_string($amount) || is_int($amount) || is_float($amount))) {
            throw new RuntimeException('UC118_GROUP_MONEY_INVALID');
        }
        $raw = (string) $amount;
        if (!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D', $raw, $match)) {
            throw new RuntimeException('UC118_GROUP_MONEY_INVALID');
        }
        return ((int) $match[1]) * 100 + (int) str_pad($match[2] ?? '', 2, '0');
    }

    /** @return list<list<mixed>> */
    private function rows($db, string $sql, string $types, array $params, int $columns): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('UC118_GROUP_PRICE_READ_FAILED');
        }
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute()) {
                throw new RuntimeException('UC118_GROUP_PRICE_READ_FAILED');
            }
            $values = array_fill(0, $columns, null);
            $references = [];
            foreach ($values as $index => $_) {
                $references[] = &$values[$index];
            }
            if (!$stmt->bind_result(...$references)) {
                throw new RuntimeException('UC118_GROUP_PRICE_READ_FAILED');
            }
            $result = [];
            while (($fetched = $stmt->fetch()) === true) {
                $result[] = array_values($values);
            }
            // mysqli_stmt::fetch() returns false for an error, null at a
            // clean EOF. A false read with errno=0 is still NOT an EOF.
            if ($fetched !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC118_GROUP_PRICE_READ_FAILED');
            }
            return $result;
        } finally {
            $stmt->close();
        }
    }
}
