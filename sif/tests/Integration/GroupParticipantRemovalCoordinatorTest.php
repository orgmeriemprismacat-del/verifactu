<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\GroupParticipantAcademicGatewayInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\GroupParticipantChangeExecutionRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\GroupEnrollmentFundAllocationService;
use Prisma\Sif\Service\GroupParticipantChangeFingerprint;
use Prisma\Sif\Service\GroupParticipantRemovalCoordinator;
use Prisma\Sif\Service\GroupParticipantRemovalDecisionService;
use Prisma\Sif\Service\GroupParticipantRemovalPreviewService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class GroupParticipantRemovalCoordinatorTest
{
    public function testDirectConfirmWaitsForCanonicalCancellationWithoutSideEffects(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->groupInvoicePayload()
        );

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        (new GroupEnrollmentFundAllocationService($funds))->allocate(
            $db,
            'ORDER-GROUP-REMOVE-1',
            $this->snapshot(),
            $invoice
        );

        $academic = new GroupParticipantAcademicSpy();
        $coordinator = $this->coordinator($db, $funds, $academic);
        $preview = $coordinator->preview(
            $db,
            $invoice['uuid_factura'],
            751
        );

        Assert::same('120.00', $preview['participant']['funds_attributed']);
        Assert::same(false, $preview['decision']['fund_scope_ambiguous']);

        $decision = $this->completeDecision();
        $context = [
            'actor_id' => 'meriem-test',
            'correlation_id' => 'UC016B-CORR-751',
            'idempotency_key' => 'UC016B|REMOVE|FACT:GROUP1|INSC:751',
        ];

        $first = $coordinator->confirm(
            $db,
            new GroupParticipantLegacyDummyPdo(),
            $invoice['uuid_factura'],
            751,
            $preview['fingerprint'],
            $decision,
            $context
        );

        Assert::same(false, $first['ok']);
        Assert::same('WAITING_EXTERNAL', $first['status']);
        Assert::same('CANONICAL_CANCELLATION', $first['waiting_step']);
        Assert::same(
            'CANONICAL_CANCELLATION',
            $first['plan']['execution_mode']
        );
        Assert::same(0, $academic->removeCalls);

        // Direct UC-016B confirmation must not create any fiscal/economic
        // side effect. UC-027/072 is the only productive executor.
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                'SELECT COUNT(*) FROM payment_transaction'
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM payment_transaction
                 WHERE TIPUS_MOVIMENT='REFUND'"
            )->fetchColumn()
        );
        Assert::same(
            2,
            (int) $db->query(
                'SELECT COUNT(*) FROM enrollment_fund_movement'
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM credit_balance'
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                'SELECT COUNT(*) FROM group_participant_change_execution'
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM group_participant_change_step'
            )->fetchColumn()
        );
        Assert::same(
            'WAITING_EXTERNAL',
            (string) $db->query(
                'SELECT STATUS FROM group_participant_change_execution'
            )->fetchColumn()
        );

        $second = $coordinator->confirm(
            $db,
            new GroupParticipantLegacyDummyPdo(),
            $invoice['uuid_factura'],
            751,
            $preview['fingerprint'],
            $decision,
            $context
        );

        Assert::same(false, $second['ok']);
        Assert::same('WAITING_EXTERNAL', $second['status']);
        Assert::same('CANONICAL_CANCELLATION', $second['waiting_step']);
        Assert::same(0, $academic->removeCalls);
        Assert::same(
            1,
            (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                'SELECT COUNT(*) FROM payment_transaction'
            )->fetchColumn()
        );
        Assert::same(
            2,
            (int) $db->query(
                'SELECT COUNT(*) FROM enrollment_fund_movement'
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                'SELECT COUNT(*) FROM group_participant_change_execution'
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM group_participant_change_step'
            )->fetchColumn()
        );
    }

    public function testAmbiguousFundProvenanceStopsBeforeExecutionJournal(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->groupInvoicePayload()
        );

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        (new GroupEnrollmentFundAllocationService($funds))->allocate(
            $db,
            'ORDER-GROUP-REMOVE-1',
            $this->snapshot(),
            $invoice
        );

        // Simulate a pre-existing transfer whose invoice provenance was never
        // recorded. UC-016B must not guess which fiscal obligation it belongs to.
        $funds->insertOrReuseInternalTransfer(
            $db,
            [
                'idempotency_key' => 'UC016B|LEGACY|TRANSFER|751',
                'order' => 1,
                'id_insc_origin' => 751,
                'id_insc_destination' => 999,
                'amount' => '20.00',
                'currency' => 'EUR',
                'correlation_id' => 'UC016B-LEGACY-TRANSFER',
                'notes' => 'Legacy transfer without invoice provenance',
            ]
        );

        $academic = new GroupParticipantAcademicSpy();
        $coordinator = $this->coordinator($db, $funds, $academic);
        $preview = $coordinator->preview(
            $db,
            $invoice['uuid_factura'],
            751
        );

        Assert::same(true, $preview['decision']['fund_scope_ambiguous']);
        Assert::same(
            'INTERNAL_TRANSFER_WITHOUT_INVOICE_PROVENANCE',
            $preview['decision']['fund_scope_reason']
        );

        $result = $coordinator->confirm(
            $db,
            new GroupParticipantLegacyDummyPdo(),
            $invoice['uuid_factura'],
            751,
            $preview['fingerprint'],
            $this->completeDecision(),
            [
                'actor_id' => 'meriem-test',
                'correlation_id' => 'UC016B-CORR-AMBIGUOUS',
                'idempotency_key' =>
                    'UC016B|REMOVE|FACT:GROUP1|INSC:751|AMBIGUOUS',
            ]
        );

        Assert::same(false, $result['ok']);
        Assert::same('REVIEW_REQUIRED', $result['status']);
        Assert::same(
            'FUND_SCOPE_RECONCILIATION_REQUIRED',
            $result['plan']['reason']
        );
        Assert::same(0, $academic->removeCalls);
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM group_participant_change_execution'
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM group_participant_change_step'
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM payment_transaction
                 WHERE TIPUS_MOVIMENT='REFUND'"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM credit_balance'
            )->fetchColumn()
        );
    }

    private function completeDecision(): array
    {
        return [
            'repricing_policy' => 'KEEP_EXISTING_MEMBER_PRICES',
            'fiscal_action' => 'RECTIFY_PARTICIPANT_ONLY',
            'rectification_amount' => '-120.00',
            'refund_amount' => '60.00',
            'refund_reference' => 'RET-UC016B-751',
            'refund_movement_date' => '2030-10-02 12:00:00',
            'credit_amount' => '40.00',
            'credit_holder_type' => 'RESPONSABLE',
            'credit_holder_name' => 'Responsable Grup',
            'credit_holder_nif_cif' => '44444444G',
            'non_refundable_amount' => '20.00',
            'non_refundable_reason' =>
                'Import retingut segons decisió comptable provada',
            'operation_reference' => 'UC016B-751-REMOVE',
        ];
    }

    private function coordinator(
        \PDO $db,
        EnrollmentFundMovementRepository $funds,
        GroupParticipantAcademicSpy $academic
    ): GroupParticipantRemovalCoordinator {
        return new GroupParticipantRemovalCoordinator(
            new GroupParticipantRemovalPreviewService(),
            new GroupParticipantRemovalDecisionService(),
            new GroupParticipantChangeFingerprint(),
            new GroupParticipantChangeExecutionRepository(
                new UuidGenerator()
            ),
            $academic,
            new ManualRectificationService(
                new ManualPaymentInvoiceRepository(),
                new RectificationRepository(),
                new ManualRectificationPayloadBuilder(),
                IssueInvoiceTest::serviceFor($db)
            ),
            new ManualRefundService(
                new ManualPaymentInvoiceRepository(),
                new ManualRefundPayloadBuilder(),
                RegisterPaymentTest::paymentServiceFor($db)
            ),
            new CreditBalanceService(
                new TransactionRunner($db),
                new CreditBalanceRepository(new UuidGenerator()),
                new ManualPaymentInvoiceRepository(),
                new CreditBalancePayloadBuilder(),
                new PaymentPayloadValidator(),
                new PaymentRepository(
                    new UuidGenerator(),
                    new PaymentStatusCalculator()
                )
            ),
            $funds
        );
    }

    private function groupInvoicePayload(): array
    {
        return Fixtures::invoicePayload([
            'idempotency_key' => 'UC016B|ORIGINAL|GROUP1',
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
                $this->line(751, 'Anna Participant', '120.00'),
                $this->line(752, 'Biel Participant', '80.00'),
            ],
            'relations' => [
                [
                    'source_type' => 'GRUP',
                    'source_id' => 950,
                    'idpag' => 950,
                    'ds_order' => 'ORDER-GROUP-REMOVE-1',
                    'visible_alumne' => 0,
                ],
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 751,
                    'idpag' => 950,
                    'ds_order' => 'ORDER-GROUP-REMOVE-1',
                    'visible_alumne' => 0,
                ],
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 752,
                    'idpag' => 950,
                    'ds_order' => 'ORDER-GROUP-REMOVE-1',
                    'visible_alumne' => 0,
                ],
            ],
            'payment' => [
                'idempotency_key' => 'PAYMENT|UC016B|GROUP1',
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => '200.00',
                'movement_date' => '2030-10-01 10:00:00',
                'ds_order' => 'ORDER-GROUP-REMOVE-1',
                'idpag' => 950,
            ],
        ]);
    }

    private function line(int $id, string $name, string $amount): array
    {
        return [
            'concept' => 'Comunicacio assertiva - ' . $name,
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

    private function snapshot(): array
    {
        return [
            'payment' => [
                'idpag' => 950,
                'amount' => '200.00',
            ],
            'items' => [
                ['inscription' => ['ID' => 751, 'TOTAL' => '120.00']],
                ['inscription' => ['ID' => 752, 'TOTAL' => '80.00']],
            ],
        ];
    }
}

final class GroupParticipantAcademicSpy implements
    GroupParticipantAcademicGatewayInterface
{
    public int $removeCalls = 0;

    public function addParticipant(
        \PDO $legacyDb,
        int $idInsc,
        array $context
    ): array {
        return [
            'ok' => true,
            'id_insc' => $idInsc,
            'action' => 'ADD',
        ];
    }

    public function removeParticipant(
        \PDO $legacyDb,
        int $idInsc,
        array $context
    ): array {
        $this->removeCalls++;

        return [
            'ok' => true,
            'id_insc' => $idInsc,
            'action' => 'REMOVE',
            'uuid_execution' => $context['uuid_execution'] ?? null,
        ];
    }
}

final class GroupParticipantLegacyDummyPdo extends \PDO
{
    public function __construct()
    {
    }
}
