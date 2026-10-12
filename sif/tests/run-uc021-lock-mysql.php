<?php
declare(strict_types=1);

/**
 * Opt-in TWO-CONNECTION InnoDB regression on an existing isolated sif_test*.
 * No migration, truncation, fixture reset, or production access.
 * SIF_ENV=test SIF_UC021_RUN_MYSQL=1 php sif/tests/run-uc021-lock-mysql.php
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentRedsysGuardRepository;
use Prisma\Sif\Tests\Support\TestDatabase;

if (getenv('SIF_ENV') !== 'test' || getenv('SIF_UC021_RUN_MYSQL') !== '1'
    || !extension_loaded('pdo_mysql')) {
    fwrite(STDERR, "[REFUSED] Requires SIF_ENV=test, SIF_UC021_RUN_MYSQL=1 and pdo_mysql.\n");
    exit(2);
}

$a = $b = null;
$order = null;
$id = random_int(900000000, 999999998);
$id2 = $id + 1;
$passed = 0;
$locks = new EnrollmentPaymentFlowLockRepository();
try {
    $a = TestDatabase::connect();
    $b = TestDatabase::connect();
    if ((string) $a->query('SELECT CONNECTION_ID()')->fetchColumn()
        === (string) $b->query('SELECT CONNECTION_ID()')->fetchColumn()) {
        throw new RuntimeException('Two independent MySQL sessions required.');
    }
    $b->exec('SET SESSION innodb_lock_wait_timeout = 1');

    $mustWait = static function (PDO $db, int $sourceId) use ($locks): void {
        $db->beginTransaction();
        try {
            $locks->lockInscription($db, $sourceId);
            throw new RuntimeException('Cross-channel concurrent lock unexpectedly succeeded.');
        } catch (PDOException $error) {
            if (!in_array((int) ($error->errorInfo[1] ?? 0), [1205, 1213], true)) {
                throw $error;
            }
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
    };

    $relations = [
        ['source_type'=>'INSCRIPCIO','source_id'=>$id2,'relation_type'=>'ORIGIN'],
        ['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN'],
    ];
    $a->beginTransaction();
    $locks->lockRelations($a, $relations);
    $mustWait($b, $id);
    ++$passed;
    $a->commit();

    $b->beginTransaction();
    $locks->lockRelations($b, array_reverse($relations));
    $b->commit();
    ++$passed; // Opposite requested order must not deadlock after release.

    $a->beginTransaction();
    $locks->lockInscription($a, $id);
    $mustWait($b, $id);
    $a->rollBack();
    $b->beginTransaction();
    $locks->lockInscription($b, $id);
    $b->commit();
    ++$passed; // Rollback releases the coordination lock.

    // Actual intent appears while UC-021 is blocked, then current read rejects it.
    $order = '2' . str_pad((string) random_int(1, 99999999999), 11, '0', STR_PAD_LEFT);
    $uuid = substr(bin2hex(random_bytes(16)),0,8) . '-'
        . substr(bin2hex(random_bytes(16)),0,4) . '-4'
        . substr(bin2hex(random_bytes(16)),0,3) . '-8'
        . substr(bin2hex(random_bytes(16)),0,3) . '-'
        . substr(bin2hex(random_bytes(16)),0,12);
    $a->beginTransaction();
    $locks->lockInscription($a, $id);
    $stmt = $a->prepare("INSERT INTO redsys_payment_intent (
        UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID, EXPECTED_AMOUNT,
        CURRENCY, TERMINAL, SNAPSHOT_JSON, STATUS, CREATED_BY, EXPIRES_AT
    ) VALUES (?, ?, 1, 'CURS', ?, '1.00', 'EUR', '1', '{}', 'PENDING', 'uc021-mysql-test', ?)");
    $stmt->execute([$uuid, $order, (string) $id, gmdate('Y-m-d H:i:s', time()+3600)]);
    $mustWait($b, $id);
    $a->commit();
    ++$passed;

    $b->beginTransaction();
    $locks->lockInscription($b, $id);
    try {
        (new InvoiceBeforePaymentRedsysGuardRepository())->assertNoBlockingCourseIntents($b, [
            ['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN'],
        ], true);
        throw new RuntimeException('UC-021 failed to reject existing Redsys intent.');
    } catch (SifException $error) {
        if ((int) $error->getCode() !== 409) {
            throw $error;
        }
    } finally {
        if ($b->inTransaction()) {
            $b->rollBack();
        }
    }
    ++$passed;

    echo "UC-021 InnoDB two-session contract: {$passed} passed, 0 failed\n";
} catch (Throwable $error) {
    fwrite(STDERR, '[FAIL] ' . $error->getMessage() . PHP_EOL);
    exit(1);
} finally {
    foreach ([$a, $b] as $db) {
        if ($db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
    }
    if ($a instanceof PDO && $order !== null) {
        try {
            $a->prepare("DELETE FROM redsys_payment_intent WHERE DS_ORDER=? AND CREATED_BY='uc021-mysql-test'")
                ->execute([$order]);
        } catch (Throwable $ignored) {
            fwrite(STDERR, "[WARN] Test intent cleanup failed.\n");
        }
    }
    if ($a instanceof PDO) {
        try {
            $a->prepare("DELETE FROM enrollment_payment_flow_lock WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN (?,?)")
                ->execute([$id, $id2]);
        } catch (Throwable $ignored) {
            fwrite(STDERR, "[WARN] Test coordination-row cleanup failed.\n");
        }
    }
}
