<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyGiftUsageReconciler;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class LegacyGiftUsageReconcilerTest
{
    public function testMarksGiftUsedOnceAndReusesSameEnrollment(): void
    {
        $db = $this->fixture();
        $service = new LegacyGiftUsageReconciler();

        $first = $service->reconcile($db, 'GIFT-LEGACY-001', 501);
        $second = $service->reconcile($db, 'GIFT-LEGACY-001', 501);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(501, $first['enrollment_id']);
        Assert::same(
            501,
            (int) $db->query(
                "SELECT USAT FROM regal WHERE CODI='GIFT-LEGACY-001'"
            )->fetchColumn()
        );
    }

    public function testRejectsAnotherEnrollmentAfterGiftWasReconciled(): void
    {
        $db = $this->fixture();
        $service = new LegacyGiftUsageReconciler();
        $service->reconcile($db, 'GIFT-LEGACY-001', 501);

        Assert::throws(SifException::class, static function () use (
            $db,
            $service
        ): void {
            $service->reconcile($db, 'GIFT-LEGACY-001', 999);
        }, 409);

        Assert::same(
            501,
            (int) $db->query(
                "SELECT USAT FROM regal WHERE CODI='GIFT-LEGACY-001'"
            )->fetchColumn()
        );
    }

    public function testPreexistingSameEnrollmentIsSafeReplay(): void
    {
        $db = $this->fixture();
        $db->exec('UPDATE regal SET USAT = 501');

        $result = (new LegacyGiftUsageReconciler())->reconcile(
            $db,
            'GIFT-LEGACY-001',
            501
        );

        Assert::same(true, $result['idempotency_reused']);
        Assert::same('RECONCILED', $result['status']);
    }

    public function testActivatesOnlyProvisionalRowWhenGiftIsLinked(): void
    {
        $db = $this->fixture();
        $db->exec("UPDATE inscripcions SET OBSERVACIONS='REGAL SIF PENDENT', `INSC CURS`=NULL");
        $service = new LegacyGiftUsageReconciler();
        $first = $service->reconcile($db, 'GIFT-LEGACY-001', 501);
        $second = $service->reconcile($db, 'GIFT-LEGACY-001', 501);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same('CURS REGAL', $db->query('SELECT OBSERVACIONS FROM inscripcions')->fetchColumn());
        Assert::same('0', (string) $db->query('SELECT `INSC CURS` FROM inscripcions')->fetchColumn());
        Assert::same(501, (int) $db->query('SELECT USAT FROM regal')->fetchColumn());
    }

    public function testContradictoryProvisionalStateDoesNotLinkGift(): void
    {
        $db = $this->fixture();
        $db->exec("UPDATE inscripcions SET OBSERVACIONS='REGAL SIF PENDENT', `INSC CURS`='1'");
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyGiftUsageReconciler())->reconcile($db, 'GIFT-LEGACY-001', 501);
        }, 409);
        Assert::same(null, $db->query('SELECT USAT FROM regal')->fetchColumn());
        Assert::same('1', (string) $db->query('SELECT `INSC CURS` FROM inscripcions')->fetchColumn());
    }

    private function fixture(): \PDO
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE regal (
                ID INT PRIMARY KEY,
                CODI VARCHAR(200) NOT NULL UNIQUE,
                USAT INT NULL
            ) ENGINE=InnoDB'
        );
        $db->exec(
            "INSERT INTO regal (ID, CODI, USAT)
             VALUES (77, 'GIFT-LEGACY-001', NULL)"
        );

        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT PRIMARY KEY,
                pag_observacions VARCHAR(200) NOT NULL,
                A_PAGAR DECIMAL(12,2) NOT NULL,
                OBSERVACIONS VARCHAR(255) NULL,
                `INSC CURS` VARCHAR(1) NULL
            ) ENGINE=InnoDB'
        );
        $db->exec(
            "INSERT INTO inscripcions (ID, pag_observacions, A_PAGAR, OBSERVACIONS, `INSC CURS`)
             VALUES (501, 'GIFT-LEGACY-001', 0, 'CURS REGAL', '0')"
        );
        return $db;
    }
}
