<?php
declare(strict_types=1);
/**
 * Destructive INTEGRATION test in a dedicated disposable schema only.
 * WEB_DB_NAME must begin "sif_legacy_test_priceguard" and the schema must
 * contain NO tables before this runner starts. Never run against WEB_DEV.
 */
if (PHP_SAPI !== 'cli' || getenv('SIF_ENV') !== 'test'
    || getenv('COURSE_PRICEGUARD_DESTRUCTIVE_TEST') !== '1'
    || !preg_match('/^sif_legacy_test_priceguard(?:_[a-z0-9_]+)?$/D', (string) getenv('WEB_DB_NAME'))) {
    fwrite(STDERR, "REFUSED: isolated test environment required.\n");
    exit(2);
}
require dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';
require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';
require dirname(__DIR__, 2) . '/sif/src/autoload.php';
$db = new mysqli(
    (string) getenv('WEB_DB_HOST'),
    (string) getenv('WEB_DB_USER'),
    (string) getenv('WEB_DB_PASSWORD'),
    (string) getenv('WEB_DB_NAME'),
    (int) (getenv('WEB_DB_PORT') ?: 3306)
);
$db->set_charset('utf8mb4');
$rows = $db->query('SHOW TABLES');
if ($rows->num_rows !== 0) {
    throw new RuntimeException('REFUSED: test schema is not empty');
}
$n = 0;
$assert = static function (bool $ok, string $label) use (&$n): void {
    if (!$ok) {
        throw new RuntimeException('FAILED: ' . $label);
    }
    $n++;
};
try {
    $db->query("CREATE TABLE curs (
        ID_CURS VARCHAR(30) PRIMARY KEY, CURS VARCHAR(30), ANY INT,
        MES VARCHAR(10), ID_PREU INT, HORES INT, ESTAT VARCHAR(2)
    ) ENGINE=InnoDB");
    $db->query("CREATE TABLE preu (
        ID INT PRIMARY KEY, IMPORT DECIMAL(10,2), DATAI DATETIME, DATAF DATETIME NULL
    ) ENGINE=InnoDB");
    $db->query("CREATE TABLE descomptes (
        ID INT PRIMARY KEY, ID_PREU INT, TIPUS INT, PREU DECIMAL(10,2),
        CURS VARCHAR(20), MES VARCHAR(10), DATAI DATETIME, DATAF DATETIME NULL
    ) ENGINE=InnoDB");
    $db->query("CREATE TABLE inscripcions (
        ID INT PRIMARY KEY AUTO_INCREMENT, DNI VARCHAR(30),
        A_PAGAR DECIMAL(10,2), PAGAMENT DECIMAL(10,2),
        OBSERVACIONS TEXT, GENERAT INT, CURS VARCHAR(30),
        `INSC CURS` VARCHAR(1), IDPAG INT
    ) ENGINE=InnoDB");
    $db->query("CREATE TABLE promocions (
        ID INT PRIMARY KEY, CODI_DESCOMPTE VARCHAR(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, DNI VARCHAR(30) NULL,
        MES VARCHAR(10), CURS VARCHAR(30), PERCENTATGE INT, USED INT,
        DATAI TIMESTAMP, DATAF TIMESTAMP, TIPUS_CALC INT,
        PREU DECIMAL(10,2), PREU_FIX DECIMAL(10,2), ACUM INT
    ) ENGINE=InnoDB");
    $db->query("CREATE TABLE course_enrollment_pricing_snapshot (
        ID_INSC INT PRIMARY KEY, IDPAG BIGINT UNSIGNED,
        BASE_AMOUNT DECIMAL(12,2), DISCOUNT_AMOUNT DECIMAL(12,2),
        NET_AMOUNT DECIMAL(12,2), DISCOUNT_KIND VARCHAR(20),
        DISCOUNT_CODE VARCHAR(25), DISCOUNT_MODE VARCHAR(16),
        DISCOUNT_PCT INT NULL, PROMOTION_REF_ID INT NULL
    ) ENGINE=InnoDB");
    $db->query("CREATE TABLE trobades (
        ID INT PRIMARY KEY, CODI_DESCOMPTE VARCHAR(25), CURS_DESCOMPTE VARCHAR(40),
        DATA_INICI DATETIME, ESTAT INT
    ) ENGINE=InnoDB");
    $db->query("INSERT INTO preu VALUES (1, '100.00', NOW() - INTERVAL 1 DAY, NULL)");
    $db->query("INSERT INTO curs VALUES ('2026CURS10', 'CURS', 2026, '10', 1, 30, '1')");
    $db->query("INSERT INTO descomptes VALUES (1, 1, 5, '90.00', 'CURS', '10', NOW() - INTERVAL 1 DAY, NULL)");
    $db->query("INSERT INTO promocions VALUES
        (1, 'PROMO10', NULL, '10', 'CURS', 10, 0, NOW() - INTERVAL 1 DAY,
         NOW() + INTERVAL 1 DAY, 0, '0.00', '0.00', 0)");
    $db->query("INSERT INTO trobades VALUES
        (1, 'TROB|7', 'CURS|20|10', NOW() - INTERVAL 1 DAY, 1)");
    $makePost = static fn(string $net, int $type = 0, string $promo = '', string $trob = ''): array => [
        'tipusDescompte' => (string) $type,
        'preuCar' => '100.00', 'preuDescompte' => $net,
        'promocioAplicada' => $promo, 'promocioATrobadaplicada' => $trob,
        'aplicarSaldo' => '0',
    ];
    $res = CourseRegistrationPriceGuard::validate(
        $db, 1, 'CURS', '30', '10', '12345678Z', 'N', $makePost('100.00')
    );
    $assert($res['net'] === '100.00' && $res['promotion'] === null, 'ordinary 100');
    $res = CourseRegistrationPriceGuard::validate(
        $db, 1, 'CURS', '30', '10', '12345678Z', 'N', $makePost('90.00', 5, '', '')
        + ['checkDiscapacitat' => '1']
    );
    $assert($res['net'] === '90.00' && $res['discount_type'] === 5, 'discount 5');
    // The historical CODI_DESCOMPTE index is not UNIQUE. A unique coupon
    // requires InnoDB next-key/gap locks; READ COMMITTED can admit phantoms.
    $db->query('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    try {
        CourseRegistrationPriceGuard::validate(
            $db, 1, 'CURS', '30', '10', '12345678Z', 'N',
            $makePost('90.00', 0, 'PROMO10|99|0')
        );
        throw new LogicException('One-use coupon accepted READ COMMITTED');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_PROMOTION_REQUIRES_REPEATABLE_READ',
            'unique coupon fails closed on READ COMMITTED');
    } finally {
        $db->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    }

    $res = CourseRegistrationPriceGuard::validate(
        $db, 1, 'CURS', '30', '10', '12345678Z', 'N', $makePost('90.00', 0, 'PROMO10|99|0')
    );
    $assert($res['net'] === '90.00' && $res['promotion']['id'] === 1, 'ignore tampered percentage');
    $assert($res['promotion']['acum'] === 0, 'ordinary single coupon freezes ACUM=0');

    // DEC-UC020C-2026-10-17-02: ACUM=1 alone has no earlier reduction,
    // so it quotes on the base (100 -> 90) and uses the SAME one-use CAS
    // and single immutable snapshot. No stacked discount is enabled.
    $db->begin_transaction();
    try {
        $db->query('UPDATE promocions SET ACUM = 1 WHERE ID = 1');
        $solo = CourseRegistrationPriceGuard::validate(
            $db, 1, 'CURS', '30', '10', '12345678Z', 'N',
            $makePost('90.00', 0, 'PROMO10|99|0')
        );
        $assert($solo['net'] === '90.00' && $solo['promotion']['acum'] === 1,
            'single ACUM1 quotes original 100 without preexisting discount');
        CourseRegistrationPromotionGuard::claimUnique($db, $solo['promotion']);
        $claimed = $db->query('SELECT USED, ACUM FROM promocions WHERE ID = 1')->fetch_assoc();
        $assert((int) $claimed['USED'] === 1 && (int) $claimed['ACUM'] === 1,
            'single ACUM1 claimed exactly once with ACUM preserved');
        $db->query("INSERT INTO inscripcions (DNI, A_PAGAR, PAGAMENT, GENERAT, CURS, `INSC CURS`, IDPAG)
                    VALUES ('12345678Z', '90.00', '0.00', 0, 'CURS', '0', 199)");
        $idSingleAcum = (int) $db->insert_id;
        CourseRegistrationPromotionGuard::insertPriceSnapshot(
            $db, $solo['promotion'], $idSingleAcum, 199, '100.00', '90.00'
        );
        $stored = $db->query(
            'SELECT BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT, DISCOUNT_KIND
             FROM course_enrollment_pricing_snapshot WHERE ID_INSC = ' . $idSingleAcum
        )->fetch_assoc();
        $assert($stored['BASE_AMOUNT'] === '100.00'
            && $stored['DISCOUNT_AMOUNT'] === '10.00'
            && $stored['NET_AMOUNT'] === '90.00'
            && $stored['DISCOUNT_KIND'] === 'UNIQUE',
            'ACUM1 sole discount freezes one exact WEB commercial snapshot');
    } finally {
        $db->rollback();
    }
    $db->begin_transaction();
    try {
        $db->query('UPDATE promocions SET ACUM = 1 WHERE ID = 1');
        $stale = CourseRegistrationPriceGuard::validate(
            $db, 1, 'CURS', '30', '10', '12345678Z', 'N',
            $makePost('90.00', 0, 'PROMO10|99|0')
        );
        $db->query('UPDATE promocions SET ACUM = 0 WHERE ID = 1');
        try {
            CourseRegistrationPromotionGuard::claimUnique($db, $stale['promotion']);
            throw new LogicException('Accepted ACUM changed after quotation');
        } catch (RuntimeException $error) {
            if ($error instanceof LogicException) throw $error;
            $assert($error->getMessage() === 'COURSE_PROMOTION_CHANGED_RECONFIRM',
                'changed ACUM rejected under lock before USED=1');
        }
    } finally {
        $db->rollback();
    }
    $db->begin_transaction();
    try {
        $db->query('UPDATE promocions SET ACUM = 1 WHERE ID = 1');
        try {
            CourseRegistrationPriceGuard::validate(
                $db, 1, 'CURS', '30', '10', '12345678Z', 'N',
                $makePost('81.00', 5, 'PROMO10|99|0') + ['checkDiscapacitat'=>'1']
            );
            throw new LogicException('Accepted stacking without paired frozen proof');
        } catch (RuntimeException $error) {
            if ($error instanceof LogicException) throw $error;
            $assert($error->getMessage() === 'COURSE_PROMOTION_COMBINATION_NOT_APPROVED',
                'ACUM1 + regular discount still fails closed');
        }
    } finally {
        $db->rollback();
    }
    // Defensive programming: a caller cannot alter the server-frozen ACUM type.
    $db->begin_transaction();
    try {
        $forgedAcum = $res['promotion'];
        $forgedAcum['acum'] = '1';
        try {
            CourseRegistrationPromotionGuard::claimUnique($db, $forgedAcum);
            throw new LogicException('Accepted non-server ACUM representation');
        } catch (RuntimeException $error) {
            if ($error instanceof LogicException) throw $error;
            $assert($error->getMessage() === 'COURSE_PROMOTION_CLAIM_INVALID',
                'untyped ACUM in claim payload rejected');
        }
    } finally {
        $db->rollback();
    }
    // The utf8mb4_unicode_ci lookup matches ASCII case variations. The
    // authoritative code frozen in WEB/SIF must be the stored, canonical one.
    $caseAlias = CourseRegistrationPriceGuard::validate(
        $db, 1, 'CURS', '30', '10', '12345678Z', 'N',
        $makePost('90.00', 0, 'promo10|99|0')
    );
    $assert($caseAlias['promotion']['code'] === 'PROMO10'
        && $caseAlias['promotion']['canonical'] === 'PROMO10|10|0'
        && $caseAlias['promotion']['row_fingerprint'] === $res['promotion']['row_fingerprint'],
        'case-insensitive lookup freezes the stored code and row proof');
    // A case-variant accepted by the collation must persist the canonical
    // WEB code, even when the browser typed a different casing.
    $db->begin_transaction();
    try {
        CourseRegistrationPromotionGuard::claimUnique($db, $caseAlias['promotion']);
        $db->query("INSERT INTO inscripcions (DNI, A_PAGAR, PAGAMENT, GENERAT, CURS, `INSC CURS`, IDPAG)
                    VALUES ('12345678Z', '90.00', '0.00', 0, 'CURS', '0', 98)");
        $aliasEnrollment = (int) $db->insert_id;
        CourseRegistrationPromotionGuard::insertPriceSnapshot(
            $db, $caseAlias['promotion'], $aliasEnrollment, 98, '100.00', '90.00'
        );
        $stmtCode = $db->prepare(
            'SELECT DISCOUNT_CODE FROM course_enrollment_pricing_snapshot WHERE ID_INSC = ?'
        );
        $stmtCode->bind_param('i', $aliasEnrollment);
        $stmtCode->execute();
        $stmtCode->bind_result($frozenCode);
        $assert($stmtCode->fetch() === true && $frozenCode === 'PROMO10',
            'case alias writes canonical WEB code in frozen snapshot');
        $stmtCode->close();
    } finally {
        $db->rollback();
    }
    $db->begin_transaction();
    try {
        $noncanonicalClaim = $res['promotion'];
        $noncanonicalClaim['code'] = 'promo10';
        CourseRegistrationPromotionGuard::claimUnique($db, $noncanonicalClaim);
        throw new LogicException('Accepted browser case alias at locked claim');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_PROMOTION_CHANGED_RECONFIRM',
            'claim requires the exact canonical database code');
    } finally {
        $db->rollback();
    }

    // The production schema declares these as integer fields, but a
    // nullable/corrupt historical fixture must never be coerced to 0.
    foreach ([
        'USED' => 'COURSE_UNIQUE_PROMOTION_UNAVAILABLE',
        'ACUM' => 'COURSE_UNIQUE_PROMOTION_UNAVAILABLE',
        'TIPUS_CALC' => 'COURSE_UNIQUE_PROMOTION_CALC_INVALID',
    ] as $column => $errorCode) {
        $db->begin_transaction();
        try {
            $db->query('UPDATE promocions SET ' . $column . ' = NULL WHERE ID = 1');
            CourseRegistrationPriceGuard::validate(
                $db, 1, 'CURS', '30', '10', '12345678Z', 'N',
                $makePost('90.00', 0, 'PROMO10|99|0')
            );
            throw new LogicException('Accepted nullable promotion state ' . $column);
        } catch (RuntimeException $e) {
            if ($e instanceof LogicException) { throw $e; }
            $assert($e->getMessage() === $errorCode,
                'invalid promotion state fails closed: ' . $column);
        } finally {
            $db->rollback();
        }
    }

    // Regression: TIPUS_CALC is the number 1/2, not an amount in euros.
    // This note is frozen during authoritative pricing before IDPAG/SMTP.
    $assert($res['promotion']['observation_note'] === 'Promoció PROMO10 del 10%',
        'percent note uses server percentage');
    foreach ([
        'amount based coupon' => [
            "UPDATE promocions SET TIPUS_CALC=1, PREU='20.00' WHERE ID=1",
            '80.00', 'PROMO10|99|1', 'Promoció PROMO10 de 20.00€'
        ],
        'fixed final price coupon' => [
            "UPDATE promocions SET TIPUS_CALC=2, PREU_FIX='30.00' WHERE ID=1",
            '30.00', 'PROMO10|99|2',
            'Promoció PROMO10 amb preu final de 30.00€'
        ],
    ] as $label => [$sql, $expectedNet, $coupon, $expectedNote]) {
        $db->begin_transaction();
        try {
            $db->query($sql);
            $quoted = CourseRegistrationPriceGuard::validate(
                $db, 1, 'CURS', '30', '10', '12345678Z', 'N',
                $makePost($expectedNet, 0, $coupon)
            );
            $assert($quoted['net'] === $expectedNet
                && $quoted['promotion']['observation_note'] === $expectedNote,
                'accurate server note: ' . $label);
        } finally {
            $db->rollback();
        }
    }

    $resMeeting = CourseRegistrationPriceGuard::validate(
        $db, 1, 'CURS', '30', '10', '12345678Z', 'N', $makePost('80.00', 0, '', 'TROB|99|10')
    );
    $assert($resMeeting['net'] === '80.00' && $resMeeting['promotion']['kind'] === 'MEETING',
        'meeting code exact scope');
    // Regression prepared for disposable MySQL8 only. Previously, a MEETING
    // row whose edition/course used noncanonical characters could pass the
    // authoritative price guard and fail much later in the mail formatter,
    // AFTER UC107 reserved IDPAG and sent internal recovery SMTP.
    // The preview and email already refuse these scope strings.
    foreach ([
        'meeting edition with legacy hash' => ['CURS|20|10#', 'CURS', '10#'],
        'meeting edition with HTML' => ['CURS|20|10<script>', 'CURS', '10<script>'],
        'meeting noncanonical course' => ['CUR#S|20|10', 'CUR#S', '10'],
    ] as $label => [$storedScope, $postedCourse, $postedEdition]) {
        $db->begin_transaction();
        try {
            $stmtScope = $db->prepare('UPDATE trobades SET CURS_DESCOMPTE = ? WHERE ID = 1');
            $stmtScope->bind_param('s', $storedScope);
            $stmtScope->execute();
            $stmtScope->close();
            CourseRegistrationPriceGuard::validate(
                $db, 1, $postedCourse, '30', $postedEdition, '12345678Z', 'N',
                $makePost('80.00', 0, '', 'TROB|20|' . $postedEdition)
            );
            throw new LogicException('Accepted noncanonical MEETING scope: ' . $label);
        } catch (RuntimeException $error) {
            if ($error instanceof LogicException) throw $error;
            $assert($error->getMessage() === 'COURSE_MEETING_PROMOTION_SCOPE_INVALID',
                $label . ': rejected before enrollment/SMTP');
        } finally {
            $db->rollback();
        }
    }
    try {
        CourseRegistrationPriceGuard::validate(
            $db, 1, 'CURS', '30', '10', '12345678Z', 'N', $makePost('0.01', 0, 'PROMO10|99|0')
        );
        throw new LogicException('Accepted altered price');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_PRICE_CHANGED_RECONFIRM', 'altered amount rejected');
    }
    // Malformed form arrays must fail before enrollment side effects,
    // not be cast to the literal coupon code "Array".
    foreach ([
        'personal array' => ['promocioAplicada' => ['PROMO10']],
        'meeting array' => ['promocioATrobadaplicada' => ['TROB']],
    ] as $label => $badInput) {
        try {
            CourseRegistrationPriceGuard::validate(
                $db, 1, 'CURS', '30', '10', '12345678Z', 'N',
                array_replace($makePost('90.00', 0, 'PROMO10|99|0'), $badInput)
            );
            throw new LogicException('Accepted malformed promotion POST: ' . $label);
        } catch (RuntimeException $e) {
            if ($e instanceof LogicException) { throw $e; }
            $assert($e->getMessage() === 'COURSE_PROMOTION_INPUT_INVALID',
                'malformed promotion input rejected: ' . $label);
        }
    }
    // A caller with the correct discounted NET but a different gross
    // cannot freeze an invented discount, even with a valid server coupon.
    foreach ([
        'UNIQUE' => [$res['promotion'], '90.00'],
        'MEETING' => [$resMeeting['promotion'], '80.00'],
    ] as $kind => [$promotionUnderTest, $knownNet]) {
        try {
            CourseRegistrationPromotionGuard::insertPriceSnapshot(
                $db, $promotionUnderTest, 999, 999, '110.00', $knownNet
            );
            throw new LogicException('Accepted an invented snapshot base: ' . $kind);
        } catch (RuntimeException $e) {
            if ($e instanceof LogicException) { throw $e; }
            $assert($e->getMessage() === 'COURSE_PRICING_SNAPSHOT_INVALID',
                'snapshot rejects forged gross with unchanged net: ' . $kind);
        }
    }

    // TIMESTAMP is rendered in the MySQL SESSION time zone. In Europe/Madrid
    // a displayed UTC expiry 30 minutes away would be misread by PHP as
    // already past (winter +1h, summer +2h). The DB clock must decide.
    $db->query("SET time_zone = '+00:00'");
    $db->query("UPDATE promocions SET DATAF = UTC_TIMESTAMP() + INTERVAL 30 MINUTE WHERE ID = 1");
    $utcValid = CourseRegistrationPriceGuard::validate(
        $db, 1, 'CURS', '30', '10', '12345678Z', 'N', $makePost('90.00', 0, 'PROMO10|99|0')
    );
    $db->begin_transaction();
    CourseRegistrationPromotionGuard::claimUnique($db, $utcValid['promotion']);
    $db->rollback();
    $assert((int) $db->query('SELECT USED FROM promocions WHERE ID = 1')->fetch_row()[0] === 0,
        'UTC timestamp near expiry stays eligible and rollback is atomic');
    $db->query("UPDATE promocions SET DATAF = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE ID = 1");
    try {
        CourseRegistrationPriceGuard::validate(
            $db, 1, 'CURS', '30', '10', '12345678Z', 'N', $makePost('90.00', 0, 'PROMO10|99|0')
        );
        throw new LogicException('Accepted expired MySQL TIMESTAMP');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_UNIQUE_PROMOTION_EXPIRED',
            'expired UTC timestamp rejected by the database clock');
    }
    $db->query("UPDATE promocions SET DATAF = UTC_TIMESTAMP() + INTERVAL 1 DAY WHERE ID = 1");
    $res = CourseRegistrationPriceGuard::validate(
        $db, 1, 'CURS', '30', '10', '12345678Z', 'N', $makePost('90.00', 0, 'PROMO10|99|0')
    );
    // UC-020d: the original preview may have been valid, but an operator can
    // change the commercial row before the enrollment transaction claims it.
    // The lock must re-read the EXACT holder, scope, dates and calculation.
    foreach ([
        'holder change' => "UPDATE promocions SET DNI = '11111111H' WHERE ID = 1",
        'course scope change' => "UPDATE promocions SET CURS = 'OTHER' WHERE ID = 1",
        'edition scope change' => "UPDATE promocions SET MES = '11' WHERE ID = 1",
        'percentage change' => "UPDATE promocions SET PERCENTATGE = 20 WHERE ID = 1",
        'amount change' => "UPDATE promocions SET PREU = '4.00' WHERE ID = 1",
        'mode change' => "UPDATE promocions SET TIPUS_CALC = 1 WHERE ID = 1",
        'expiry change' => "UPDATE promocions SET DATAF = NOW() + INTERVAL 2 DAY WHERE ID = 1",
        'code ambiguity' => "INSERT INTO promocions
            SELECT 2, CODI_DESCOMPTE, DNI, MES, CURS, PERCENTATGE, USED,
                DATAI, DATAF, TIPUS_CALC, PREU, PREU_FIX, ACUM
            FROM promocions WHERE ID = 1",
    ] as $label => $sql) {
        $db->begin_transaction();
        try {
            $db->query($sql);
            CourseRegistrationPromotionGuard::claimUnique($db, $res['promotion']);
            throw new LogicException('Accepted changed promotion: ' . $label);
        } catch (RuntimeException $e) {
            if ($e instanceof LogicException) { throw $e; }
            $assert($e->getMessage() === 'COURSE_PROMOTION_CHANGED_RECONFIRM',
                'changed promotion blocked: ' . $label);
        } finally {
            $db->rollback();
        }
    }

    // The base tariff was verified before mail/IDPAG. A later edit to
    // its amount or validity window must be rejected under FOR SHARE,
    // not paired with an otherwise unchanged personal promotion.
    foreach ([
        'base tariff amount' => "UPDATE preu SET IMPORT = '120.00' WHERE ID = 1",
        'base tariff validity' => "UPDATE preu SET DATAF = NOW() + INTERVAL 3 DAY WHERE ID = 1",
    ] as $label => $sql) {
        $db->begin_transaction();
        try {
            $db->query($sql);
            CourseRegistrationPromotionGuard::claimUnique($db, $res['promotion']);
            throw new LogicException('Accepted changed base tariff: ' . $label);
        } catch (RuntimeException $e) {
            if ($e instanceof LogicException) { throw $e; }
            $assert($e->getMessage() === 'COURSE_BASE_PRICE_CHANGED_RECONFIRM',
                'changed base tariff blocked: ' . $label);
        } finally {
            $db->rollback();
        }
    }
    $withoutTariffProof = $res['promotion'];
    unset($withoutTariffProof['base_price_proof']);
    $db->begin_transaction();
    try {
        CourseRegistrationPromotionGuard::claimUnique($db, $withoutTariffProof);
        throw new LogicException('Accepted claim without server tariff proof');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_BASE_TARIFF_PROOF_REQUIRED',
            'missing authoritative tariff proof fails closed');
    } finally {
        $db->rollback();
    }

    // MEETING has no claimUnique(), so the snapshot writer itself must
    // revalidate the original tariff inside the enrollment transaction.
    $db->begin_transaction();
    try {
        $db->query("UPDATE preu SET IMPORT = '120.00' WHERE ID = 1");
        CourseRegistrationPromotionGuard::insertPriceSnapshot(
            $db, $resMeeting['promotion'], 77, 77, '100.00', '80.00'
        );
        throw new LogicException('Meeting snapshot accepted a changed base tariff');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_BASE_PRICE_CHANGED_RECONFIRM',
            'reusable meeting snapshot rejects changed base tariff');
    } finally {
        $db->rollback();
    }
    // A reusable meeting is not claimed with USED=1, but its commercial
    // terms and unique active prefix must still be frozen at INSERT time.
    foreach ([
        'meeting discount changed' =>
            "UPDATE trobades SET CURS_DESCOMPTE = 'CURS|35|10' WHERE ID = 1",
        'meeting edition changed' =>
            "UPDATE trobades SET CURS_DESCOMPTE = 'CURS|20|11' WHERE ID = 1",
        'meeting start changed' =>
            "UPDATE trobades SET DATA_INICI = NOW() - INTERVAL 10 DAY WHERE ID = 1",
        'meeting code changed' =>
            "UPDATE trobades SET CODI_DESCOMPTE = 'OTHER|7' WHERE ID = 1",
        'meeting deactivated' =>
            "UPDATE trobades SET ESTAT = 0 WHERE ID = 1",
        'meeting duplicate introduced' =>
            "INSERT INTO trobades SELECT 2, CODI_DESCOMPTE, CURS_DESCOMPTE, DATA_INICI, ESTAT
                 FROM trobades WHERE ID = 1",
    ] as $label => $sql) {
        $db->begin_transaction();
        try {
            $db->query($sql);
            CourseRegistrationPromotionGuard::insertPriceSnapshot(
                $db, $resMeeting['promotion'], 77, 77, '100.00', '80.00'
            );
            throw new LogicException('Accepted changed meeting row: ' . $label);
        } catch (RuntimeException $e) {
            if ($e instanceof LogicException) { throw $e; }
            $assert($e->getMessage() === 'COURSE_MEETING_PROMOTION_CHANGED_RECONFIRM',
                'meeting row changed or ambiguous: ' . $label);
        } finally {
            $db->rollback();
        }
    }
    $meetingMissingProof = $resMeeting['promotion'];
    unset($meetingMissingProof['meeting_row_fingerprint']);
    $db->begin_transaction();
    try {
        CourseRegistrationPromotionGuard::insertPriceSnapshot(
            $db, $meetingMissingProof, 77, 77, '100.00', '80.00'
        );
        throw new LogicException('Accepted meeting with missing source proof');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_MEETING_PROMOTION_PROOF_REQUIRED',
            'missing meeting proof rejected');
    } finally {
        $db->rollback();
    }
    // A read-only temporary fixture can check that a legacy MyISAM trobades
    // table is refused before any enrollment, then restore test InnoDB.
    $db->query('ALTER TABLE trobades ENGINE=MyISAM');
    try {
        CourseRegistrationPromotionGuard::validate(
            $db, '', 'TROB|20|10', 10000, 'CURS', '30', '10', '12345678Z', 0
        );
        throw new LogicException('Accepted MyISAM reusable meeting');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_PROMOTION_REQUIRES_INNODB',
            'MyISAM reusable meeting fails closed');
    } finally {
        $db->query('ALTER TABLE trobades ENGINE=InnoDB');
    }
    // A promotion array created by hand or an older consumer cannot claim
    // without the server-derived row fingerprint.
    $withoutProof = $res['promotion'];
    unset($withoutProof['row_fingerprint']);
    try {
        CourseRegistrationPromotionGuard::claimUnique($db, $withoutProof);
        throw new LogicException('Accepted claim without row proof');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_PROMOTION_CLAIM_INVALID',
            'claim without DB proof rejected');
    }
    $db->begin_transaction();
    CourseRegistrationPromotionGuard::claimUnique($db, $res['promotion']);
    $db->query("INSERT INTO inscripcions (DNI, A_PAGAR, PAGAMENT, GENERAT, CURS, `INSC CURS`, IDPAG)
                VALUES ('12345678Z', '90.00', '0.00', 0, 'CURS', '0', 11)");
    CourseRegistrationPromotionGuard::insertPriceSnapshot(
        $db, $res['promotion'], (int) $db->insert_id, 11, '100.00', '90.00'
    );
    $db->rollback();
    $status = (int) $db->query('SELECT USED FROM promocions WHERE ID = 1')->fetch_row()[0];
    $count = (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetch_row()[0];
    $assert($status === 0 && $count === 0, 'promotion and enrollment rollback together');
    $assert((int) $db->query('SELECT COUNT(*) FROM course_enrollment_pricing_snapshot')->fetch_row()[0] === 0,
        'price snapshot rolls back with enrollment and coupon');
    $db->begin_transaction();
    CourseRegistrationPromotionGuard::claimUnique($db, $res['promotion']);
    $db->query("INSERT INTO inscripcions (DNI, A_PAGAR, PAGAMENT, GENERAT, CURS, `INSC CURS`, IDPAG)
                VALUES ('12345678Z', '90.00', '0.00', 0, 'CURS', '0', 12)");
    CourseRegistrationPromotionGuard::insertPriceSnapshot(
        $db, $res['promotion'], (int) $db->insert_id, 12, '100.00', '90.00'
    );
    $db->commit();
    $assert((int) $db->query('SELECT USED FROM promocions WHERE ID=1')->fetch_row()[0] === 1,
        'used marker commits');
    $snap = $db->query('SELECT BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT
        FROM course_enrollment_pricing_snapshot')->fetch_assoc();
    $assert($snap['BASE_AMOUNT'] === '100.00' && $snap['DISCOUNT_AMOUNT'] === '10.00'
        && $snap['NET_AMOUNT'] === '90.00', 'frozen price snapshot persists');
    // Cross-system read: SIF must independently verify WEB source, return
    // separate original price/discount and reject a changed legacy net.
    $pdo = new PDO(
        'mysql:host=' . getenv('WEB_DB_HOST') . ';port=' . (getenv('WEB_DB_PORT') ?: '3306')
          . ';dbname=' . getenv('WEB_DB_NAME') . ';charset=utf8mb4',
        (string) getenv('WEB_DB_USER'), (string) getenv('WEB_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $repo = new \Prisma\Sif\Repository\LegacyCourseSnapshotRepository();
    $reader = (new ReflectionClass($repo))->getMethod('loadFrozenPromotionalDiscount');
    $frozen = $reader->invoke($repo, $pdo, ['ID' => 1, 'A_PAGAR' => '90.00'], 12);
    $assert($frozen['base'] === '100.00' && $frozen['amount'] === '10.00'
        && $frozen['code'] === 'PROMO10', 'SIF reads verified frozen promo line');
    try {
        $reader->invoke($repo, $pdo, ['ID' => 1, 'A_PAGAR' => '89.99'], 12);
        throw new LogicException('SIF accepted a mismatched discounted enrollment');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getCode() === 409, 'SIF refuses a changed net after WEB commit');
    }
    $pdo = null;

    try {
        $db->begin_transaction();
        CourseRegistrationPromotionGuard::claimUnique($db, $res['promotion']);
        throw new LogicException('Reused unique promotion');
    } catch (RuntimeException $e) {
        $db->rollback();
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_PROMOTION_ALREADY_CLAIMED', 'unique promotion replay rejected');
    }
    // UC020d: the course/edition must still point to the originally
    // quoted server tariff when we freeze the promotional snapshot.
    $db->begin_transaction();
    CourseRegistrationPromotionGuard::assertCourseTariffBinding(
        $db, $res['promotion'], 'CURS', 2026, '10', '30', '1', '2026CURS10'
    );
    $db->rollback();
    $assert(true, 'same academic course and original tariff remain locked');
    foreach ([
        'course price reference' => "UPDATE curs SET ID_PREU=2 WHERE ID_CURS='2026CURS10'",
        'course row replaced' => "UPDATE curs SET ID_CURS='REPLACED' WHERE ID_CURS='2026CURS10'",
        'course hours' => "UPDATE curs SET HORES=40 WHERE ID_CURS='2026CURS10'",
        'academic state' => "UPDATE curs SET ESTAT='0' WHERE ID_CURS='2026CURS10'",
    ] as $label => $mutation) {
        $db->begin_transaction();
        try {
            $db->query($mutation);
            CourseRegistrationPromotionGuard::assertCourseTariffBinding(
                $db, $res['promotion'], 'CURS', 2026, '10', '30', '1', '2026CURS10'
            );
            throw new LogicException('Accepted changed academic binding: ' . $label);
        } catch (RuntimeException $e) {
            if ($e instanceof LogicException) throw $e;
            $assert($e->getMessage() === 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM',
                'academic binding changed: ' . $label);
        } finally {
            $db->rollback();
        }
    }
    $db->query('ALTER TABLE curs ENGINE=MyISAM');
    try {
        CourseRegistrationPromotionGuard::assertCourseTariffBinding(
            $db, $res['promotion'], 'CURS', 2026, '10', '30', '1', '2026CURS10'
        );
        throw new LogicException('Allowed nontransactional curs');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $assert($e->getMessage() === 'COURSE_PROMOTION_COURSE_REQUIRES_INNODB',
            'MyISAM academic binding rejected');
    } finally {
        $db->query('ALTER TABLE curs ENGINE=InnoDB');
    }
    // The historic WEB dump used MyISAM. A one-use promo must fail closed
    // before any mail/IDPAG/INSERT when the real schema is still non-atomic.
    $db->query('ALTER TABLE promocions ENGINE=MyISAM');
    try {
        CourseRegistrationPromotionGuard::validate(
            $db, 'PROMO10|10|0', '', 10000, 'CURS', '30', '10', '12345678Z', 0
        );
        throw new LogicException('Accepted a MyISAM one-use promotion');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_PROMOTION_REQUIRES_INNODB',
            'MyISAM promotion rejected before claiming or writing');
    }
    echo "CourseRegistrationPromotionMySQLTest: {$n} checks PASS\n";
} finally {
    foreach (['course_enrollment_pricing_snapshot', 'trobades', 'promocions', 'inscripcions', 'descomptes', 'preu', 'curs'] as $table) {
        try { $db->query('DROP TABLE IF EXISTS ' . $table); } catch (Throwable) {}
    }
    $db->close();
}
