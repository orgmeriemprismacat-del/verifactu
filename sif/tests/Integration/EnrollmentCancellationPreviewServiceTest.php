<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Service\EnrollmentCancellationPreviewService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class EnrollmentCancellationPreviewServiceTest
{
    public function testIssuedUnpaidInvoiceIsDetectedWithZeroPayments(): void
    {
        $db = TestDatabase::fresh();
        $this->insertPendingInvoice($db, 42);

        $result = $this->service($db)->preview(
            'CANCEL-TEST-UNPAID-1',
            42,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );

        Assert::same(1, $result['snapshot']['invoice_count']);
        Assert::same('0.00', $result['snapshot']['net_paid_allocated']);
        Assert::same('0.00', $result['snapshot']['available_funds']);
        Assert::same(true, $result['invoice_before_payment_detected']);
        Assert::same(true, $result['capabilities']['requires_fiscal_review']);
        Assert::same(
            'REVIEW_REQUIRED',
            $result['snapshot']['fiscal_status']
        );
    }

    public function testPreviewRegistersAdministrativeCaseBeforeDecision(): void
    {
        $db = TestDatabase::fresh();

        $result = $this->service($db)->preview(
            'CANCEL-TEST-ADMIN-1',
            99,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );

        Assert::same('DECISION_REQUIRED', $result['state']);

        $row = $db->query(
            "SELECT STATE, ENROLLMENT_ID, REQUEST_ID
             FROM enrollment_cancellation_case
             WHERE REQUEST_ID = 'CANCEL-TEST-ADMIN-1'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('DECISION_REQUIRED', $row['STATE']);
        Assert::same(99, (int) $row['ENROLLMENT_ID']);
        Assert::same('CANCEL-TEST-ADMIN-1', $row['REQUEST_ID']);
    }

    public function testSameRequestReusesFrozenCanonicalSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $this->insertPendingInvoice($db, 42);

        $service = $this->service($db);
        $first = $service->preview(
            'CANCEL-TEST-REUSE-1',
            42,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );
        $second = $service->preview(
            'CANCEL-TEST-REUSE-1',
            42,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );

        Assert::same(
            $first['snapshot'],
            $second['snapshot']
        );
    }

    private function service(\PDO $db): EnrollmentCancellationPreviewService
    {
        return new EnrollmentCancellationPreviewService(
            $db,
            new EnrollmentCancellationCaseRepository(new UuidGenerator()),
            new InvoiceReadRepository(),
            new EnrollmentFundMovementRepository(new UuidGenerator()),
            new EnrollmentCancellationDecisionValidator()
        );
    }

    private function insertPendingInvoice(\PDO $db, int $idInsc): void
    {
        $uuid = '00000000-0000-4000-8000-000000000042';

        $db->prepare(
            'INSERT INTO factura (
                UUID_FACTURA, IDEMPOTENCY_KEY, TIPUS_SERIE, ANY_FACT,
                NUM_SEQ, NUM_VISIBLE, TIPUS_FACTURA, DATA_EMISSIO,
                ESTAT_COBRAMENT, ESTAT_FACTURA, ESTAT_AEAT,
                BILLING_NOM_RAO, BILLING_NIF_CIF, IMPORT_BASE,
                BASE_IMPOSABLE, TOTAL, SOURCE_CHANNEL, CREATED_BY
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            'TEST-UC072-UNPAID',
            'A',
            2026,
            42,
            'A2026/000042',
            'F1',
            '2026-10-04 12:00:00',
            'PENDING',
            'ISSUED',
            'PENDING',
            'Client Test',
            '12345678Z',
            '100.00',
            '100.00',
            '100.00',
            'TEST',
            'test',
        ]);

        $db->prepare(
            'INSERT INTO factura_linia (
                UUID_FACTURA, ORDRE, CONCEPTE, QUANTITAT,
                PREU_UNITARI, IMPORT_BASE, BASE_IMPOSABLE, TOTAL,
                SOURCE_TYPE, SOURCE_ID
             ) VALUES (?, 1, ?, 1.00, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            'Curs amb factura abans de cobrament',
            '100.00',
            '100.00',
            '100.00',
            '100.00',
            'INSCRIPCIO',
            $idInsc,
        ]);
        $lineId = (int) $db->lastInsertId();

        $db->prepare(
            'INSERT INTO fact_rels (
                UUID_FACTURA, SOURCE_TYPE, SOURCE_ID,
                RELATION_TYPE, ID_FACTURA_LINIA
             ) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            'INSCRIPCIO',
            $idInsc,
            'ORIGIN',
            $lineId,
        ]);
    }
}
