<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\RedsysCourseSettlementHandler;
use Prisma\Sif\Service\RedsysIntentHandler;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CourseInvoiceIssuerStubForSettlement implements RedsysIntentHandler
{
    public function __construct(private InvoiceService $invoices)
    {
    }

    public function sourceType(): string
    {
        return 'CURS';
    }

    public function issueFromIntentSnapshot(\PDO $db, string $dsOrder, array $snapshot): array
    {
        $amount = (string) $snapshot['payment']['amount'];
        $idInsc = (int) $snapshot['inscription']['ID'];
        $idpag = (int) $snapshot['payment']['idpag'];

        return $this->invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'REDSYS|CURS|IDPAG:' . $idpag . '|ORDER:' . $dsOrder,
            'totals' => ['import_base' => $amount, 'taxable_base' => $amount, 'total' => $amount],
            'lines' => [[
                'unit_price' => $amount, 'base' => $amount, 'import_base' => $amount,
                'taxable_base' => $amount, 'total' => $amount,
                'source_id' => $idInsc,
            ]],
            'relations' => [[
                'source_type' => 'INSCRIPCIO', 'source_id' => $idInsc,
                'idpag' => $idpag, 'ds_order' => $dsOrder,
            ]],
            'payment' => [
                'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $dsOrder,
                'movement_type' => 'CHARGE', 'method' => 'REDSYS',
                'source_channel' => 'REDSYS', 'amount' => $amount,
                'movement_date' => '2026-10-11 10:00:00',
                'provider_ref' => $dsOrder, 'ds_order' => $dsOrder, 'idpag' => $idpag,
            ],
        ]));
    }
}

