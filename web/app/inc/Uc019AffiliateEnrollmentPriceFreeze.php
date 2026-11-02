<?php

declare(strict_types=1);

/**
 * UC-019: snapshot the AFFILIATE_DISCOUNT commercial price using the same WEB
 * InnoDB transaction which inserts inscripcions. Never invoices or sends mail.
 *
 * The caller must pass the output of CourseRegistrationPriceGuard::validate
 * (not a POST price), after the UC-107 enrollment lock has been acquired.
 * This helper rechecks the course and both active tariff rows FOR UPDATE:
 * a changed base with the same net is still a 409 and rolls back the INSERT.
 *
 * No independent begin/commit/rollback here: the enrollment writer owns it.
 */
final class Uc019AffiliateEnrollmentPriceFreeze
{
    /** Pure input policy, before looking at WEB state. */
    public static function amounts(array $validated, int $idInsc, int $idpag,
                                   int $priceId, int $year, string $month,
                                   string $course, string $hours): array
    {
        if ($idInsc < 1 || $idpag < 1 || $priceId < 1 || $year < 2000
            || $month === '' || $course === '' || $hours === ''
            || !ctype_digit($hours) || (int) $hours < 1
            || ($validated['discount_type'] ?? null) !== 4
            || ($validated['promotion'] ?? null) !== null) {
            throw new RuntimeException('USOC_AFFILIATE_FREEZE_INVALID_CONTEXT');
        }
        foreach (['base','net'] as $key) {
            if (!is_string($validated[$key] ?? null)) {
                throw new RuntimeException('USOC_AFFILIATE_FREEZE_MONEY_NOT_EXACT');
            }
        }
        $base = self::cents($validated['base']);
        $net = self::cents($validated['net']);
        if ($base <= $net || $net <= 0) {
            throw new RuntimeException('USOC_AFFILIATE_FREEZE_INVALID_DISCOUNT');
        }
        return [
            'base_amount'=>self::amount($base),
            'discount_amount'=>self::amount($base-$net),
            'net_amount'=>self::amount($net),
            'base_cents'=>$base,'net_cents'=>$net,
        ];
    }

    /** INSERT-only operation. The WEB enrollment writer must own transaction. */
    public static function freeze(mysqli $db, int $idInsc, int $idpag,
                                  int $priceId, int $year, string $month,
                                  string $course, string $hours, array $validated): void
    {
        $price = self::amounts($validated, $idInsc,$idpag,$priceId,$year,$month,$course,$hours);
        self::assertInnoDb($db);

        // The UI's trusted price and the course mapping can race independent
        // catalog updates; do not turn a new base into an undisclosed discount.
        $stmt = $db->prepare('SELECT ID_PREU, HORES FROM curs
            WHERE `ANY` = ? AND MES = ? AND CURS = ? LIMIT 2 FOR UPDATE');
        if (!$stmt) throw new RuntimeException('USOC_AFFILIATE_COURSE_READ_UNAVAILABLE');
        try {
            $stmt->bind_param('iss',$year,$month,$course);
            if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1) {
                throw new RuntimeException('USOC_AFFILIATE_COURSE_NOT_UNIQUE');
            }
            $stmt->bind_result($dbPriceId,$dbHours);
            if (!$stmt->fetch() || (int) $dbPriceId !== $priceId || (string) $dbHours !== $hours) {
                throw new RuntimeException('USOC_AFFILIATE_COURSE_CHANGED');
            }
        } finally { $stmt->close(); }

        $stmt = $db->prepare("SELECT p.IMPORT, d.PREU, d.ID
            FROM preu p INNER JOIN descomptes d ON d.ID_PREU = p.ID
            WHERE p.ID = ? AND d.TIPUS = 4
            AND (d.CURS = 'TOTS' OR d.CURS = ? OR d.CURS = ?)
            AND (d.MES = 'TOTS' OR d.MES = ?)
            AND p.DATAI <= CURRENT_TIMESTAMP
            AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP)
            AND d.DATAI <= CURRENT_TIMESTAMP
            AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP)
            LIMIT 2 FOR UPDATE");
        if (!$stmt) throw new RuntimeException('USOC_AFFILIATE_TARIFF_READ_UNAVAILABLE');
        try {
            $stmt->bind_param('isss',$priceId,$course,$hours,$month);
            if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1) {
                throw new RuntimeException('USOC_AFFILIATE_TARIFF_NOT_UNIQUE');
            }
            $stmt->bind_result($dbBase,$dbNet,$discountId);
            if (!$stmt->fetch() || (int) $discountId < 1
                || self::cents((string) $dbBase) !== $price['base_cents']
                || self::cents((string) $dbNet) !== $price['net_cents']) {
                throw new RuntimeException('USOC_AFFILIATE_TARIFF_CHANGED_RECONFIRM');
            }
        } finally { $stmt->close(); }

        $stmt = $db->prepare('INSERT INTO usoc_affiliate_enrollment_price_snapshot
            (ID_INSC, IDPAG, ID_PREU, COURSE_YEAR, COURSE_MONTH, COURSE_CODE, COURSE_HOURS,
             DISCOUNT_REF_ID, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        if (!$stmt) throw new RuntimeException('USOC_AFFILIATE_SNAPSHOT_SCHEMA_UNAVAILABLE');
        try {
            $base=$price['base_amount'];$discount=$price['discount_amount'];$net=$price['net_amount'];
            $stmt->bind_param('iiiisssisss',$idInsc,$idpag,$priceId,$year,$month,$course,
                              $hours,$discountId,$base,$discount,$net);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('USOC_AFFILIATE_SNAPSHOT_INSERT_FAILED');
            }
        } finally { $stmt->close(); }
    }

    public static function assertInnoDb(mysqli $db): void
    {
        $stmt = $db->prepare("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
            ('inscripcions','curs','preu','descomptes',
             'usoc_affiliate_enrollment_price_snapshot')");
        if (!$stmt || !$stmt->execute()) {
            throw new RuntimeException('USOC_AFFILIATE_INNODB_PREFLIGHT_UNAVAILABLE');
        }
        try {
            $stmt->bind_result($table,$engine);
            $found=[];
            while ($stmt->fetch()) {
                $found[(string) $table]=strtoupper((string) $engine);
            }
            foreach (['inscripcions','curs','preu','descomptes',
                      'usoc_affiliate_enrollment_price_snapshot'] as $required) {
                if (($found[$required] ?? null) !== 'INNODB') {
                    throw new RuntimeException('USOC_AFFILIATE_REQUIRES_INNODB');
                }
            }
        } finally { $stmt->close(); }
    }

    private static function cents(string $amount): int
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D',$amount,$m)) {
            throw new RuntimeException('USOC_AFFILIATE_MONEY_INVALID');
        }
        return (int) $m[1]*100+(int) str_pad($m[2]??'0',2,'0');
    }
    private static function amount(int $cents): string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
}
