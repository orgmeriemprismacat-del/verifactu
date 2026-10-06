<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Service\EnrollmentCancellationPreviewService;
use Prisma\Sif\Service\EnrollmentCancellationSnapshotService;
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

    public function testRectificativeInReadModelStaysInSameFiscalFamily(): void
    {
        $db = TestDatabase::fresh();
        $this->insertPendingInvoice($db, 42);
        $this->insertRectificativeInvoice(
            $db,
            42,
            '00000000-0000-4000-8000-000000000042'
        );

        $result = $this->service($db)->preview(
            'CANCEL-TEST-FISCAL-FAMILY-1',
            42,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );

        Assert::same(1, $result['snapshot']['invoice_count']);
        Assert::same(
            2,
            $result['snapshot']['related_invoice_count']
        );
        Assert::same(
            'ROOT',
            $result['snapshot']['fiscal_roots'][0]['fiscal_role']
        );
        Assert::same(
            'RECTIFICATION_PRESENT',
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

    public function testPendingPreviewRefreshesAfterLatePayment(): void
    {
        $db = TestDatabase::fresh();
        $this->insertPendingInvoice($db, 42);

        $service = $this->service($db);
        $first = $service->preview(
            'CANCEL-TEST-LATE-PAYMENT-1',
            42,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );
        Assert::same('0.00', $first['snapshot']['available_funds']);

        $this->insertConfirmedPayment(
            $db,
            '00000000-0000-4000-8000-000000000042',
            '100.00'
        );

        $second = $service->preview(
            'CANCEL-TEST-LATE-PAYMENT-1',
            42,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );

        Assert::same('100.00', $second['snapshot']['available_funds']);
        Assert::same('DECISION_REQUIRED', $second['state']);
        Assert::notSame($first['snapshot_hash'], $second['snapshot_hash']);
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
        $invoices = new InvoiceReadRepository();
        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());

        return new EnrollmentCancellationPreviewService(
            $db,
            new EnrollmentCancellationCaseRepository(new UuidGenerator()),
            new EnrollmentCancellationSnapshotService(
                $db,
                $invoices,
                $funds
            ),
            new EnrollmentCancellationDecisionValidator()
        );
    }

    private function insertConfirmedPayment(
        \PDO $db,
        string $uuidFactura,
        string $amount
    ): void {
        $uuidPayment = '10000000-0000-4000-8000-000000000042';

        $db->prepare(
            'INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT,
                METODE, SOURCE_CHANNEL, IMPORT, DATA_MOVIMENT,
                PAYLOAD_HASH, ESTAT
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuidPayment,
            'TEST-UC072-LATE-PAYMENT',
            'CHARGE',
            'TRANSFERENCIA',
            'TEST',
            $amount,
            '2026-10-05 00:10:00',
            str_repeat('4', 64),
            'CONFIRMED',
        ]);

        $db->prepare(
            'INSERT INTO payment_allocation (
                UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             ) VALUES (?, ?, ?, ?)'
        )->execute([
            $uuidPayment,
            $uuidFactura,
            $amount,
            'INVOICE_PAYMENT',
        ]);
    }

    private function insertRectificativeInvoice(
        \PDO $db,
        int $idInsc,
        string $originalUuid
    ): void {
        $uuid = '20000000-0000-4000-8000-000000000042';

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
            'TEST-UC072-RECT',
            'R',
            2026,
            43,
            'R2026/000043',
            'R1',
            '2026-10-05 00:20:00',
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
            'Rectificativa de baixa',
            '100.00',
            '100.00',
            '100.00',
            '100.00',
            'RECTIFICATIVA',
            42,
        ]);
        $lineId = (int) $db->lastInsertId();

        // Simulate the final read-model strategy where the rectificative
        // inherits enrollment visibility from the original invoice.
        $db->prepare(
            'INSERT INTO fact_rels (
                UUID_FACTURA, SOURCE_TYPE, SOURCE_ID,
                RELATION_TYPE, ID_FACTURA_LINIA
             ) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            'INSCRIPCIO',
            $idInsc,
            'INHERITED_ORIGIN',
            $lineId,
        ]);

        $db->prepare(
            'INSERT INTO factura_rectificacio (
                UUID_FACTURA_RECTIFICATIVA,
                UUID_FACTURA_RECTIFICADA,
                MOTIU,
                MODE_RECTIFICACIO
             ) VALUES (?, ?, ?, ?)'
        )->execute([
            $uuid,
            $originalUuid,
            'BAIXA',
            'DIFERENCIES',
        ]);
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
