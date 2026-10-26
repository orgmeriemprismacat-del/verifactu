<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\BankReceiptPaymentService;
use Prisma\Sif\Service\ClaimPaymentPayloadBuilder;
use Prisma\Sif\Service\ClaimPaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class BankReceiptPaymentServiceTest
{
    public function testRegistersOneBankReceiptAcrossTwoInvoices(): void
    {
        $db = TestDatabase::fresh();
        [$invoiceA, $invoiceB] = $this->twoInvoices($db);
        $service = $this->service($db);

        $result = $service->register($db, [
            'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => 'BANK-MULTI-001',
            'amount' => '120.00',
            'movement_date' => '2026-10-08 10:00:00',
            'bank' => 'Banc Prova',
            'created_by' => 'gestio-test',
            'allocations' => [
                [
                    'uuid_factura' => $invoiceA['uuid_factura'],
                    'amount' => '70.00',
                ],
                [
                    'num_visible' => $invoiceB['num_visible'],
                    'amount' => '50.00',
                ],
            ],
        ]);

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::same(2, $result['allocation_count']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM payment_allocation'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_external_receipt_claim'
        )->fetchColumn());

        $allocations = $db->query(
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT
             FROM payment_allocation
             ORDER BY IMPORT_ASSIGNAT DESC'
        )->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same($invoiceA['uuid_factura'], $allocations[0]['UUID_FACTURA']);
        Assert::same('70.00', (string) $allocations[0]['IMPORT_ASSIGNAT']);
        Assert::same($invoiceB['uuid_factura'], $allocations[1]['UUID_FACTURA']);
        Assert::same('50.00', (string) $allocations[1]['IMPORT_ASSIGNAT']);

        Assert::same('PARTIAL', (string) $db->query(
            'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = '
            . $db->quote($invoiceA['uuid_factura'])
        )->fetchColumn());
        Assert::same('PARTIAL', (string) $db->query(
            'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = '
            . $db->quote($invoiceB['uuid_factura'])
        )->fetchColumn());
    }

    public function testExactRetryReusesSameBankReceiptPayment(): void
    {
        $db = TestDatabase::fresh();
        [$invoiceA, $invoiceB] = $this->twoInvoices($db);
        $service = $this->service($db);
        $input = [
            'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => 'BANK-MULTI-RETRY',
            'amount' => '120.00',
            'movement_date' => '2026-10-08 10:05:00',
            'created_by' => 'gestio-test',
            'allocations' => [
                ['uuid_factura' => $invoiceA['uuid_factura'], 'amount' => '70.00'],
                ['uuid_factura' => $invoiceB['uuid_factura'], 'amount' => '50.00'],
            ],
        ];

        $first = $service->register($db, $input);
        $second = $service->register($db, $input);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM payment_allocation'
        )->fetchColumn());
    }

    public function testSameReceiptWithDifferentDistributionConflicts(): void
    {
        $db = TestDatabase::fresh();
        [$invoiceA, $invoiceB] = $this->twoInvoices($db);
        $service = $this->service($db);

        $service->register($db, [
            'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => 'BANK-MULTI-CONFLICT',
            'amount' => '120.00',
            'movement_date' => '2026-10-08 10:10:00',
            'created_by' => 'gestio-test',
            'allocations' => [
                ['uuid_factura' => $invoiceA['uuid_factura'], 'amount' => '70.00'],
                ['uuid_factura' => $invoiceB['uuid_factura'], 'amount' => '50.00'],
            ],
        ]);

        Assert::throws(SifException::class, function () use ($db, $invoiceA, $invoiceB, $service): void {
            $service->register($db, [
                'external_receipt_type' => 'BANK_REFERENCE',
                'external_receipt_id' => 'BANK-MULTI-CONFLICT',
                'amount' => '120.00',
                'movement_date' => '2026-10-08 10:10:00',
                'created_by' => 'gestio-test',
                'allocations' => [
                    ['uuid_factura' => $invoiceA['uuid_factura'], 'amount' => '60.00'],
                    ['uuid_factura' => $invoiceB['uuid_factura'], 'amount' => '60.00'],
                ],
            ]);
        }, 409);

        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM payment_allocation'
        )->fetchColumn());
    }

    public function testClaimChannelReconcilesSameBankReceiptInsteadOfDuplicatingCharge(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC105|CLAIM_CROSS_CHANNEL|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );

        $bank = $this->service($db)->register($db, [
            'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => 'BANK-CROSS-CLAIM',
            'amount' => '40.00',
            'movement_date' => '2026-10-08 10:15:00',
            'created_by' => 'gestio-bank', 'bank' => 'Banc Prova',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '40.00',
            ]],
        ]);

        $claimService = new ClaimPaymentService(
            new ManualPaymentInvoiceRepository(),
            new ClaimPaymentPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db)
        );
        $claim = $claimService->registerByUuid($db, $invoice['uuid_factura'], [
            'amount' => '40.00',
            'movement_date' => '2026-10-08 10:15:00',
            'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => 'BANK-CROSS-CLAIM',
            'created_by' => 'gestio-claim', 'bank' => 'Banc Prova',
        ]);

        Assert::same($bank['uuid_payment'], $claim['uuid_payment']);
        Assert::same(true, $claim['idempotency_reused']);
        Assert::same(true, $claim['reconciled_existing']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testProviderRefIsGloballyClaimedAcrossDifferentIdempotencyKeys(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC105|PROVIDER|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);

        $first = $service->registerPayment([
            'idempotency_key' => 'CHANNEL_A|PROVIDER:ABC',
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'amount' => '30.00',
            'movement_date' => '2026-10-08 10:20:00',
            'provider_ref' => 'PROVIDER-ABC',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '30.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);
        $second = $service->registerPayment([
            'idempotency_key' => 'CHANNEL_B|PROVIDER:ABC',
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'amount' => '30.00',
            'movement_date' => '2026-10-08 10:20:00',
            'provider_ref' => 'PROVIDER-ABC',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '30.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);

        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(true, $second['reconciled_existing']);
        // The same provider receipt cannot acquire a different allocation meaning.
        Assert::throws(SifException::class, fn () => $service->registerPayment([
            'idempotency_key' => 'CHANNEL_C|PROVIDER:ABC',
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'amount' => '30.00',
            'movement_date' => '2026-10-08 10:20:00',
            'provider_ref' => 'PROVIDER-ABC',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '30.00',
                'allocation_type' => 'CLAIM_PAYMENT',
            ]],
        ]), 409);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same('PROVIDER_REF', (string) $db->query(
            'SELECT RECEIPT_TYPE FROM payment_external_receipt_claim'
        )->fetchColumn());
    }

    public function testHistoricalBankRefClaimAliasStillProtectsSameReceipt(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC105|LEGACY_BANK_REF|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
        $service = RegisterPaymentTest::paymentServiceFor($db);

        $first = $service->registerPayment([
            'idempotency_key' => 'LEGACY|BANK_REF|FIRST',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA', 'bank' => 'Banc Prova',
            'source_channel' => 'INTRANET',
            'amount' => '25.00',
            'movement_date' => '2026-10-08 10:22:00',
            'reference' => 'LEGACY-REF-001',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '25.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);

        $db->prepare(
            "UPDATE payment_external_receipt_claim
             SET RECEIPT_KEY = ?, RECEIPT_TYPE = ?
             WHERE UUID_PAYMENT = ?"
        )->execute([
            'BANK_REF|LEGACY-REF-001',
            'BANK_REF',
            $first['uuid_payment'],
        ]);

        $second = $service->registerPayment([
            'idempotency_key' => 'NEW|BANK_REFERENCE|SECOND',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA', 'bank' => 'Banc Prova',
            'source_channel' => 'INTRANET',
            'amount' => '25.00',
            'movement_date' => '2026-10-08 10:22:00',
            'reference' => 'LEGACY-REF-001',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '25.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);

        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(true, $second['reconciled_existing']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testRejectsAllocationSumDifferentFromBankReceiptAmount(): void
    {
        $db = TestDatabase::fresh();
        [$invoiceA, $invoiceB] = $this->twoInvoices($db);

        Assert::throws(SifException::class, function () use ($db, $invoiceA, $invoiceB): void {
            $this->service($db)->register($db, [
                'external_receipt_type' => 'BANK_REFERENCE',
                'external_receipt_id' => 'BANK-BAD-SUM',
                'amount' => '120.00',
                'movement_date' => '2026-10-08 10:25:00',
                'created_by' => 'gestio-test',
                'allocations' => [
                    ['uuid_factura' => $invoiceA['uuid_factura'], 'amount' => '60.00'],
                    ['uuid_factura' => $invoiceB['uuid_factura'], 'amount' => '50.00'],
                ],
            ]);
        }, 422);

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_external_receipt_claim'
        )->fetchColumn());
    }

    public function testRejectsExternalReceiptIdsBeyondGlobalClaimSchemaLimit(): void
    {
        $db = TestDatabase::fresh();
        [$invoice] = $this->twoInvoices($db);
        $service = $this->service($db);

        foreach (['BANK_REFERENCE', 'PROVIDER_REF'] as $type) {
            Assert::throws(SifException::class, function () use ($db, $invoice, $service, $type): void {
                $service->register($db, [
                    'external_receipt_type' => $type,
                    'external_receipt_id' => str_repeat('X', 121),
                    'amount' => '20.00',
                    'movement_date' => '2026-10-08 10:30:00',
                    'created_by' => 'gestio-test',
                    'allocations' => [
                        ['uuid_factura' => $invoice['uuid_factura'], 'amount' => '20.00'],
                    ],
                ]);
            }, 422);
        }

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_external_receipt_claim'
        )->fetchColumn());
    }

    public function testAcceptsExternalReceiptAtGlobalClaimSchemaBoundary(): void
    {
        $db = TestDatabase::fresh();
        [$invoice] = $this->twoInvoices($db);

        $result = $this->service($db)->register($db, [
            'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => str_repeat('B', 120),
            'amount' => '20.00',
            'movement_date' => '2026-10-08 10:35:00',
            'created_by' => 'gestio-test',
            'allocations' => [
                ['uuid_factura' => $invoice['uuid_factura'], 'amount' => '20.00'],
            ],
        ]);

        Assert::same(true, $result['ok']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(120, mb_strlen((string) $db->query(
            'SELECT RECEIPT_VALUE FROM payment_external_receipt_claim'
        )->fetchColumn(), 'UTF-8'));
    }

    private function service(\PDO $db): BankReceiptPaymentService
    {
        return new BankReceiptPaymentService(
            new ManualPaymentInvoiceRepository(),
            RegisterPaymentTest::paymentServiceFor($db)
        );
    }

    private function twoInvoices(\PDO $db): array
    {
        $invoiceService = IssueInvoiceTest::serviceFor($db);

        return [
            $invoiceService->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'UC105|MULTI|A',
                'emesa_abans_cobrament' => 1,
            ])),
            $invoiceService->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'UC105|MULTI|B',
                'emesa_abans_cobrament' => 1,
            ])),
        ];
    }
}
