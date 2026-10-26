<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * UC-106: a single-course PAY request must identify exactly one existing
 * WEB enrollment, even when that enrollment has never been paid.
 *
 * These synthetic MySQL fixtures live only on sif_test* and are cleaned up.
 * No production/WEB migration, bank authorization or invoice is executed.
 */
final class Uc106UnpaidEnrollmentLookupTest
{
    public function testPendingEnrollmentIsResolvedWithoutAnyPayment(): void
    {
        $db = $this->database();
        $this->insertEnrollment($db, 710, 700, '0', '0.00');

        $context = $this->lookup($db, 700);

        Assert::same(710, (int) $context['inscription']['ID']);
        Assert::same(700, (int) $context['inscription']['IDPAG']);
        Assert::same('0.00', $context['inscription']['PAGAMENT']);
        Assert::same('120.00', $context['inscription']['A_PAGAR']);
        Assert::same('Curs sintètic', $context['course']['NOM_CURS']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());

        // No second academic enrollment is created by a checkout reread.
        $retried = $this->lookup($db, 700);
        Assert::same($context['inscription']['ID'], $retried['inscription']['ID']);
        Assert::same($context['inscription']['IDPAG'], $retried['inscription']['IDPAG']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testAmbiguousIdpagFailsClosedBeforeCreatingAnyPayment(): void
    {
        $db = $this->database();
        $this->insertEnrollment($db, 710, 700, '0', '0.00');
        $this->insertEnrollment($db, 711, 700, '1', '0.00');

        Assert::throws(SifException::class, function () use ($db): void {
            $this->lookup($db, 700);
        }, 409);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testInactiveSiblingStillMakesIdpagAmbiguous(): void
    {
        $db = $this->database();
        $this->insertEnrollment($db, 710, 700, '0', '0.00');
        $this->insertEnrollment($db, 711, 700, '2', '0.00');

        Assert::throws(SifException::class, function () use ($db): void {
            $this->lookup($db, 700);
        }, 409);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testOldUnpaidEnrollmentDoesNotExpireAutomaticallyOnRead(): void
    {
        $db = $this->database();
        $this->insertEnrollment($db, 710, 700, '0', '0.00', '2018-01-01 09:00:00');

        $context = $this->lookup($db, 700);
        Assert::same('2018-01-01 09:00:00', $context['inscription']['DATA_INSC']);
        Assert::same('0.00', $context['inscription']['PAGAMENT']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testInactiveEnrollmentCannotBePaidAsNormalCourse(): void
    {
        $db = $this->database();
        $this->insertEnrollment($db, 710, 700, '2', '0.00');

        Assert::throws(SifException::class, function () use ($db): void {
            $this->lookup($db, 700);
        }, 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testMissingIdpagCannotCreateEnrollmentOnLookup(): void
    {
        $db = $this->database();
        Assert::throws(SifException::class, function () use ($db): void {
            $this->lookup($db, 700);
        }, 409);
        Assert::throws(SifException::class, function () use ($db): void {
            $this->lookup($db, 0);
        }, 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    public function testUniqueTallerCannotEnterCourseRoute(): void
    {
        $db = $this->database();
        $this->insertEnrollment($db, 710, 700, '0', '0.00');
        $db->exec("UPDATE inscripcions SET TIPUS_INSC = 'T' WHERE ID = 710");
        Assert::throws(SifException::class, fn () => $this->lookup($db, 700), 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn());
    }

    private function database(): PDO
    {
        $db = TestDatabase::fresh();
        $db->exec('DROP TABLE IF EXISTS inscripcions');
        register_shutdown_function(static fn () => $db->exec('DROP TABLE IF EXISTS inscripcions'));
        $db->exec(
            "CREATE TABLE inscripcions (
                ID BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                IDPAG BIGINT UNSIGNED NOT NULL,
                `ANY` INT NOT NULL,
                MES VARCHAR(10) NOT NULL,
                CURS VARCHAR(50) NOT NULL,
                DATA_INSC DATETIME NULL,
                NOM VARCHAR(100) NULL,
                COGNOMS VARCHAR(100) NULL,
                DNI VARCHAR(30) NULL,
                CORREU VARCHAR(150) NULL,
                ADRECA VARCHAR(200) NULL,
                Codi_Postal VARCHAR(16) NULL,
                Poblacio VARCHAR(120) NULL,
                FACTURA_RELACIONADA VARCHAR(100) NULL,
                A_PAGAR DECIMAL(12,2) NOT NULL,
                `INSC CURS` VARCHAR(2) NOT NULL,
                PAGAMENT DECIMAL(12,2) NOT NULL DEFAULT 0,
                FRACCIONAT TINYINT NOT NULL DEFAULT 0,
                FRACCIO VARCHAR(30) NOT NULL DEFAULT '',
                TIPUS_INSC VARCHAR(1) NULL,
                TIPUS_DESC INT NULL,
                VALID_DESC INT NULL,
                USOC_PAYMENT_MODEL VARCHAR(32) NULL,
                ENTITAT BIGINT NULL,
                INDEX idx_uc106_idpag (IDPAG)
            ) ENGINE=InnoDB"
        );
        $db->exec(
            "CREATE TEMPORARY TABLE curs (
                `ANY` INT NOT NULL,
                MES VARCHAR(10) NOT NULL,
                CURS VARCHAR(50) NOT NULL,
                NOM_CURS VARCHAR(150) NOT NULL,
                DATAI DATE NULL,
                DATAF DATE NULL,
                HORES INT NOT NULL,
                ID_PREU BIGINT NULL
            ) ENGINE=InnoDB"
        );
        $db->exec(
            "INSERT INTO curs (`ANY`, MES, CURS, NOM_CURS, DATAI, DATAF, HORES, ID_PREU)
             VALUES (2026, '10', 'ABC', 'Curs sintètic', '2026-10-01', '2026-10-31', 30, 1)"
        );

        return $db;
    }

    private function insertEnrollment(
        PDO $db,
        int $id,
        int $idpag,
        string $status,
        string $paid,
        string $enrolledAt = '2026-10-01 10:00:00'
    ): void {
        $stmt = $db->prepare(
            "INSERT INTO inscripcions (
                ID, IDPAG, `ANY`, MES, CURS, DATA_INSC,
                NOM, COGNOMS, DNI, CORREU, A_PAGAR, `INSC CURS`, PAGAMENT
            ) VALUES (?, ?, 2026, '10', 'ABC', ?,
                      'Persona', 'Prova', '00000000T', 'alumne@example.invalid',
                      '120.00', ?, ?)"
        );
        $stmt->execute([$id, $idpag, $enrolledAt, $status, $paid]);
    }

    /** Disable only the optional promotion bridge while testing legacy lookup. */
    private function lookup(PDO $db, int $idpag): array
    {
        $name = 'SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED';
        $before = getenv($name);
        putenv($name . '=0');
        try {
            return (new LegacyCourseSnapshotRepository())
                ->loadCourseContextByIdpag($db, $idpag);
        } finally {
            if ($before === false) {
                putenv($name);
            } else {
                putenv($name . '=' . $before);
            }
        }
    }
}
