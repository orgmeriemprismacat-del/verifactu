<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Service\EnrollmentCancellationPreviewService;
use Prisma\Sif\Service\EnrollmentCancellationSnapshotService;
use Prisma\Sif\Service\GroupEnrollmentFundAllocationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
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

    public function testSharedGroupInvoiceUsesCanonicalEnrollmentLedgerWhenInvoiceScoped(): void
    {
        $db = TestDatabase::fresh();
        [$invoice, $funds] = $this->insertPaidGroupInvoiceWithFunds($db);

        $result = $this->service($db)->preview(
            'CANCEL-GROUP-LEDGER-1',
            751,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );

        Assert::same(1, $result['snapshot']['invoice_count']);
        Assert::same(true, $result['snapshot']['fiscal_roots'][0]['is_group_invoice']);
        Assert::same(950, $result['snapshot']['fiscal_roots'][0]['group_idpag']);
        Assert::same('120.00', $result['snapshot']['available_funds']);
        Assert::same('ENROLLMENT_FUND_LEDGER', $result['snapshot']['fund_source']);
        Assert::same(false, $result['snapshot']['fund_attribution_review_required']);
        Assert::same(null, $result['snapshot']['fund_attribution_review_reason']);
        Assert::same(true, in_array(
            'RETURN',
            $result['capabilities']['economic_actions'],
            true
        ));
    }

    public function testSharedGroupInvoiceKeepsCanonicalAttributionAfterScopedTransfer(): void
    {
        $db = TestDatabase::fresh();
        [$invoice, $funds] = $this->insertPaidGroupInvoiceWithFunds($db);

        $funds->insertOrReuseInternalTransfer(
            $db,
            [
                'idempotency_key' => 'TEST|GROUP|SCOPED|TRANSFER',
                'order' => 1,
                'id_insc_origin' => 751,
                'id_insc_destination' => 999,
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '20.00',
                'currency' => 'EUR',
                'correlation_id' => 'TEST-GROUP-SCOPED',
                'notes' => 'Invoice-scoped cancellation compensation',
            ]
        );

        $result = $this->service($db)->preview(
            'CANCEL-GROUP-LEDGER-SCOPED-1',
            751,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );

        Assert::same('100.00', $result['snapshot']['available_funds']);
        Assert::same('ENROLLMENT_FUND_LEDGER', $result['snapshot']['fund_source']);
        Assert::same(false, $result['snapshot']['fund_attribution_review_required']);
        Assert::same(null, $result['snapshot']['fund_attribution_review_reason']);
        Assert::same(true, in_array(
            'RETURN',
            $result['capabilities']['economic_actions'],
            true
        ));
    }

    public function testSharedGroupInvoiceStaysInReviewWhenTransferLacksInvoiceProvenance(): void
    {
        $db = TestDatabase::fresh();
        [$invoice, $funds] = $this->insertPaidGroupInvoiceWithFunds($db);

        $funds->insertOrReuseInternalTransfer(
            $db,
            [
                'idempotency_key' => 'TEST|GROUP|AMBIGUOUS|TRANSFER',
                'order' => 1,
                'id_insc_origin' => 751,
                'id_insc_destination' => 999,
                'amount' => '20.00',
                'currency' => 'EUR',
                'correlation_id' => 'TEST-GROUP-AMBIGUOUS',
                'notes' => 'Legacy transfer without invoice provenance',
            ]
        );

        $result = $this->service($db)->preview(
            'CANCEL-GROUP-LEDGER-AMBIGUOUS-1',
            751,
            'ADMIN_CANCELLATION',
            'operator-1',
            ['GESTIO']
        );

        Assert::same('100.00', $result['snapshot']['available_funds']);
        Assert::same(
            'ENROLLMENT_FUND_LEDGER_REVIEW_REQUIRED',
            $result['snapshot']['fund_source']
        );
        Assert::same(true, $result['snapshot']['fund_attribution_review_required']);
        Assert::same(
            'INTERNAL_TRANSFER_WITHOUT_PROVEN_INVOICE_SCOPE',
            $result['snapshot']['fund_attribution_review_reason']
        );
        Assert::same(
            ['PENDING'],
            $result['capabilities']['economic_actions']
        );
    }

    private function insertPaidGroupInvoiceWithFunds(\PDO $db): array
    {
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|UC016B|CANONICAL|GROUP',
                'billing' => [
                    'name' => 'Responsable Grup',
                    'nif' => '44444444G',
                    'email' => 'responsable@example.test',
                ],
                'totals' => [
                    'import_base' => '200.00',
                    'discount' => '0.00',
                    'taxable_base' => '200.00',
                    'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '200.00',
                ],
                'lines' => [
                    $this->groupLine(751, 'Anna', '120.00'),
                    $this->groupLine(752, 'Biel', '80.00'),
                ],
                'relations' => [
                    [
                        'source_type' => 'GRUP',
                        'source_id' => 950,
                        'idpag' => 950,
                        'ds_order' => 'ORDER-CANONICAL-GROUP',
                        'visible_alumne' => 0,
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 751,
                        'idpag' => 950,
                        'ds_order' => 'ORDER-CANONICAL-GROUP',
                        'visible_alumne' => 0,
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 752,
                        'idpag' => 950,
                        'ds_order' => 'ORDER-CANONICAL-GROUP',
                        'visible_alumne' => 0,
                    ],
                ],
                'payment' => [
                    'idempotency_key' => 'PAYMENT|TEST|UC016B|CANONICAL|GROUP',
                    'movement_type' => 'CHARGE',
                    'method' => 'REDSYS',
                    'source_channel' => 'REDSYS',
                    'amount' => '200.00',
                    'movement_date' => '2030-10-01 10:00:00',
                    'ds_order' => 'ORDER-CANONICAL-GROUP',
                    'idpag' => 950,
                ],
            ])
        );

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        (new GroupEnrollmentFundAllocationService($funds))->allocate(
            $db,
            'ORDER-CANONICAL-GROUP',
            [
                'payment' => [
                    'idpag' => 950,
                    'amount' => '200.00',
                ],
                'items' => [
                    ['inscription' => ['ID' => 751, 'TOTAL' => '120.00']],
                    ['inscription' => ['ID' => 752, 'TOTAL' => '80.00']],
                ],
            ],
            $invoice
        );

        return [$invoice, $funds];
    }

    private function groupLine(int $id, string $name, string $amount): array
    {
        return [
            'concept' => 'Curs grup - ' . $name,
            'quantity' => '1.00',
            'unit_price' => $amount,
            'base' => $amount,
            'import_base' => $amount,
            'discount_amount' => '0.00',
            'taxable_base' => $amount,
            'iva_regim' => 'EXEMPT',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $amount,
            'source_type' => 'INSCRIPCIO',
            'source_id' => $id,
        ];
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
