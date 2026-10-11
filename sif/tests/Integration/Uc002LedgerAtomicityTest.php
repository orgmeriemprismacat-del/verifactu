<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\PaymentEnrollmentFundAllocationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Real MySQL transaction contract between payment, receipt claim, invoice
 * allocation, enrollment ledger and terminal payment audit.
 *
 * Requires isolated SIF_ENV=test. Never execute against production databases.
 */
final class Uc002LedgerAtomicityTest
{
    public function testCreatesOnePaymentWithOneEnrollmentMovementAndAudit(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->invoice($db);
        $fiscalRecordsBefore = (int) $db->query(
            'SELECT COUNT(*) FROM factura_registres'
        )->fetchColumn();
        $payload = $this->payload((string) $invoice['uuid_factura'], 'LEDGER-OK');

        $result = $this->register($db, $payload, 'req-ledger-ok');
        Assert::same(false, $result['idempotency_reused']);
        Assert::same($fiscalRecordsBefore, (int) $db->query(
            'SELECT COUNT(*) FROM factura_registres'
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'")->fetchColumn());
        Assert::same(
            ['REQUESTED', 'SUCCEEDED'],
            $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN)
        );
        $linked = $db->query(
            "SELECT m.UUID_PAYMENT, m.UUID_FACTURA, m.ID_INSC_DESTI,
                    m.IMPORT, fl.SOURCE_ID, fl.SOURCE_TYPE
             FROM enrollment_fund_movement m
             INNER JOIN factura_linia fl ON fl.ID = m.ID_FACTURA_LINIA
             WHERE m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same((string) $result['uuid_payment'], (string) $linked['UUID_PAYMENT']);
        Assert::same((string) $invoice['uuid_factura'], (string) $linked['UUID_FACTURA']);
        Assert::same(10, (int) $linked['ID_INSC_DESTI']);
        Assert::same(10, (int) $linked['SOURCE_ID']);
        Assert::same('INSCRIPCIO', (string) $linked['SOURCE_TYPE']);
        Assert::same(12000, (int) round((float) $linked['IMPORT'] * 100));
    }

    public function testPartialChargeKeepsInvoicePartialButFullyAttributesReceivedFunds(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->invoice($db);
        $fiscalRecordsBefore = (int) $db->query(
            'SELECT COUNT(*) FROM factura_registres'
        )->fetchColumn();
        $payload = $this->payload((string) $invoice['uuid_factura'], 'LEDGER-PARTIAL-60');
        $payload['amount'] = '60.00';
        $payload['allocations'][0]['amount'] = '60.00';
        $payload['enrollment_allocations'][0]['amount'] = '60.00';

        $result = $this->register($db, $payload, 'req-ledger-partial');
        Assert::same(false, $result['idempotency_reused']);
        Assert::same($fiscalRecordsBefore, (int) $db->query(
            'SELECT COUNT(*) FROM factura_registres'
        )->fetchColumn());
        Assert::same('PARTIAL', (string) $db->query(
            'SELECT ESTAT_COBRAMENT FROM factura LIMIT 1'
        )->fetchColumn());
        $fundSum = $db->prepare(
            "SELECT COALESCE(SUM(IMPORT), 0)
             FROM enrollment_fund_movement
             WHERE UUID_PAYMENT = ?
               AND MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
        );
        $fundSum->execute([(string) $result['uuid_payment']]);
        Assert::same(6000, (int) round((float) $fundSum->fetchColumn() * 100));
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
        )->fetchColumn());
    }

