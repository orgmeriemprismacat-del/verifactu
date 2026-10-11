<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialCourseInvoiceCoverageRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Requires real isolated MySQL sif_test*, never sif_dev or production.
 * Proves atomic invoice + receipt + immutable 1:N source coverage.
 */
final class CommercialCourseInstallmentInvoiceCoverageTest
{
    private const OP = '33333333-3333-4333-8333-333333333333';

    public function testTwoCourseReceiptsIssueTwoInvoicesAndRetryDoesNotMintThird(): void
    {
        $db = TestDatabase::fresh();
        $this->operation($db);
        $issuer = $this->issuer($db);
        $this->verifiedReceipt($db, 'COURSE-PART-001', '50.00');
        $this->verifiedReceipt($db, 'COURSE-PART-002', '40.00');

        $first = $this->payload('50.00', 'COURSE-PART-001');
        $second = $this->payload('40.00', 'COURSE-PART-002');

        $one = $issuer->issueCourseInstallmentInvoice($first);
        $two = $issuer->issueCourseInstallmentInvoice($second);
        $replayed = $issuer->issueCourseInstallmentInvoice($second);

        Assert::same(false, $one['idempotency_reused']);
        Assert::same(false, $two['idempotency_reused']);
        Assert::same(true, $replayed['idempotency_reused']);
        Assert::same($two['uuid_factura'], $replayed['uuid_factura']);
        Assert::same(false, $one['uuid_factura'] === $two['uuid_factura']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_course_invoice_coverage')->fetchColumn());
        Assert::same('90.00', (string) $db->query(
            'SELECT SUM(COVERED_AMOUNT) FROM commercial_course_invoice_coverage'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM fact_rels WHERE SOURCE_TYPE = "INSCRIPCIO" AND SOURCE_ID = 10'
        )->fetchColumn());
        Assert::same($one['uuid_factura'], (string) $db->query(
            'SELECT UUID_FACTURA FROM commercial_operation WHERE UUID_OPERATION = "' . self::OP . '"'
        )->fetchColumn());
    }

    public function testCourseInstallmentWithGrossAndSeparateNegativeDiscountLineIsValid(): void
    {
        $db = TestDatabase::fresh();
        $this->operation($db);
        $db->exec(
            "UPDATE commercial_operation
             SET GROSS_AMOUNT = '150.00', DISCOUNT_AMOUNT = '60.00'
             WHERE UUID_OPERATION = '" . self::OP . "'"
        );
        $issuer = $this->issuer($db);
        $receipt = 'COURSE-DISC-050';
        $this->verifiedReceipt($db, $receipt, '50.00');
        $payload = $this->payload('50.00', $receipt);
        $payload['totals']['import_base'] = '83.33';
        $payload['totals']['discount'] = '33.33';
        $payload['totals']['taxable_base'] = '50.00';
        $product = $payload['lines'][0];
        $product['unit_price'] = '83.33';
        $product['base'] = '83.33';
        $product['import_base'] = '83.33';
        $product['taxable_base'] = '83.33';
        $product['total'] = '83.33';
        $product['discount_amount'] = '0.00';
        $payload['lines'] = [
            $product,
            [
                'concept' => 'Descompte Alumne PrisMa',
                'detail' => 'Descompte: ALUMNE_PRISMA',
                'quantity' => '1.00',
                'unit_price' => '-33.33',
                'base' => '0.00',
                'import_base' => '0.00',
                'discount_amount' => '33.33',
                'taxable_base' => '-33.33',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '-33.33',
            ],
        ];

        $result = $issuer->issueCourseInstallmentInvoice($payload);
        Assert::same(true, $result['ok']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same('50.00', (string) $db->query(
            'SELECT SUM(COVERED_AMOUNT) FROM commercial_course_invoice_coverage'
        )->fetchColumn());
        Assert::same('50.00', (string) $db->query(
            'SELECT SUM(IMPORT) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testExcessThirdReceiptIsBlockedBeforeFiscalNumbering(): void
    {
        $db = TestDatabase::fresh();
        $this->operation($db);
        $issuer = $this->issuer($db);
        $this->verifiedReceipt($db, 'COURSE-TEST-A', '50.00');
        $this->verifiedReceipt($db, 'COURSE-TEST-B', '40.00');
        $this->verifiedReceipt($db, 'COURSE-TEST-C', '0.01');
        $issuer->issueCourseInstallmentInvoice($this->payload('50.00', 'COURSE-TEST-A'));
        $issuer->issueCourseInstallmentInvoice($this->payload('40.00', 'COURSE-TEST-B'));

        Assert::throws(SifException::class, fn () => $issuer->issueCourseInstallmentInvoice(
            $this->payload('0.01', 'COURSE-TEST-C')
        ), 409);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE = "A" AND ANY_FACT = 2026')->fetchColumn());
    }

    public function testLegacyInvoiceBeforePaymentMustBeReconciledBeforeAnyNewFraction(): void
    {
        $db = TestDatabase::fresh();
        $this->operation($db);
        $issuer = $this->issuer($db);

        $legacy = Fixtures::invoicePayload([
            'idempotency_key' => 'MANUAL|COURSE-10|EXISTING',
            'source_channel' => 'INTRANET',
        ]);
        // Intentionally no UUID_OPERATION: simulate a prior manual invoice.
        $issuer->issueInvoice($legacy);
        $this->verifiedReceipt($db, 'COURSE-TEST-NEW', '50.00');

        Assert::throws(SifException::class, fn () => $issuer->issueCourseInstallmentInvoice(
            $this->payload('50.00', 'COURSE-TEST-NEW')
        ), 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_course_invoice_coverage')->fetchColumn());
    }

    public function testCoursePartialPathRejectsInvoiceWithoutRealPayment(): void
    {
        $db = TestDatabase::fresh();
        $this->operation($db);
        $issuer = $this->issuer($db);
        $payload = $this->payload('50.00', 'COURSE-MISSING-RECEIPT');
        unset($payload['payment']);
        Assert::throws(SifException::class, fn () => $issuer->issueCourseInstallmentInvoice($payload), 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    private function verifiedReceipt(\PDO $db, string $dsOrder, string $amount): void
    {
        $db->prepare(
            'INSERT INTO redsys_notifications (
                DS_ORDER, IDPAG, IMPORT, RESPONSE_CODE, STATUS,
                SIGNATURE_VALID, PAYLOAD_HASH
             ) VALUES (?, 123, ?, ?, ?, 1, ?)'
        )->execute([$dsOrder, $amount, '0000', 'VALIDATED', hash('sha256', $dsOrder . '|' . $amount)]);
    }

    private function operation(\PDO $db): void
    {
        $stmt = $db->prepare(
            'INSERT INTO commercial_operation (
                UUID_OPERATION, IDEMPOTENCY_KEY, OPERATION_TYPE, SOURCE_CHANNEL,
                SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE, PRODUCT_EDITION,
                CLASSIFICATION, CLASSIFICATION_REASON, STATUS, CURRENCY,
                GROSS_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                PRICE_SNAPSHOT_JSON, CAPACITY_SNAPSHOT_JSON, TAX_SNAPSHOT_JSON,
                EXPIRES_AT, CREATED_BY
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)'
        );
        $stmt->execute([
            self::OP, 'COURSE|ENROLLMENT|10', 'ENROLLMENT', 'REDSYS',
            'CURS', '10', 'COURSE', 'DEMO', '2026',
            'COURSE_PAYMENT', 'TEST', 'CONFIRMED', 'EUR',
            '90.00', '0.00', '90.00', '{}', '{}', 'test-runner',
        ]);
    }

    private function issuer(\PDO $db): InvoiceService
    {
        return new InvoiceService(
            new TransactionRunner($db),
            new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()),
            null,
            new InvoiceBeforePaymentCoverageRepository(),
            new OperationalEventRepository(new UuidGenerator()),
            null,
            null,
            null,
            null,
            new CommercialCourseInvoiceCoverageRepository()
        );
    }

    private function payload(string $amount, string $receipt): array
    {
        return Fixtures::invoicePayload([
            'idempotency_key' => 'COURSE|ISSUE|' . $receipt,
            'source_channel' => 'REDSYS',
            'uuid_operation' => self::OP,
            'totals' => [
                'import_base' => $amount,
                'taxable_base' => $amount,
                'total' => $amount,
            ],
            'lines' => [[
                'unit_price' => $amount,
                'base' => $amount,
                'import_base' => $amount,
                'taxable_base' => $amount,
                'total' => $amount,
            ]],
            'relations' => [[
                'idpag' => 123,
                'ds_order' => $receipt,
            ]],
            'payment' => [
                'idempotency_key' => 'PAYMENT|ISSUE|' . $receipt,
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => $amount,
                'movement_date' => '2026-10-11 12:00:00',
                'ds_order' => $receipt,
                'idpag' => 123,
            ],
        ]);
    }
}