final class RedsysCourseSettlementHandlerTest
{
    public function testExistingInvoiceCollectsTwoFractionsWithoutDuplicateFiscalInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoices = $this->invoiceService($db);
        $invoice = $invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'COURSE|PREISSUED|410',
            'lines' => [['source_id' => 410]],
            'relations' => [['source_id' => 410, 'idpag' => 700]],
        ]));

        $handler = $this->handler($db, $invoices);
        $this->notify($db, 'SETTLE5000001', '50.00');
        $first = $handler->issueFromIntentSnapshot($db, 'SETTLE5000001', $this->snapshot('50.00', '0.00'));
        Assert::same($invoice['uuid_factura'], $first['uuid_factura']);
        Assert::same('INVOICE_COLLECTION', $first['fiscal_payment_type']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());

        $this->notify($db, 'SETTLE7000002', '70.00', '50.00');
        $second = $handler->issueFromIntentSnapshot($db, 'SETTLE7000002', $this->snapshot('70.00', '50.00'));
        Assert::same($invoice['uuid_factura'], $second['uuid_factura']);
        Assert::same('INVOICE_COLLECTION', $second['fiscal_payment_type']);
        Assert::notSame($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same('PAID', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());

        $replay = $handler->issueFromIntentSnapshot($db, 'SETTLE5000001', $this->snapshot('50.00', '0.00'));
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($first['uuid_payment'], $replay['uuid_payment']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM course_payment_fiscal_link')->fetchColumn());
    }

    public function testPreissuedDiscountedInvoiceWithTwoLinesCollectsFractionsWithoutNewInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoices = $this->invoiceService($db);
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'COURSE|PREISSUED|DISCOUNT|410',
            'totals' => [
                'import_base' => '150.00',
                'discount' => '30.00',
                'taxable_base' => '120.00',
                'total' => '120.00',
            ],
            'relations' => [['source_id' => 410, 'idpag' => 700]],
        ]);
        $positive = $payload['lines'][0];
        $positive['source_id'] = 410;
        $positive['unit_price'] = '150.00';
        $positive['base'] = '150.00';
        $positive['import_base'] = '150.00';
        $positive['taxable_base'] = '150.00';
        $positive['total'] = '150.00';
        $payload['lines'] = [
            $positive,
            [
                'concept' => 'Descompte Alumne PrisMa',
                'detail' => 'Descompte: ALUMNE_PRISMA',
                'quantity' => '1.00',
                'unit_price' => '-30.00',
                'base' => '0.00',
                'import_base' => '0.00',
                'discount_amount' => '30.00',
                'taxable_base' => '-30.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '-30.00',
            ],
        ];
        $issued = $invoices->issueInvoice($payload);
        $handler = $this->handler($db, $invoices);

        $this->notify($db, 'DISCOUNT50001', '50.00');
        $first = $handler->issueFromIntentSnapshot(
            $db, 'DISCOUNT50001', $this->snapshot('50.00', '0.00')
        );
        Assert::same('INVOICE_COLLECTION', $first['fiscal_payment_type']);
        Assert::same($issued['uuid_factura'], $first['uuid_factura']);

        $this->notify($db, 'DISCOUNT70002', '70.00', '50.00');
        $second = $handler->issueFromIntentSnapshot(
            $db, 'DISCOUNT70002', $this->snapshot('70.00', '50.00')
        );
        Assert::same('INVOICE_COLLECTION', $second['fiscal_payment_type']);
        Assert::same($issued['uuid_factura'], $second['uuid_factura']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same('PAID', (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
    }

    public function testBeforeInvoiceEachAdvanceKeepsItsOwnReceiptAndFiscalLink(): void
    {
        $db = TestDatabase::fresh();
        $handler = $this->handler($db);

        $this->notify($db, 'ADVANCE000001', '50.00');
        $first = $handler->issueFromIntentSnapshot($db, 'ADVANCE000001', $this->snapshot('50.00', '0.00'));
        Assert::same('ADVANCE', $first['fiscal_payment_type']);

        $this->notify($db, 'ADVANCE000002', '70.00', '50.00');
        $second = $handler->issueFromIntentSnapshot($db, 'ADVANCE000002', $this->snapshot('70.00', '50.00'));
        Assert::same('ADVANCE', $second['fiscal_payment_type']);
        Assert::notSame($first['uuid_factura'], $second['uuid_factura']);
        Assert::notSame($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same(2, (int) $db->query("SELECT COUNT(*) FROM course_payment_fiscal_link WHERE FISCAL_TYPE='ADVANCE'")->fetchColumn());

        $again = $handler->issueFromIntentSnapshot($db, 'ADVANCE000002', $this->snapshot('70.00', '50.00'));
        Assert::same(true, $again['idempotency_reused']);
        Assert::same($second['uuid_payment'], $again['uuid_payment']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testPaymentDuringCourseBeforeCompletionIsAdvance(): void
    {
        $db = TestDatabase::fresh();
        $handler = $this->handler($db);
        // Provider receipt: 10 October 2026; course: 1 October to 1 November.
        $this->notify($db, 'MIDCOURSE00001', '50.00', '0.00', '2026-10-01');
        $result = $handler->issueFromIntentSnapshot(
            $db, 'MIDCOURSE00001', $this->snapshot('50.00', '0.00', '2026-10-01')
        );
        Assert::same('ADVANCE', $result['fiscal_payment_type']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testPostStartFractionsRemainSeparateInstallmentInvoices(): void
    {
        $db = TestDatabase::fresh();
        $handler = $this->handler($db);

        $this->notify($db, 'LATEPAY000001', '50.00', '0.00', '2026-01-01');
        $first = $handler->issueFromIntentSnapshot(
            $db, 'LATEPAY000001', $this->snapshot('50.00', '0.00', '2026-01-01')
        );
        Assert::same('INSTALLMENT_INVOICE', $first['fiscal_payment_type']);

        $this->notify($db, 'LATEPAY000002', '70.00', '50.00', '2026-01-01');
        $second = $handler->issueFromIntentSnapshot(
            $db, 'LATEPAY000002', $this->snapshot('70.00', '50.00', '2026-01-01')
        );
        Assert::same('INSTALLMENT_INVOICE', $second['fiscal_payment_type']);
        Assert::notSame($first['uuid_factura'], $second['uuid_factura']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same(
            2,
            (int) $db->query(
                "SELECT COUNT(*) FROM course_payment_fiscal_link
                 WHERE FISCAL_TYPE = 'INSTALLMENT_INVOICE'"
            )->fetchColumn()
        );
    }

    public function testRejectsInvalidNotificationWithoutCreatingEconomicRecord(): void
    {
        $db = TestDatabase::fresh();
        $handler = $this->handler($db);
        $this->notify($db, 'WRONGAMOUNT001', '60.00');

        Assert::throws(SifException::class, function () use ($handler, $db): void {
            $handler->issueFromIntentSnapshot($db, 'WRONGAMOUNT001', $this->snapshot('50.00', '0.00'));
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testRejectsOverpaymentAndRequiresReconciliationOfUnknownLegacyReceipts(): void
    {
        $db = TestDatabase::fresh();
        $handler = $this->handler($db);
        $this->notify($db, 'OVERPAY000001', '50.00', '110.00');

        Assert::throws(SifException::class, function () use ($handler, $db): void {
            $handler->issueFromIntentSnapshot($db, 'OVERPAY000001', $this->snapshot('50.00', '110.00'));
        }, 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    private function invoiceService(\PDO $db): InvoiceService
    {
        return new InvoiceService(
            new TransactionRunner($db),
            new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
        );
    }

    private function handler(\PDO $db, ?InvoiceService $invoices = null): RedsysCourseSettlementHandler
    {
        $invoices ??= $this->invoiceService($db);
        return new RedsysCourseSettlementHandler(
            new CourseInvoiceIssuerStubForSettlement($invoices),
            new PaymentService(
                new TransactionRunner($db), new PaymentPayloadValidator(),
                new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
            ),
            new CourseEnrollmentFundAllocationService(
                new EnrollmentFundMovementRepository(new UuidGenerator())
            ),
            new RedsysNotificationRepository()
        );
    }

    private function notify(\PDO $db, string $dsOrder, string $amount, string $paidBefore='0.00', string $start='2027-01-01'): void
    {
        $stmt = $db->prepare(
            'INSERT INTO redsys_payment_intent (
                UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                EXPECTED_AMOUNT, CURRENCY, TERMINAL, SNAPSHOT_JSON, STATUS
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (new UuidGenerator())->generate(), $dsOrder, 700, 'CURS', '410',
            $amount, 'EUR', '1', json_encode($this->snapshot($amount, $paidBefore, $start)), 'PENDING',
        ]);
        $parameters=base64_encode(json_encode(['Ds_Order'=>$dsOrder,'Ds_Date'=>'10%2F10%2F2026','Ds_Hour'=>'14%3A30']));
        (new RedsysNotificationRepository())->recordReceived(
            $db, $dsOrder, 700, $amount, '0000', true,
            ['redsys'=>['merchant_parameters'=>$parameters],'payload_hash'=>hash('sha256',$parameters)], 'VALIDATED'
        );
    }

    private function snapshot(
        string $amount, string $paidBefore, string $courseStart = '2027-01-01'
    ): array {
        return [
            'inscription' => ['ID' => 410, 'A_PAGAR' => '120.00'],
            'course' => [
                'DATAI' => $courseStart,
                'DATAF' => (new \DateTimeImmutable($courseStart))->modify('+1 month')->format('Y-m-d'),
            ],
            'payment' => [
                'idpag' => 700, 'amount' => $amount,
                'contract_total' => '120.00', 'paid_before' => $paidBefore,
            ],
        ];
    }
}

