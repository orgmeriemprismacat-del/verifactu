<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\PaymentApiHttpServer;
use Prisma\Sif\Tests\Support\TestDatabase;

final class PaymentRegistrationHttpAuditTest
{
    private const REGISTER = '/api/payments/register.php';
    private const BANK = '/api/payments/bank-receipt.php';
    private const CREDIT = '/api/credits/apply.php';
    private const TPV = '/api/payments/reconcile.php';
    private const PATHS = [self::REGISTER, self::BANK, self::CREDIT, self::TPV];

    public function testAuthenticatedPermissionDenialsHaveRequestedAndRejectedPairs(): void
    {
        $db = TestDatabase::fresh();
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db): void {
            foreach (self::PATHS as $path) {
                [$status] = $http->post($path, [], 'SUPORT');
                Assert::same(403, $status);
                $this->assertLastPair($db, 'REJECTED');
            }
            Assert::same(8, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
            $this->assertNoMoney($db);
        });
    }

    public function testAuthenticatedInvalidJsonAndAuditMetadataRemainAudited(): void
    {
        $db = TestDatabase::fresh();
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db): void {
            foreach (self::PATHS as $path) {
                [$status] = $http->post($path, '{broken');
                Assert::same(422, $status);
                $this->assertLastPair($db, 'REJECTED');
            }
            foreach ([['correlation_id' => ['untrusted']], ['causation_id' => str_repeat('x', 121)], ['idempotency_key' => 123]] as $metadata) {
                [$status] = $http->post(self::REGISTER, array_merge($this->payment('11111111-1111-4111-8111-111111111111'), $metadata));
                Assert::same(422, $status); $this->assertLastPair($db, 'REJECTED');
            }
            [$status] = $http->post(self::TPV, ['correlation_id' => ['untrusted']]);
            Assert::same(422, $status); $this->assertLastPair($db, 'REJECTED');
            [$status] = $http->post(self::CREDIT, ['action' => 'apply_credit',
                'uuid_credit' => '11111111-1111-4111-8111-111111111111',
                'uuid_factura' => '22222222-2222-4222-8222-222222222222',
                'payment' => ['correlation_id' => ['untrusted']]]);
            Assert::same(422, $status); $this->assertLastPair($db, 'REJECTED');
            $this->assertNoMoney($db);
        });
    }

    public function testGenericRegistrationRouteVetoesAreAuditedWithoutWeakeningThem(): void
    {
        $db = TestDatabase::fresh();
        $base = $this->payment('11111111-1111-4111-8111-111111111111');
        $cases = [
            [array_replace($base, ['movement_type' => 'REFUND']), 403],
            [array_replace($base, ['method' => 'REDSYS']), 409],
            [array_replace($base, ['method' => 'COMPENSACIO']), 409],
            [array_replace($base, ['allocations' => [['allocation_type' => 'CLAIM_PAYMENT']]]), 409],
            [array_replace($base, ['bank' => '']), 422],
            [array_replace($base, ['reference' => '']), 422],
            [array_replace($base, ['derive_enrollment_order' => true]), 409],
        ];
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db, $cases): void {
            foreach ($cases as [$payload, $expected]) {
                [$status] = $http->post(self::REGISTER, $payload);
                Assert::same($expected, $status); $this->assertLastPair($db, 'REJECTED');
            }
            $this->assertNoMoney($db);
        });
    }

    public function testGenericPaymentSuccessReplayAndConflictPreservePublicContract(): void
    {
        $db = TestDatabase::fresh(); $invoice = $this->invoice($db);
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db, $invoice): void {
            $payload = $this->payment($invoice);
            [$status, $first] = $http->post(self::REGISTER, $payload);
            Assert::same(200, $status); Assert::same('CREATED', $first['outcome']);
            Assert::same('uc086-api-actor', $first['actor_id']);
            $this->assertLastPair($db, 'SUCCEEDED');
            [$status, $replay] = $http->post(self::REGISTER, $payload);
            Assert::same(200, $status); Assert::same('REUSED', $replay['outcome']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            $this->assertLastPair($db, 'REUSED');
            $payload['amount'] = '31.00'; $payload['allocations'][0]['amount'] = '31.00';
            $payload['enrollment_allocations'][0]['amount'] = '31.00';
            [$status, $conflict] = $http->post(self::REGISTER, $payload);
            Assert::same(409, $status); Assert::same('CONFLICT', $conflict['outcome']);
            $this->assertLastPair($db, 'REJECTED');
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            foreach ($db->query('SELECT CHANGESET_JSON, CORRELATION_ID FROM payment_action_event')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                Assert::same('uc086-api-correlation', $row['CORRELATION_ID']);
                Assert::same(false, str_contains($row['CHANGESET_JSON'], 'private-bank'));
            }
        });
    }

    public function testBankReceiptRetryDoesNotDuplicateExternalClaim(): void
    {
        $db = TestDatabase::fresh(); $invoice = $this->invoice($db);
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db, $invoice): void {
            $payload = $this->bank($invoice);
            [$status, $first] = $http->post(self::BANK, $payload);
            Assert::same(200, $status); Assert::same(false, $first['idempotency_reused']);
            $this->assertLastPair($db, 'SUCCEEDED');
            [$status, $replay] = $http->post(self::BANK, $payload);
            Assert::same(200, $status); Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            $this->assertLastPair($db, 'REUSED');
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        });
    }

    public function testRequestedOutageBlocksAllAuthenticatedMutationEntries(): void
    {
        $db = TestDatabase::fresh(); $invoice = $this->invoice($db);
        $this->withFault($db, "NEW.RESULT='REQUESTED'", function () use ($db, $invoice): void {
            PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db, $invoice): void {
                foreach ([self::REGISTER => $this->payment($invoice), self::BANK => $this->bank($invoice),
                    self::CREDIT => ['action' => 'apply_credit'], self::TPV => ['action' => 'reconcile_tpv_file']] as $path => $payload) {
                    [$status] = $http->post($path, $payload);
                    Assert::same(500, $status);
                }
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
                $this->assertNoMoney($db);
            });
        });
    }

    public function testCreditCompensationTerminalOutageRollsBackBalanceAndRetryReusesPayment(): void
    {
        $db = TestDatabase::fresh(); [$credit, $invoice] = $this->credit($db);
        $payload = ['action' => 'apply_credit', 'uuid_credit' => $credit, 'uuid_factura' => $invoice,
            'payment' => ['amount' => '30.00', 'movement_date' => '2026-10-26',
                'idempotency_key' => 'UC086-API-COMPENSATION', 'target_enrollment_id' => 20]];
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db, $payload): void {
            $this->withFault($db, "NEW.RESULT='SUCCEEDED'", function () use ($http, $db, $payload): void {
                [$status] = $http->post(self::CREDIT, $payload);
                Assert::same(500, $status); $this->assertLastPair($db, 'FAILED');
                Assert::same('80.00', $db->query('SELECT IMPORT_DISPONIBLE FROM credit_balance')->fetchColumn());
                Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='COMPENSATION'")->fetchColumn());
                Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
            });
            [$status, $first] = $http->post(self::CREDIT, $payload);
            Assert::same(200, $status); Assert::same(false, $first['idempotency_reused']);
            $this->assertLastPair($db, 'SUCCEEDED');
            [$status, $replay] = $http->post(self::CREDIT, $payload);
            Assert::same(200, $status); Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            Assert::same('50.00', $db->query('SELECT IMPORT_DISPONIBLE FROM credit_balance')->fetchColumn());
            Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='COMPENSATION'")->fetchColumn());
            $this->assertLastPair($db, 'REUSED');
        });
    }

    public function testTerminalOutageRollsBackPaymentAndExternalReceiptClaim(): void
    {
        $db = TestDatabase::fresh(); $invoice = $this->invoice($db);
        $this->withFault($db, "NEW.RESULT='SUCCEEDED'", function () use ($db, $invoice): void {
            PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db, $invoice): void {
                foreach ([self::REGISTER => $this->payment($invoice), self::BANK => $this->bank($invoice)] as $path => $payload) {
                    [$status] = $http->post($path, $payload);
                    Assert::same(500, $status); $this->assertLastPair($db, 'FAILED');
                    $this->assertNoMoney($db);
                    Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
                    Assert::same('PENDING', $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
                }
            });
        });
    }

    public function testMissingRolesConfigurationIsAuditedAndStaysClosed(): void
    {
        $db = TestDatabase::fresh();
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db): void {
            foreach ([self::REGISTER => 403, self::BANK => 403, self::CREDIT => 500, self::TPV => 500] as $path => $expected) {
                [$status] = $http->post($path, []);
                Assert::same($expected, $status); $this->assertLastPair($db, $expected === 403 ? 'REJECTED' : 'FAILED');
            }
            $this->assertNoMoney($db);
        }, ['SIF_PAYMENT_WRITE_ROLES' => '', 'SIF_PAYMENT_RECONCILE_ROLES' => '']);
    }

    public function testInvalidSignaturesDoNotCreateAttributedPaymentEvents(): void
    {
        $db = TestDatabase::fresh();
        PaymentApiHttpServer::run(function (PaymentApiHttpServer $http) use ($db): void {
            foreach (self::PATHS as $path) { [$status] = $http->post($path, [], 'FACTURACIO', false); Assert::same(401, $status); }
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
            $this->assertNoMoney($db);
        });
    }

    private function payment(string $invoice): array
    {
        return ['idempotency_key' => 'UC086-API-PAYMENT', 'correlation_id' => 'uc086-api-correlation',
            'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'source_channel' => 'INTRANET',
            'amount' => '30.00', 'movement_date' => '2026-10-26', 'reference' => 'uc086-private-reference', 'bank' => 'uc086-private-bank',
            'allocations' => [['uuid_factura' => $invoice, 'amount' => '30.00', 'allocation_type' => 'INVOICE_PAYMENT']],
            'enrollment_allocations' => [['uuid_factura' => $invoice, 'id_insc' => 10, 'amount' => '30.00']]];
    }
    private function bank(string $invoice): array
    {
        return ['action' => 'register', 'external_receipt_type' => 'BANK_REFERENCE', 'external_receipt_id' => 'UC086-API-BANK',
            'amount' => '30.00', 'movement_date' => '2026-10-26', 'bank' => 'uc086-private-bank',
            'allocations' => [['uuid_factura' => $invoice, 'amount' => '30.00']]];
    }
    private function invoice(\PDO $db): string
    {
        return IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]))['uuid_factura'];
    }
    private function credit(\PDO $db): array
    {
        $invoices = IssueInvoiceTest::serviceFor($db);
        $origin = $invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC086-API-CREDIT-ORIGIN',
            'payment' => ['idempotency_key' => 'UC086-API-CREDIT-CHARGE', 'movement_type' => 'CHARGE',
                'method' => 'REDSYS', 'source_channel' => 'REDSYS', 'amount' => '120.00',
                'movement_date' => '2026-10-26', 'ds_order' => '910000000089', 'idpag' => 123],
        ]));
        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        (new CourseEnrollmentFundAllocationService($funds))->allocate($db, '910000000089',
            ['inscription' => ['ID' => 10, 'A_PAGAR' => '120.00'], 'payment' => ['amount' => '120.00']], $origin);
        $target = $invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC086-API-CREDIT-TARGET', 'emesa_abans_cobrament' => 1,
            'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 20]],
            'lines' => [['source_type' => 'INSCRIPCIO', 'source_id' => 20]],
        ]));
        $service = new CreditBalanceService(new TransactionRunner($db), new CreditBalanceRepository(new UuidGenerator()),
            new ManualPaymentInvoiceRepository(), new CreditBalancePayloadBuilder(), new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()), null, $funds);
        $credit = $service->createCredit(['idempotency_key' => 'UC086-API-CREDIT', 'holder_type' => 'STUDENT',
            'holder_id' => 10, 'holder_name' => 'Client Exemple', 'amount' => '80.00', 'source_type' => 'BAIXA',
            'source_enrollment_id' => 10, 'uuid_factura_origen' => $origin['uuid_factura']]);
        return [$credit['uuid_credit'], $target['uuid_factura']];
    }
    private function assertNoMoney(\PDO $db): void
    {
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }
    private function assertLastPair(\PDO $db, string $result): void
    {
        $rows = $db->query('SELECT UUID_EVENT, RESULT, ACTION, REQUEST_ID, CHANGESET_JSON FROM payment_action_event ORDER BY ID DESC LIMIT 2')->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(2, count($rows));
        [$terminal, $request] = $rows;
        Assert::same('REQUESTED', $request['RESULT']); Assert::same($result, $terminal['RESULT']);
        Assert::same($request['ACTION'], $terminal['ACTION']); Assert::same($request['REQUEST_ID'], $terminal['REQUEST_ID']);
        $trace = json_decode($terminal['CHANGESET_JSON'], true, 512, JSON_THROW_ON_ERROR)['_uc086'];
        Assert::same(1, $trace['version']); Assert::same($request['UUID_EVENT'], $trace['request_event_uuid']);
    }
    private function withFault(\PDO $db, string $condition, callable $operation): void
    {
        $db->exec("CREATE TRIGGER uc086_api_fault BEFORE INSERT ON payment_action_event FOR EACH ROW
            BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic UC086 API audit failure'; END IF; END");
        try { $operation(); } finally { $db->exec('DROP TRIGGER uc086_api_fault'); }
    }
}
