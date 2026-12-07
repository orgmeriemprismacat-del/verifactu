<?php
declare(strict_types=1);

/**
 * UC-020d: real two-connection lock/rollback test, never for a populated DB.
 * Operates exclusively on an empty, disposable sif_legacy_test_priceguard* schema.
 * Run only after explicitly arranging MySQL 8/mysqli and a disposable schema.
 */
$database = (string) getenv('WEB_DB_NAME');
if (PHP_SAPI !== 'cli' || getenv('SIF_ENV') !== 'test'
    || getenv('COURSE_PRICEGUARD_DESTRUCTIVE_TEST') !== '1'
    || getenv('UC020D_TWO_CONNECTION_TEST') !== '1'
    || preg_match('/^sif_legacy_test_priceguard(?:_[a-z0-9_]+)?$/D', $database) !== 1) {
    fwrite(STDERR, "REFUSED: disposable test environment and explicit opt-in required.\n");
    exit(2);
}
if (!extension_loaded('mysqli')) {
    fwrite(STDERR, "NO EXECUTAT: mysqli extension unavailable.\n");
    exit(2);
}

require_once dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';
require_once dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connect = static function () use ($database): mysqli {
    $db = new mysqli(
        (string) getenv('WEB_DB_HOST'), (string) getenv('WEB_DB_USER'),
        (string) getenv('WEB_DB_PASSWORD'), $database,
        (int) (getenv('WEB_DB_PORT') ?: 3306)
    );
    $db->set_charset('utf8mb4');
    $db->query("SET time_zone = '+00:00'");
    return $db;
};

$a = null;
$b = null;
$created = [];
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $checks++;
};
$claimAndFreeze = static function (mysqli $db, array $promotion, int $idpag): void {
    CourseRegistrationPromotionGuard::assertCourseTariffBinding(
        $db, $promotion, 'CURS', 2026, '10', '30', '1', '2026CURS10'
    );
    CourseRegistrationPromotionGuard::claimUnique($db, $promotion);
    $stmt = $db->prepare('INSERT INTO inscripcions (DNI, A_PAGAR, IDPAG) VALUES (?, ?, ?)');
    $holder = '12345678Z';
    $net = '90.00';
    try {
        $stmt->bind_param('ssi', $holder, $net, $idpag);
        $stmt->execute();
        $idInsc = $db->insert_id;
    } finally {
        $stmt->close();
    }
    CourseRegistrationPromotionGuard::insertPriceSnapshot(
        $db, $promotion, (int) $idInsc, $idpag, '100.00', '90.00'
    );
};
$mustTimeout = static function (mysqli $db, array $promotion) use ($check): void {
    try {
        CourseRegistrationPromotionGuard::claimUnique($db, $promotion);
        throw new LogicException('A second session claimed a row locked by the first');
    } catch (mysqli_sql_exception $e) {
        $check($e->getCode() === 1205, 'second connection receives InnoDB lock wait timeout');
    }
};