    public function testSameIdempotencyRetryReusesPaymentAndEnrollmentMovement(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->invoice($db);
        $payload = $this->payload((string) $invoice['uuid_factura'], 'LEDGER-RETRY');

        $first = $this->register($db, $payload, 'req-ledger-first');
        $second = $this->register($db, $payload, 'req-ledger-second');

        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'")->fetchColumn());
        Assert::same(
            ['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'REUSED'],
            $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    public function testBadEnrollmentDestinationRollsBackPaymentAndReceiptClaim(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->invoice($db);
        $payload = $this->payload((string) $invoice['uuid_factura'], 'LEDGER-BAD-INSC');
        $payload['enrollment_allocations'][0]['inscription_id'] = 999999;

        Assert::throws(
            SifException::class,
            fn () => $this->register($db, $payload, 'req-ledger-failure')
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same(
            ['REQUESTED', 'FAILED'],
            $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN)
        );
        Assert::same(
            'PENDING',
            (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura LIMIT 1')->fetchColumn()
        );
    }

    public function testEnrollmentInvoiceWithoutAttributionPlanDoesNotPersistPayment(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->invoice($db);
        $payload = $this->payload((string) $invoice['uuid_factura'], 'LEDGER-NO-PLAN');
        unset($payload['enrollment_allocations']);

        Assert::throws(
            SifException::class,
            fn () => $this->register($db, $payload, 'req-ledger-no-plan')
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }

    public function testSameBankReceiptWithNewIdempotencyKeyReusesExistingLedger(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->invoice($db);
        $payload = $this->payload((string) $invoice['uuid_factura'], 'LEDGER-SAME-RECEIPT');
        $first = $this->register($db, $payload, 'req-ledger-original');

        $retry = $payload;
        $retry['idempotency_key'] = 'UC002|LEDGER|ALTERNATIVE-KEY';
        $second = $this->register($db, $retry, 'req-ledger-alternative');

        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'")->fetchColumn());
        Assert::same(
            ['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'REUSED'],
            $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    public function testSameBankReceiptCannotChangeEnrollmentDestinationOnRetry(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->invoice($db);
        $payload = $this->payload((string) $invoice['uuid_factura'], 'LEDGER-DESTINATION-CONFLICT');
        $this->register($db, $payload, 'req-ledger-valid-destination');

        $conflicting = $payload;
        $conflicting['idempotency_key'] = 'UC002|LEDGER|CONFLICTING-DESTINATION';
        $conflicting['enrollment_allocations'][0]['inscription_id'] = 999999;

        Assert::throws(
            SifException::class,
            fn () => $this->register($db, $conflicting, 'req-ledger-conflicting-destination'),
            409
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'")->fetchColumn());
        Assert::same(
            ['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'FAILED'],
            $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    public function testContradictoryBankAndProviderIdentifiersCannotJoinDifferentCharges(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->invoice($db);
        $invoiceId = (string) $invoice['uuid_factura'];

        $firstPayload = $this->payload($invoiceId, 'LEDGER-MULTI-BANK-A');
        $firstPayload['amount'] = '60.00';
        $firstPayload['allocations'][0]['amount'] = '60.00';
        $firstPayload['enrollment_allocations'][0]['amount'] = '60.00';
        $firstPayload['provider_ref'] = 'LEDGER-PSP-A';

        $secondPayload = $this->payload($invoiceId, 'LEDGER-MULTI-BANK-B');
        $secondPayload['amount'] = '60.00';
        $secondPayload['allocations'][0]['amount'] = '60.00';
        $secondPayload['enrollment_allocations'][0]['amount'] = '60.00';
        $secondPayload['provider_ref'] = 'LEDGER-PSP-B';

        $first = $this->register($db, $firstPayload, 'req-ledger-multi-a');
        $second = $this->register($db, $secondPayload, 'req-ledger-multi-b');
        Assert::notSame($first['uuid_payment'], $second['uuid_payment']);

        $contradictory = $firstPayload;
        $contradictory['idempotency_key'] = 'UC002|LEDGER|CROSS-RECEIPT-CONFLICT';
        $contradictory['provider_ref'] = 'LEDGER-PSP-B';

        Assert::throws(
            SifException::class,
            fn () => $this->register($db, $contradictory, 'req-ledger-multi-conflict'),
            409
        );
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
        )->fetchColumn());
        Assert::same(
            ['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'SUCCEEDED', 'REQUESTED', 'FAILED'],
            $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')
                ->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    private function invoice(\PDO $db): array
    {
        return IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|LEDGER|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );
    }

    private function payload(string $uuidFactura, string $reference): array
    {
        return [
            'idempotency_key' => 'UC002|LEDGER|' . $reference,
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '120.00',
            'movement_date' => '2026-10-10 10:00:00',
            'reference' => $reference,
            'bank' => 'Banc Test',
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => '120.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
            'enrollment_allocations' => [[
                'uuid_factura' => $uuidFactura,
                'inscription_id' => 10,
                'amount' => '120.00',
                'order' => 1,
            ]],
        ];
    }

    private function register(\PDO $db, array $payload, string $requestId): array
    {
        $transactions = new TransactionRunner($db);
        $service = RegisterPaymentTest::paymentServiceFor($db);
        $funds = new PaymentEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
        $audit = (new PaymentAuditContextFactory())->build(
            ['env' => 'test'],
            [
                'request_id' => $requestId,
                'roles' => ['PAYMENT_WRITER'],
                'effective_role' => 'PAYMENT_WRITER',
                'actor_id' => 'uc002-integration-test',
            ],
            $payload,
            'CREATE'
        );

        return (new PaymentActionGateway(
            $db,
            $transactions,
            new PaymentActionEventRepository(new UuidGenerator())
        ))->run(
            $audit,
            static function (\PDO $txDb) use ($funds, $service, $payload): array {
                $funds->assertAttributionContract($payload, $txDb);
                $result = $service->registerPaymentInTransaction($txDb, $payload);
                $result['enrollment_fund_allocation'] = $funds->allocate($txDb, $payload, $result);
                return $result;
            }
        );
    }
}
