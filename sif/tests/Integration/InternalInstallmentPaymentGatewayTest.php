<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InstallmentPaymentAuditTrail;
use Prisma\Sif\Service\InternalInstallmentPaymentGateway;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualInstallmentPaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InternalInstallmentPaymentGatewayTest
{
    public function testRegistersWithAuthenticatedActorAsAuthoritativeUser(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        $gateway = $this->gateway($db, ['FACTURACIO']);
        $result = $gateway->register(
            $db,
            $this->actor(
                'gestio-real',
                ['FACTURACIO'],
                '11111111-1111-4111-8111-111111111111'
            ),
            [
                'uuid_factura' => $invoice['uuid_factura'],
                'input' => [
                    'amount' => '40.00',
                    'movement_date' => '2026-06-12',
                    'id_insc' => 10,
                    'user' => 'browser-fals',
                    'operation_id' => 'MANUAL-EVENT-001',
                    'reference' => 'TRF-AUDIT-001',
                ],
            ]
        );

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);

        $providerRef = $db->query(
            'SELECT PROVIDER_REF FROM payment_transaction LIMIT 1'
        )->fetchColumn();
        Assert::same(
            null,
            $providerRef
        );
        Assert::same('TRF-AUDIT-001', $db->query(
            'SELECT REFERENCIA_BANCARIA FROM payment_transaction LIMIT 1'
        )->fetchColumn());

        $retry = $gateway->register(
            $db,
            $this->actor(
                'gestio-segon',
                ['FACTURACIO'],
                '22222222-2222-4222-8222-222222222222'
            ),
            [
                'uuid_factura' => $invoice['uuid_factura'],
                'input' => [
                    'amount' => '40.00',
                    'movement_date' => '2026-06-12',
                    'id_insc' => 10,
                    'operation_id' => 'MANUAL-EVENT-001',
                    'reference' => 'TRF-AUDIT-001',
                ],
            ]
        );

        Assert::same(true, $retry['idempotency_reused']);
        Assert::same($result['uuid_payment'], $retry['uuid_payment']);
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );

        Assert::same(
            4,
            (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn()
        );
        Assert::same(
            'REQUESTED,SUCCEEDED,REQUESTED,REUSED',
            (string) $db->query(
                "SELECT GROUP_CONCAT(RESULT ORDER BY ID SEPARATOR ',')
                 FROM payment_action_event"
            )->fetchColumn()
        );
        Assert::same(
            2,
            (int) $db->query(
                'SELECT COUNT(DISTINCT REQUEST_ID) FROM payment_action_event'
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                'SELECT COUNT(DISTINCT CORRELATION_ID) FROM payment_action_event'
            )->fetchColumn()
        );
        Assert::same(
            'MANUAL-EVENT-001',
            (string) $db->query(
                'SELECT CORRELATION_ID FROM payment_action_event LIMIT 1'
            )->fetchColumn()
        );

        Assert::same(
            3,
            (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn()
        );
        Assert::same(
            'PAYMENT,NONE',
            (string) $db->query(
                "SELECT GROUP_CONCAT(ECONOMIC_IMPACT ORDER BY ID SEPARATOR ',')
                 FROM operational_event
                 WHERE OPERATION_TYPE = 'REGISTER_INSTALLMENT_PAYMENT'"
            )->fetchColumn()
        );
        Assert::same(
            5,
            (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()
        );
    }

    public function testRejectsActorWithoutInstallmentRoleAndAuditsDenial(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );

        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->gateway($db, ['FACTURACIO'])->register(
                $db,
                $this->actor(
                    'lectura',
                    ['CONSULTA'],
                    '33333333-3333-4333-8333-333333333333'
                ),
                [
                    'uuid_factura' => $invoice['uuid_factura'],
                    'input' => [
                        'amount' => '40.00',
                        'movement_date' => '2026-06-12',
                        'id_insc' => 10,
                        'operation_id' => 'MANUAL-EVENT-002',
                        'reference' => 'TRF-AUDIT-002',
                    ],
                ]
            );
        }, 403);

        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
        Assert::same(
            'ACCESS_DENIED:REJECTED',
            (string) $db->query(
                "SELECT CONCAT(ACTION, ':', RESULT)
                 FROM payment_action_event WHERE IS_TERMINAL = 1 LIMIT 1"
            )->fetchColumn()
        );
        Assert::same(
            3,
            (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn()
        );
    }

    public function testRequiresExactlyOneInvoiceIdentifierAndAuditsRejection(): void
    {
        $db = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($db): void {
            $this->gateway($db, ['FACTURACIO'])->register(
                $db,
                $this->actor(
                    'gestio-real',
                    ['FACTURACIO'],
                    '44444444-4444-4444-8444-444444444444'
                ),
                [
                    'input' => [
                        'amount' => '40.00',
                        'movement_date' => '2026-06-12',
                        'id_insc' => 10,
                        'operation_id' => 'MANUAL-EVENT-003',
                        'reference' => 'TRF-AUDIT-003',
                    ],
                ]
            );
        }, 422);

        Assert::same(
            'REQUESTED,REJECTED',
            (string) $db->query(
                "SELECT GROUP_CONCAT(RESULT ORDER BY ID SEPARATOR ',')
                 FROM payment_action_event"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
        );
    }

    public function testWorkspaceGenericCommitReplaysThroughDedicatedGatewayWithoutNewIdentity(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]));
        $prepared = $this->workspacePayload($invoice['uuid_factura']);
        $hash = (new \Prisma\Sif\Service\PayloadIdempotencyValidator())->calculateHash($prepared);
        $funds = new \Prisma\Sif\Service\InstallmentEnrollmentFundAllocationService(
            new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new UuidGenerator())
        );
        $first = RegisterPaymentTest::paymentServiceFor($db)->registerPayment($prepared,
            static fn (\PDO $tx, array $p, array $r) => $funds->allocate($tx, $p, $r)
        );
        $forged = $prepared;
        $forged['created_by'] = 'browser-fals';
        $result = $this->gateway($db, ['FACTURACIO'])->register($db,
            $this->actor('gestio-real', ['FACTURACIO'], '66666666-6666-4666-8666-666666666666'),
            ['contract_version' => 'UC023-WORKSPACE-V1', 'uuid_factura' => $invoice['uuid_factura'], 'payment_payload' => $forged]
        );
        Assert::same(true, $result['idempotency_reused']);
        Assert::same($first['uuid_payment'], $result['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same($hash, $db->query('SELECT PAYLOAD_HASH FROM payment_transaction')->fetchColumn());
        Assert::same($prepared['idempotency_key'], $db->query('SELECT IDEMPOTENCY_KEY FROM payment_transaction')->fetchColumn());
        Assert::same('REQUESTED,REUSED', $db->query("SELECT GROUP_CONCAT(RESULT ORDER BY ID) FROM payment_action_event")->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }

    public function testWorkspaceCreatesOnePaymentOnExistingInvoiceThroughDedicatedGateway(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]));
        $prepared = $this->workspacePayload($invoice['uuid_factura']);
        $result = $this->gateway($db, ['FACTURACIO'])->register($db,
            $this->actor('gestio-real', ['FACTURACIO'], '77777777-7777-4777-8777-777777777777'),
            ['contract_version' => 'UC023-WORKSPACE-V1', 'uuid_factura' => $invoice['uuid_factura'], 'payment_payload' => $prepared]
        );
        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same('REQUESTED,SUCCEEDED', $db->query("SELECT GROUP_CONCAT(RESULT ORDER BY ID) FROM payment_action_event")->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
    }


    public function testWorkspaceRejectsNewChargeOnInactiveInvoiceAndAuditsNoMoney(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $db->prepare("UPDATE factura SET ESTAT_FACTURA = 'CANCELLED' WHERE UUID_FACTURA = ?")
            ->execute([$invoice['uuid_factura']]);

        Assert::throws(SifException::class, function () use ($db, $invoice): void {
            $this->gateway($db, ['FACTURACIO'])->register(
                $db,
                $this->actor('gestio-real', ['FACTURACIO'], '88888888-8888-4888-8888-888888888888'),
                [
                    'contract_version' => 'UC023-WORKSPACE-V1',
                    'uuid_factura' => $invoice['uuid_factura'],
                    'payment_payload' => $this->workspacePayload($invoice['uuid_factura']),
                ]
            );
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same('REQUESTED,REJECTED', (string) $db->query(
            "SELECT GROUP_CONCAT(RESULT ORDER BY ID) FROM payment_action_event"
        )->fetchColumn());
    }

    public function testWorkspaceReplayAfterFiscalFamilyChangeReusesSamePaymentAndFund(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $prepared = $this->workspacePayload($invoice['uuid_factura']);
        $gateway = $this->gateway($db, ['FACTURACIO']);
        $first = $gateway->register(
            $db,
            $this->actor('gestio-real', ['FACTURACIO'], '99999999-9999-4999-8999-999999999999'),
            [
                'contract_version' => 'UC023-WORKSPACE-V1',
                'uuid_factura' => $invoice['uuid_factura'],
                'payment_payload' => $prepared,
            ]
        );
        $db->prepare("UPDATE factura SET ESTAT_FACTURA = 'CANCELLED' WHERE UUID_FACTURA = ?")
            ->execute([$invoice['uuid_factura']]);
        $replayed = $gateway->register(
            $db,
            $this->actor('gestio-real', ['FACTURACIO'], 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'),
            [
                'contract_version' => 'UC023-WORKSPACE-V1',
                'uuid_factura' => $invoice['uuid_factura'],
                'payment_payload' => $prepared,
            ]
        );

        Assert::same(true, $replayed['idempotency_reused']);
        Assert::same($first['uuid_payment'], $replayed['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same('REQUESTED,SUCCEEDED,REQUESTED,REUSED', (string) $db->query(
            "SELECT GROUP_CONCAT(RESULT ORDER BY ID) FROM payment_action_event"
        )->fetchColumn());
    }


    public function testWorkspaceReplayDoesNotBackfillAnUnattributedHistoricalCharge(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $prepared = $this->workspacePayload($invoice['uuid_factura']);
        $existing = RegisterPaymentTest::paymentServiceFor($db)->registerPayment($prepared);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());

        Assert::throws(SifException::class, function () use ($db, $invoice, $prepared): void {
            $this->gateway($db, ['FACTURACIO'])->register(
                $db,
                $this->actor('gestio-real', ['FACTURACIO'], 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'),
                [
                    'contract_version' => 'UC023-WORKSPACE-V1',
                    'uuid_factura' => $invoice['uuid_factura'],
                    'payment_payload' => $prepared,
                ]
            );
        }, 409);

        Assert::same($existing['uuid_payment'], $db->query(
            'SELECT UUID_PAYMENT FROM payment_transaction'
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same('REQUESTED,REJECTED', (string) $db->query(
            "SELECT GROUP_CONCAT(RESULT ORDER BY ID) FROM payment_action_event"
        )->fetchColumn());
    }

    private function workspacePayload(string $uuid): array
    {
        return [
            'idempotency_key' => 'INTRANET|PAGAMENT|COMMAND:55555555-5555-4555-8555-555555555555',
            'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'source_channel' => 'INTRANET',
            'amount' => '40.00', 'movement_date' => '2026-06-12 00:00:00', 'created_by' => 'gestio-real', 'flow_variant' => 'CURS',
            'allocations' => [['uuid_factura' => $uuid, 'amount' => '40.00', 'allocation_type' => 'INSTALLMENT_PAYMENT']],
            'inscription_id' => 10, 'reference' => 'TRF-UC023-WORKSPACE-001', 'bank' => 'CAIXA',
        ];
    }

    private function gateway(\PDO $db, array $roles): InternalInstallmentPaymentGateway
    {
        $uuids = new UuidGenerator();

        return new InternalInstallmentPaymentGateway(
            new ManualInstallmentPaymentService(
                new ManualPaymentInvoiceRepository(),
                new ManualInstallmentPaymentPayloadBuilder(),
                RegisterPaymentTest::paymentServiceFor($db)
            ),
            $roles,
            new InstallmentPaymentAuditTrail(
                new PaymentActionEventRepository($uuids),
                new OperationalEventRepository($uuids),
                new SifAuditEventRepository($uuids),
                'test'
            )
        );
    }

    private function actor(string $id, array $roles, string $requestId): array
    {
        return [
            'actor_id' => $id,
            'roles' => $roles,
            'request_id' => $requestId,
            'source_channel' => 'INTERNAL_API',
        ];
    }
}