try {
    $a = $connect();
    $b = $connect();
    $check((string) $a->query('SELECT DATABASE()')->fetch_row()[0] === $database,
        'connection A uses the disposable schema');
    $check((string) $b->query('SELECT DATABASE()')->fetch_row()[0] === $database,
        'connection B uses the same disposable schema');
    $check($a->query('SHOW TABLES')->num_rows === 0, 'disposable schema starts empty');
    $a->query('CREATE TABLE inscripcions (
        ID INT PRIMARY KEY AUTO_INCREMENT, DNI VARCHAR(30) NOT NULL,
        A_PAGAR DECIMAL(10,2) NOT NULL, IDPAG BIGINT NOT NULL
    ) ENGINE=InnoDB');
    $created[] = 'inscripcions';
    $a->query('CREATE TABLE preu (
        ID INT PRIMARY KEY, IMPORT DECIMAL(10,2) NOT NULL,
        DATAI TIMESTAMP NOT NULL, DATAF TIMESTAMP NULL
    ) ENGINE=InnoDB');
    $created[] = 'preu';
    $a->query('CREATE TABLE curs (
        ID_CURS VARCHAR(30) PRIMARY KEY, CURS VARCHAR(30), ANY INT,
        MES VARCHAR(10), ID_PREU INT, HORES INT, ESTAT VARCHAR(2)
    ) ENGINE=InnoDB');
    $created[] = 'curs';
    $a->query('CREATE TABLE promocions (
        ID INT PRIMARY KEY, CODI_DESCOMPTE VARCHAR(25) NOT NULL,
        DNI VARCHAR(30) NULL, MES VARCHAR(10), CURS VARCHAR(30),
        PERCENTATGE INT, USED INT, DATAI TIMESTAMP, DATAF TIMESTAMP,
        TIPUS_CALC INT, PREU DECIMAL(10,2), PREU_FIX DECIMAL(10,2), ACUM INT,
        KEY idx_promo_code (CODI_DESCOMPTE)
    ) ENGINE=InnoDB');
    $created[] = 'promocions';
    $a->query('CREATE TABLE trobades (
        ID INT PRIMARY KEY, CODI_DESCOMPTE VARCHAR(25),
        CURS_DESCOMPTE VARCHAR(40), DATA_INICI DATETIME, ESTAT INT
    ) ENGINE=InnoDB');
    $created[] = 'trobades';
    $a->query('CREATE TABLE course_enrollment_pricing_snapshot (
        ID_INSC INT PRIMARY KEY, IDPAG BIGINT UNSIGNED,
        BASE_AMOUNT DECIMAL(12,2), DISCOUNT_AMOUNT DECIMAL(12,2),
        NET_AMOUNT DECIMAL(12,2), DISCOUNT_KIND VARCHAR(20),
        DISCOUNT_CODE VARCHAR(25), DISCOUNT_MODE VARCHAR(16),
        DISCOUNT_PCT INT NULL, PROMOTION_REF_ID INT NULL
    ) ENGINE=InnoDB');
    $created[] = 'course_enrollment_pricing_snapshot';
    $a->query("INSERT INTO preu VALUES
        (1, '100.00', NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 1 DAY)");
    $a->query("INSERT INTO curs VALUES ('2026CURS10', 'CURS', 2026, '10', 1, 30, '1')");
    $a->query("INSERT INTO promocions VALUES
        (1, 'LOCK10', '12345678Z', '10', 'CURS', 10, 0,
         NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 1 DAY,
         0, '0.00', '0.00', 0)");
    $a->query("INSERT INTO trobades VALUES
        (1, 'MEET|7', 'CURS|20|10', NOW() - INTERVAL 1 DAY, 1)");
    // Range-lock semantics differ at READ COMMITTED; explicitly qualify
    // the safe supported isolation of this disposable test session.
    $a->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $b->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $b->query('SET innodb_lock_wait_timeout = 1');
    $validate = static fn(mysqli $db): array => CourseRegistrationPriceGuard::validate(
        $db, 1, 'CURS', '30', '10', '12345678Z', 'N', [
            'tipusDescompte' => '0', 'preuCar' => '100.00',
            'preuDescompte' => '90.00', 'promocioAplicada' => 'LOCK10|99|0',
            'promocioATrobadaplicada' => '', 'aplicarSaldo' => '0',
        ]
    )['promotion'];
    $promotion = $validate($a);
    $check($promotion['net_cents'] === 9000
        && preg_match('/^[a-f0-9]{64}$/D', (string) ($promotion['row_fingerprint'] ?? '')) === 1
        && preg_match('/^[a-f0-9]{64}$/D', (string) ($promotion['base_price_proof'] ?? '')) === 1,
        'server tariff and promotion fingerprints are authoritative');

    // Winner A holds the row lock until the enrollment and snapshot commit.
    $a->begin_transaction();
    $claimAndFreeze($a, $promotion, 101);
    // A's academic FOR SHARE must block price-table reassignment by B.
    $b->begin_transaction();
    try {
        $b->query("UPDATE curs SET ID_PREU=2 WHERE ID_CURS='2026CURS10'");
        throw new LogicException('Concurrent editor changed course tariff');
    } catch (mysqli_sql_exception $e) {
        $check($e->getCode() === 1205, 'academic tariff reassignment waits for commit');
    } finally {
        $b->rollback();
    }
    $b->begin_transaction();
    try {
        $mustTimeout($b, $promotion);
    } finally {
        $b->rollback();
    }
    // While A holds a shared lock on the base tariff, an administrator
    // represented by B must not update its amount before A commits.
    $b->begin_transaction();
    try {
        $b->query("UPDATE preu SET IMPORT = '120.00' WHERE ID = 1");
        throw new LogicException('Concurrent base tariff mutation bypassed FOR SHARE');
    } catch (mysqli_sql_exception $e) {
        $check($e->getCode() === 1205, 'base tariff edit blocks on the shared lock');
    } finally {
        $b->rollback();
    }
    // Even an independent commercial editor must not mutate the coupon
    // after winner A has locked it but before its enrollment COMMIT.
    $b->begin_transaction();
    try {
        $b->query("UPDATE promocions SET PERCENTATGE = 25 WHERE ID = 1");
        throw new LogicException('Competing promotion edit bypassed row lock');
    } catch (mysqli_sql_exception $e) {
        $check($e->getCode() === 1205,
            'concurrent promotion edit waits for enrollment transaction');
    } finally {
        $b->rollback();
    }
    $a->commit();
    $check((int) $a->query('SELECT USED FROM promocions WHERE ID=1')->fetch_row()[0] === 1,
        'first winner commits USED=1');
    $check((int) $a->query('SELECT COUNT(*) FROM inscripcions')->fetch_row()[0] === 1
        && (int) $a->query('SELECT COUNT(*) FROM course_enrollment_pricing_snapshot')->fetch_row()[0] === 1,
        'winner commits exactly one enrollment and matching snapshot');
    $b->begin_transaction();
    try {
        CourseRegistrationPromotionGuard::claimUnique($b, $promotion);
        throw new LogicException('Second claim unexpectedly accepted after commit');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) {
            throw $e;
        }
        $check($e->getMessage() === 'COURSE_PROMOTION_ALREADY_CLAIMED',
            'losing session cannot reuse the code after commit');
    } finally {
        $b->rollback();
    }

    // In a disposable schema, reset the fixture and prove a rollback releases
    // the lock and USED claim together. This is not a post-Redsys release rule.
    $a->query('DELETE FROM course_enrollment_pricing_snapshot');
    $a->query('DELETE FROM inscripcions');
    $a->query('UPDATE promocions SET USED = 0 WHERE ID = 1');
    $fresh = $validate($a);
    $b->query("UPDATE preu SET IMPORT = '120.00' WHERE ID = 1");
    $b->begin_transaction();
    try {
        CourseRegistrationPromotionGuard::claimUnique($b, $fresh);
        throw new LogicException('Stale base price was accepted');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $check($e->getMessage() === 'COURSE_BASE_PRICE_CHANGED_RECONFIRM',
            'changed tariff is refused even with an unchanged coupon');
    } finally {
        $b->rollback();
    }
    $b->query("UPDATE preu SET IMPORT = '100.00' WHERE ID = 1");
    $a->begin_transaction();
    CourseRegistrationPromotionGuard::claimUnique($a, $fresh);
    $b->begin_transaction();
    try {
        $mustTimeout($b, $fresh);
    } finally {
        $b->rollback();
    }
    $a->rollback();
    $check((int) $a->query('SELECT USED FROM promocions WHERE ID=1')->fetch_row()[0] === 0,
        'aborted enrollment releases its uncommitted USED marker');
    $b->begin_transaction();
    $claimAndFreeze($b, $fresh, 102);
    $b->commit();
    $check((int) $a->query('SELECT USED FROM promocions WHERE ID=1')->fetch_row()[0] === 1
        && (int) $a->query('SELECT COUNT(*) FROM course_enrollment_pricing_snapshot')->fetch_row()[0] === 1,
        'other session succeeds only after rollback, without duplicated snapshots');
    // Reusable MEETING: an active discount must be revalidated under a
    // range lock, even though this channel never updates promocions.USED.
    $meeting = CourseRegistrationPriceGuard::validate(
        $a, 1, 'CURS', '30', '10', '12345678Z', 'N', [
            'tipusDescompte' => '0', 'preuCar' => '100.00',
            'preuDescompte' => '80.00', 'promocioAplicada' => '',
            'promocioATrobadaplicada' => 'MEET|99|10',
        ]
    )['promotion'];
    $check($meeting['kind'] === 'MEETING'
        && preg_match('/^[a-f0-9]{64}$/D', (string) $meeting['meeting_row_fingerprint']) === 1,
        'meeting source proof originates in WEB database');
    $a->begin_transaction();
    CourseRegistrationPromotionGuard::assertCourseTariffBinding(
        $a, $meeting, 'CURS', 2026, '10', '30', '1', '2026CURS10'
    );
    CourseRegistrationPromotionGuard::insertPriceSnapshot(
        $a, $meeting, 88, 888, '100.00', '80.00'
    );
    // Both purchasers may use the same reusable meeting. The shared row
    // locks must be compatible even while A is still uncommitted.
    $b->begin_transaction();
    CourseRegistrationPromotionGuard::assertCourseTariffBinding(
        $b, $meeting, 'CURS', 2026, '10', '30', '1', '2026CURS10'
    );
    CourseRegistrationPromotionGuard::insertPriceSnapshot(
        $b, $meeting, 89, 889, '100.00', '80.00'
    );
    $b->commit();
    $check((int) $b->query(
        "SELECT COUNT(*) FROM course_enrollment_pricing_snapshot
         WHERE ID_INSC=89 AND DISCOUNT_KIND='MEETING'"
    )->fetch_row()[0] === 1, 'second legitimate meeting enrollment does not block');
    // A holds next-key locks until COMMIT, so B cannot alter the source or
    // introduce a second matching active prefix during this enrollment.
    $b->begin_transaction();
    try {
        $b->query("UPDATE trobades SET CURS_DESCOMPTE = 'CURS|50|10' WHERE ID = 1");
        throw new LogicException('Meeting source changed before frozen snapshot commit');
    } catch (mysqli_sql_exception $e) {
        $check($e->getCode() === 1205, 'meeting writer blocked before commit');
    } finally {
        $b->rollback();
    }
    $b->begin_transaction();
    try {
        $b->query("INSERT INTO trobades VALUES
            (2, 'MEET|7', 'CURS|50|10', NOW() - INTERVAL 1 DAY, 1)");
        throw new LogicException('Duplicate meeting code inserted during locked claim');
    } catch (mysqli_sql_exception $e) {
        $check($e->getCode() === 1205, 'meeting duplicate insertion blocked');
    } finally {
        $b->rollback();
    }
    $a->commit();
    $check((int) $a->query(
        "SELECT COUNT(*) FROM course_enrollment_pricing_snapshot WHERE ID_INSC=88 AND DISCOUNT_KIND='MEETING'"
    )->fetch_row()[0] === 1, 'one frozen meeting discount after commit');
    $check((int) $a->query('SELECT COUNT(*) FROM trobades')->fetch_row()[0] === 1,
        'no parallel editor introduced a duplicate meeting source');
    echo "UC020D two-connection MySQL: {$checks} checks PASS\n";
} finally {
    foreach ([$b, $a] as $db) {
        if ($db instanceof mysqli) {
            try { $db->rollback(); } catch (Throwable) {}
        }
    }
    if ($a instanceof mysqli) {
        foreach (array_reverse($created) as $table) {
            try { $a->query('DROP TABLE IF EXISTS ' . $table); } catch (Throwable) {}
        }
    }
    if ($b instanceof mysqli) { $b->close(); }
    if ($a instanceof mysqli) { $a->close(); }
}
