<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EnrollmentCancellationEventRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Service\EnrollmentCancellationExecutionService;
use Prisma\Sif\Service\EnrollmentCancellationFinalizeService;
use Prisma\Sif\Service\EnrollmentCancellationFundReconciliationService;
use Prisma\Sif\Service\EnrollmentCancellationPreviewService;
use Prisma\Sif\Service\EnrollmentCancellationSnapshotService;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\PaymentApiHttpServer;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CompositePaymentAuditTest
{
    private const COURSE = '/api/course-changes/manage.php';
    private const CANCEL = '/api/enrollment-cancellations/manage.php';
    private const CANCEL_ID = 'uc086-composite-cancellation';

    public function testEconomicHttpPermissionDenialsAreAudited(): void
    {
        $db = TestDatabase::fresh();
        $this->http(function (PaymentApiHttpServer $http) use ($db): void {
            foreach ([self::COURSE => ['action' => 'economic_complete'], self::CANCEL => ['action' => 'execute']] as $path => $payload) {
                [$status] = $http->post($path, $payload, 'SUPORT');
                Assert::same(403, $status); $this->pair($db, 'REJECTED');
            }
        });
    }

    public function testRequestedOutagePreventsBothCompositeCommands(): void
    {
        $db = TestDatabase::fresh();
        $this->fault($db, "NEW.RESULT='REQUESTED'", function () use ($db): void {
            $this->http(function (PaymentApiHttpServer $http) use ($db): void {
                foreach ([self::COURSE => ['action' => 'economic_complete'], self::CANCEL => ['action' => 'execute']] as $path => $payload) {
                    [$status] = $http->post($path, $payload, 'GESTIO');
                    Assert::same(500, $status);
                }
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
            });
        });
    }

    public function testCourseRefundAndProvenanceRollbackWithTerminalThenReplayOnce(): void
    {
        $db = TestDatabase::fresh();
        [, , $confirmed] = (new CourseChangeCommandServiceTest())->prepareInvoiceBackedRefundCourseChange($db);
        $payload = ['action' => 'economic_complete', 'uuid_event' => $confirmed['uuid_event'],
            'target_enrollment_id' => 99, 'refund' => ['confirmed' => true, 'method' => 'TRANSFERENCIA',
                'reference' => 'uc086-private-refund-reference', 'movement_date' => '2026-10-26 10:00:00', 'bank' => 'uc086-private-bank']];
        $beforeFunds = $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        $beforeOperations = (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn();
        $this->http(function (PaymentApiHttpServer $http) use ($db, $payload, $beforeFunds, $beforeOperations): void {
            $this->fault($db, "NEW.RESULT='SUCCEEDED'", function () use ($http, $db, $payload, $beforeFunds, $beforeOperations): void {
                [$status] = $http->post(self::COURSE, $payload, 'GESTIO');
                Assert::same(500, $status); $this->pair($db, 'FAILED');
                Assert::same('ECONOMIC_PENDING', $db->query('SELECT STATUS FROM course_change_event')->fetchColumn());
                Assert::same(0, $this->refunds($db));
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
                Assert::same($beforeFunds, $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC));
                Assert::same($beforeOperations, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());
            });
            [$status, $first] = $http->post(self::COURSE, $payload, 'GESTIO');
            Assert::same(200, $status); Assert::same('ACADEMIC_PENDING', $first['status']);
            Assert::same(false, array_key_exists('payment_audit_changeset', $first));
            $this->pair($db, 'SUCCEEDED');
            $refund = $first['executions']['REFUND_EXCESS']['uuid_payment'];
            Assert::same($refund, $db->query('SELECT UUID_PAYMENT FROM payment_action_event ORDER BY ID DESC LIMIT 1')->fetchColumn());
            [$status, $replay] = $http->post(self::COURSE, $payload, 'GESTIO');
            Assert::same(200, $status); Assert::same(true, $replay['idempotency_reused']);
            Assert::same(1, $this->refunds($db)); $this->pair($db, 'REUSED');
            Assert::same($refund, $db->query('SELECT UUID_PAYMENT FROM payment_action_event ORDER BY ID DESC LIMIT 1')->fetchColumn());
            $audit = json_encode($db->query('SELECT CHANGESET_JSON FROM payment_action_event')->fetchAll());
            Assert::same(false, str_contains($audit, 'uc086-private-refund-reference'));
            Assert::same(false, str_contains($audit, 'uc086-private-bank'));
            Assert::same(false, str_contains($audit, 'Client Test'));
            Assert::same(false, str_contains($audit, '12345678Z'));
        });
    }

    public function testCancellationCreditIncludesFallbackReconciliationInAtomicCommit(): void
    {
        $db = TestDatabase::fresh(); $decision = $this->cancellation($db);
        $payload = ['action' => 'execute', 'request_id' => self::CANCEL_ID, 'decision' => $decision];
        $this->http(function (PaymentApiHttpServer $http) use ($db, $payload): void {
            $this->fault($db, "NEW.RESULT='SUCCEEDED'", function () use ($http, $db, $payload): void {
                [$status] = $http->post(self::CANCEL, $payload, 'GESTIO');
                Assert::same(500, $status); $this->pair($db, 'FAILED');
                Assert::same('DECISION_REQUIRED', $db->query('SELECT STATE FROM enrollment_cancellation_case')->fetchColumn());
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
            });
            [$status, $first] = $http->post(self::CANCEL, $payload, 'GESTIO');
            Assert::same(200, $status); Assert::same('ECONOMIC_FISCAL_APPLIED', $first['state']);
            Assert::same(false, $first['idempotency_reused']); $this->pair($db, 'SUCCEEDED');
            [$status, $replay] = $http->post(self::CANCEL, $payload, 'GESTIO');
            Assert::same(200, $status); Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['result']['economic']['credit']['uuid_credit'], $replay['result']['economic']['credit']['uuid_credit']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
            Assert::same('120.00', $db->query('SELECT IMPORT_DISPONIBLE FROM credit_balance')->fetchColumn());
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
            $this->pair($db, 'REUSED');
        });
    }

    public function testReviewDecisionCannotCommitWithoutItsPartialTerminal(): void
    {
        $db = TestDatabase::fresh(); $this->cancellation($db);
        $payload = ['action' => 'execute', 'request_id' => self::CANCEL_ID, 'decision' => [
            'administrative_reason' => 'Synthetic pending decision', 'economic_action' => 'PENDING',
            'economic_reason' => 'Await operator decision', 'fiscal_action' => 'PENDING', 'fiscal_reason' => 'Await fiscal review']];
        $this->http(function (PaymentApiHttpServer $http) use ($db, $payload): void {
            $this->fault($db, "NEW.RESULT='PARTIAL'", function () use ($http, $db, $payload): void {
                [$status] = $http->post(self::CANCEL, $payload, 'GESTIO');
                Assert::same(500, $status); $this->pair($db, 'FAILED');
                Assert::same('DECISION_REQUIRED', $db->query('SELECT STATE FROM enrollment_cancellation_case')->fetchColumn());
            });
            [$status, $result] = $http->post(self::CANCEL, $payload, 'GESTIO');
            Assert::same(200, $status); Assert::same('REVIEW_REQUIRED', $result['state']);
            Assert::same(false, $result['result']['can_apply_academic']); $this->pair($db, 'PARTIAL');
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        });
    }

    public function testCancellationStillRequiresOriginalOwnerAndFiscalEvidence(): void
    {
        $db = TestDatabase::fresh(); $decision = $this->cancellation($db, 'other-operator');
        $this->http(function (PaymentApiHttpServer $http) use ($db, $decision): void {
            [$status] = $http->post(self::CANCEL, ['action' => 'execute', 'request_id' => self::CANCEL_ID, 'decision' => $decision], 'GESTIO');
            Assert::same(403, $status); $this->pair($db, 'REJECTED');
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        });
        $db = TestDatabase::fresh(); $decision = $this->cancellation($db);
        $decision['classification_event_uuid'] = (new UuidGenerator())->generate();
        $this->http(function (PaymentApiHttpServer $http) use ($db, $decision): void {
            [$status] = $http->post(self::CANCEL, ['action' => 'execute', 'request_id' => self::CANCEL_ID, 'decision' => $decision], 'GESTIO');
            Assert::same(409, $status); $this->pair($db, 'REJECTED');
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        });
    }

    public function testExplicitTransactionMethodsNeverCommitTheirCallersTransaction(): void
    {
        $db = TestDatabase::fresh(); $decision = $this->cancellation($db);
        $executor = $this->executor($db);
        Assert::throws(\LogicException::class, fn () => $executor->executeInTransaction(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision));
        $db->beginTransaction();
        try {
            $executor->executeInTransaction(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision);
            Assert::same(true, $db->inTransaction());
        } finally { $db->rollBack(); }
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same('DECISION_REQUIRED', $db->query('SELECT STATE FROM enrollment_cancellation_case')->fetchColumn());

        $db = TestDatabase::fresh();
        [$course, $actor, $confirmed] = (new CourseChangeCommandServiceTest())->prepareInvoiceBackedRefundCourseChange($db);
        $input = ['uuid_event' => $confirmed['uuid_event'], 'target_enrollment_id' => 99];
        Assert::throws(\LogicException::class, fn () => $course->completeEconomicInTransaction($actor, $input));
        $before = $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        $db->beginTransaction();
        try {
            Assert::throws(\Prisma\Sif\Exception\SifException::class,
                fn () => $course->completeEconomicInTransaction($actor, $input), 409);
            Assert::same(true, $db->inTransaction());
        } finally { $db->rollBack(); }
        Assert::same($before, $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function testCancellationOwnedTransactionCompatibilityIsPreserved(): void
    {
        $db = TestDatabase::fresh(); $decision = $this->cancellation($db);
        $result = $this->executor($db)->execute(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision);
        Assert::same('ECONOMIC_FISCAL_APPLIED', $result['state']);
        Assert::same(false, $db->inTransaction());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
    }

    public function testCancellationReplayRejectsChangedDecisionWithoutDuplicatingEffects(): void
    {
        $db = TestDatabase::fresh();
        $decision = $this->cancellation($db);
        $executor = $this->executor($db);
        $first = $executor->execute(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision);
        $before = $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        $replay = $executor->execute(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision);
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($first['decision'], $replay['decision']);
        $decision['economic_action'] = 'NO_RETURN';
        $decision['economic_reason'] = 'Changed decision on replay';
        Assert::throws(SifException::class, fn () => $executor->execute(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision), 409);
        Assert::same(false, $db->inTransaction());
        Assert::same($before, $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM enrollment_cancellation_case_revision')->fetchColumn());
    }

    public function testStandaloneCancellationRollsBackFallbackReconciliationOnAuditFailure(): void
    {
        $db = TestDatabase::fresh();
        $decision = $this->cancellation($db);
        $before = $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        $db->exec("CREATE TRIGGER uc006_cancellation_fault BEFORE INSERT ON enrollment_cancellation_event
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic cancellation audit failure'");
        try {
            Assert::throws(\PDOException::class, fn () => $this->executor($db)->execute(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision));
        } finally {
            $db->exec('DROP TRIGGER uc006_cancellation_fault');
        }
        Assert::same(false, $db->inTransaction());
        Assert::same($before, $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC));
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE='ENROLLMENT_CANCELLATION'")->fetchColumn());
        Assert::same('DECISION_REQUIRED', $db->query('SELECT STATE FROM enrollment_cancellation_case')->fetchColumn());
        Assert::same('ECONOMIC_FISCAL_APPLIED', $this->executor($db)->execute(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision)['state']);
    }

    public function testEconomicReplayAfterMoodleFailureDoesNotConsumeFundsAgain(): void
    {
        $db = TestDatabase::fresh();
        $decision = $this->cancellation($db);
        $executor = $this->executor($db);
        $executor->execute(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision);
        $finalizer = new EnrollmentCancellationFinalizeService($db,
            new EnrollmentCancellationCaseRepository(new UuidGenerator()),
            new AcademicEconomicStateEventRepository(new UuidGenerator()),
            new NotificationOutboxRepository(new UuidGenerator()));
        $review = $finalizer->recordAcademic(self::CANCEL_ID, 'uc086-api-actor', [
            'legacy_status' => 'CANCELLED', 'moodle_status' => 'REVIEW_REQUIRED',
            'academic_review_reason' => 'Synthetic Moodle outage',
        ]);
        Assert::same('ACADEMIC_REVIEW_REQUIRED', $review['state']);
        $before = $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        $replay = $executor->execute(self::CANCEL_ID, 'uc086-api-actor', ['GESTIO'], $decision);
        Assert::same('ACADEMIC_REVIEW_REQUIRED', $replay['state']);
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($before, $db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM enrollment_cancellation_case_revision')->fetchColumn());
    }

    public function testUntrustedHmacCannotStartAnEconomicAuditAttempt(): void
    {
        $db = TestDatabase::fresh();
        $this->http(function (PaymentApiHttpServer $http) use ($db): void {
            foreach ([self::COURSE => ['action' => 'economic_complete'], self::CANCEL => ['action' => 'execute']] as $path => $payload) {
                [$status] = $http->post($path, $payload, 'GESTIO', false); Assert::same(401, $status);
            }
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
        });
    }

    /** Shared synthetic setup for UC006's Intranet-to-SIF regression. */
    public function cancellation(\PDO $db, string $owner = 'uc086-api-actor'): array
    {
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'payment' => ['idempotency_key' => 'UC086-CANCEL-CHARGE', 'movement_type' => 'CHARGE',
                'method' => 'REDSYS', 'source_channel' => 'REDSYS', 'amount' => '120.00',
                'movement_date' => '2026-10-26', 'ds_order' => '999999', 'idpag' => 123],
        ]));
        // Synthetic pre-existing classification, not a new fiscal decision or
        // an operational NO_FISCAL_EFFECT producer/approval.
        $classification = (new SifAuditEventRepository())->append($db, [
            'request_id' => 'uc086-synthetic-fiscal', 'correlation_id' => 'uc086-synthetic-fiscal',
            'action' => 'FISCAL_CORRECTION_CLASSIFIED', 'result' => 'SUCCEEDED', 'resource_type' => 'FACTURA',
            'resource_id' => $invoice['uuid_factura'], 'source_environment' => 'TEST', 'source_channel' => 'CLI',
            'actor_type' => 'PROCESS', 'actor_id' => 'synthetic-fixture',
            'changeset' => ['source_fingerprint' => hash('sha256', 'synthetic-source'), 'classification' => [
                'source_uc' => 'UC-74', 'decision' => 'NO_FISCAL_EFFECT', 'reason_code' => 'SYNTHETIC_FIXTURE', 'policy_version' => 'test-only']],
        ]);
        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        (new EnrollmentCancellationPreviewService($db, new EnrollmentCancellationCaseRepository(new UuidGenerator()),
            new EnrollmentCancellationSnapshotService($db, new InvoiceReadRepository(), $funds), new EnrollmentCancellationDecisionValidator()))
            ->preview(self::CANCEL_ID, 10, 'ADMIN_CANCELLATION', $owner, ['GESTIO']);
        return ['administrative_reason' => 'Synthetic cancellation', 'economic_action' => 'CREDIT',
            'fiscal_action' => 'NO_FISCAL_EFFECT', 'classification_event_uuid' => $classification];
    }

    private function executor(\PDO $db): EnrollmentCancellationExecutionService
    {
        $funds = new EnrollmentFundMovementRepository(new UuidGenerator()); $invoices = new InvoiceReadRepository();
        $payments = new PaymentService(new TransactionRunner($db), new PaymentPayloadValidator(), new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()));
        $credits = new CreditBalanceService(new TransactionRunner($db), new CreditBalanceRepository(new UuidGenerator()),
            new ManualPaymentInvoiceRepository(), new CreditBalancePayloadBuilder(), new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()), null, $funds);
        return new EnrollmentCancellationExecutionService($db, new EnrollmentCancellationCaseRepository(new UuidGenerator()),
            $invoices, $funds, new EnrollmentCancellationDecisionValidator(), new EnrollmentCancellationSnapshotService($db, $invoices, $funds),
            new EnrollmentCancellationFundReconciliationService($db, $invoices, $funds),
            new ManualRefundService(new ManualPaymentInvoiceRepository(), new ManualRefundPayloadBuilder(), $payments, $funds),
            $credits, new FiscalCorrectionDecisionRepository(), new OperationalEventRepository(new UuidGenerator()), new EnrollmentCancellationEventRepository(new UuidGenerator()));
    }
    private function http(callable $operation): void
    {
        PaymentApiHttpServer::run($operation, ['SIF_COURSE_CHANGE_WRITE_ROLES' => 'GESTIO',
            'SIF_COURSE_CHANGE_PREVIEW_ROLES' => 'GESTIO', 'SIF_ENROLLMENT_CANCELLATION_MANAGE_ROLES' => 'GESTIO']);
    }
    private function refunds(\PDO $db): int { return (int) $db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='REFUND'")->fetchColumn(); }
    private function pair(\PDO $db, string $expected): void
    {
        $rows = $db->query('SELECT UUID_EVENT, ACTION, RESULT, CHANGESET_JSON FROM payment_action_event ORDER BY ID DESC LIMIT 2')->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(2, count($rows)); Assert::same('REQUESTED', $rows[1]['RESULT']); Assert::same($expected, $rows[0]['RESULT']);
        Assert::same($rows[1]['ACTION'], $rows[0]['ACTION']);
        Assert::same($rows[1]['UUID_EVENT'], json_decode($rows[0]['CHANGESET_JSON'], true, 512, JSON_THROW_ON_ERROR)['_uc086']['request_event_uuid']);
    }
    private function fault(\PDO $db, string $condition, callable $operation): void
    {
        $db->exec("CREATE TRIGGER uc086_composite_fault BEFORE INSERT ON payment_action_event FOR EACH ROW
            BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic composite audit failure'; END IF; END");
        try { $operation(); } finally { $db->exec('DROP TRIGGER uc086_composite_fault'); }
    }
}
