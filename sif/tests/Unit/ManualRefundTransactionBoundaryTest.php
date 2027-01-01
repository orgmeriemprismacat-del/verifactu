<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\ManualRefundActionService;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Executes the real service/repository composition over a strict PDO double.
 * Gateway cases use the event-writer interface backed by that same test state.
 * The doubles model transactions, savepoints and selected SQL results only:
 * these tests do not establish MySQL locking, SQL syntax or hosting behaviour.
 */
final class ManualRefundTransactionBoundaryTest
{
    public function testOwnedTransactionPersistsRefundAndCompleteProvenance(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $result = $this->service($db)->registerByUuid($db, $db::INVOICE, $this->input());
        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::same($db::INVOICE, $result['uuid_factura']);
        Assert::same('A2026/28', $result['num_visible']);
        Assert::same('REFUND|REF:UC028-RETURN-1', $result['payment_idempotency_key']);
        Assert::same([2, 2, 1, 3, 2, 'PARTIALLY_REFUNDED'], $db->summary());
        Assert::same([1, 1, 0, false], $db->transactionSummary());
        Assert::same([], $db->savepoints);
    }

    public function testVisibleInvoiceNumberUsesTheSameAtomicComposition(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $result = $this->service($db)->registerByNumVisible($db, 'A2026/28', $this->input());
        Assert::same($db::INVOICE, $result['uuid_factura']);
        Assert::same([2, 2, 1, 3, 2, 'PARTIALLY_REFUNDED'], $db->summary());
    }

    public function testExternalTransactionRemainsOwnedByCallerOnSuccess(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $db->beginTransaction();
        $db->state['unrelated'][] = 'before-refund';
        $this->service($db)->registerByUuid($db, $db::INVOICE, $this->input());
        Assert::same([1, 0, 0, true], $db->transactionSummary());
        Assert::same(['before-refund'], $db->state['unrelated']);
        Assert::same([], $db->savepoints);
        $db->rollBack();
        Assert::same([1, 1, 0, 2, 0, 'PAID'], $db->summary());
        Assert::same([], $db->state['unrelated']);
    }

    public function testExternalFundReadFailureCannotLeaveRefundAfterCallerCommit(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $db->failure = 'fund-read';
        $this->assertExternalFailurePreservesState($db, 'injected fund read failure');
    }

    public function testOwnedFundReadFailureRollsBackWholeRefund(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $before = $db->state;
        $db->failure = 'fund-read';
        $error = Assert::throws(\RuntimeException::class, fn () =>
            $this->service($db)->registerByUuid($db, $db::INVOICE, $this->input())
        );
        Assert::same('injected fund read failure', $error->getMessage());
        Assert::same($before, $db->state);
        Assert::same([1, 0, 1, false], $db->transactionSummary());
    }

    public function testExternalFundInsertFailureCannotLeavePaymentOrReceiptClaim(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $db->failure = 'fund-write';
        $this->assertExternalFailurePreservesState($db, 'injected fund insert failure');
    }

    public function testPartialProvenanceWriteIsRolledBackWithRefund(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $db->failure = 'second-provenance';
        $this->assertExternalFailurePreservesState($db, 'injected second provenance failure');
        Assert::same(2, $db->provenanceInsertAttempts);
    }

    public function testInsufficientSameInvoiceFundsUndoPartialProvenance(): void
    {
        $db = new ManualRefundBoundaryPdo();
        // Global funds remain 100 EUR, but only the first 20 EUR lot belongs
        // to the refunded invoice. The real provenance policy must reject 40.
        $db->state['funds'][$db::SOURCE_TWO]['UUID_FACTURA'] =
            '99999999-9999-4999-8999-999999999999';
        $this->assertExternalFailurePreservesState(
            $db,
            'Refund has insufficient unconsumed funds from the same source invoice; review other payer or transfer',
            SifException::class
        );
        Assert::same(1, $db->provenanceInsertAttempts);
    }

    public function testEquivalentReplayKeepsOneRefundAndItsOriginalProvenance(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $service = $this->service($db);
        $first = $service->registerByUuid($db, $db::INVOICE, $this->input());
        $before = $db->state;
        $second = $service->registerByUuid($db, $db::INVOICE, $this->input());
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($before, $db->state);
        Assert::same(1, $db->paymentInsertAttempts);
    }

    public function testReplayProvenanceRepairFailurePreservesExistingRefund(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $service = $this->service($db);
        $first = $service->registerByUuid($db, $db::INVOICE, $this->input());
        // Historical row without its provenance: a retry may attempt repair,
        // but a failed repair cannot retain only its first source allocation.
        $db->state['provenance'] = [];
        $db->provenanceInsertAttempts = 0;
        $db->failure = 'second-provenance';
        $this->assertExternalFailurePreservesState($db, 'injected second provenance failure');
        Assert::same(1, count(array_filter($db->state['payments'], static fn (array $row): bool =>
            $row['TIPUS_MOVIMENT'] === 'REFUND'
        )));
        Assert::same('REFUND', $db->state['payments'][$first['uuid_payment']]['TIPUS_MOVIMENT']);
        Assert::same([], $db->state['provenance']);
    }

    public function testDifferentKeyWithSameExternalReceiptReusesRefundAndProvenance(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $service = $this->service($db);
        $first = $service->registerByUuid($db, $db::INVOICE, $this->input());
        $before = $db->state;
        $input = $this->input();
        $input['idempotency_key'] = 'REFUND|OTHER-KEY|SAME-EXTERNAL-RETURN';
        $second = $service->registerByUuid($db, $db::INVOICE, $input);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(true, $second['reconciled_existing']);
        Assert::same($input['idempotency_key'], $second['payment_idempotency_key']);
        Assert::same($before, $db->state);
        Assert::same(1, $db->paymentInsertAttempts);
    }

    public function testExternalReceiptReuseRepairFailurePreservesCallerAndOriginalRefund(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $service = $this->service($db);
        $first = $service->registerByUuid($db, $db::INVOICE, $this->input());
        $db->state['provenance'] = [];
        $db->provenanceInsertAttempts = 0;
        $db->failure = 'second-provenance';
        $input = $this->input();
        $input['idempotency_key'] = 'REFUND|REPAIR-KEY|SAME-EXTERNAL-RETURN';
        $this->assertExternalFailurePreservesState(
            $db, 'injected second provenance failure', \RuntimeException::class, $input
        );
        Assert::same('REFUND', $db->state['payments'][$first['uuid_payment']]['TIPUS_MOVIMENT']);
        Assert::same(1, $db->paymentInsertAttempts);
        Assert::same(2, $db->provenanceInsertAttempts);
        Assert::same([], $db->state['provenance']);
    }

    public function testLegacyWithoutEnrollmentUsesExistingCallerTransaction(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $db->beginTransaction();
        $db->state['unrelated'][] = 'caller-work';
        $input = $this->input();
        unset($input['source_enrollment_id']);
        $result = $this->service($db)->registerByUuid($db, $db::INVOICE, $input);
        Assert::same(true, $result['ok']);
        Assert::same([1, 0, 0, true], $db->transactionSummary());
        Assert::same([2, 2, 1, 2, 0, 'PARTIALLY_REFUNDED'], $db->summary());
        $db->commit();
        Assert::same(['caller-work'], $db->state['unrelated']);
    }

    public function testLegacyWithoutEnrollmentWritesOnlyToSuppliedConnection(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $other = new ManualRefundBoundaryPdo();
        $otherBefore = $other->state;
        $input = $this->input();
        unset($input['source_enrollment_id']);
        $this->service($other)->registerByUuid($db, $db::INVOICE, $input);
        Assert::same([2, 2, 1, 2, 0, 'PARTIALLY_REFUNDED'], $db->summary());
        Assert::same($otherBefore, $other->state);
        Assert::same([0, 0, 0, false], $other->transactionSummary());
    }

    public function testRefusedBeginDoesNotInvokeWriterOrReturnSuccess(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $before = $db->state;
        $db->refuseBegin = true;
        Assert::throws(SifException::class, fn () =>
            $this->service($db)->registerByUuid($db, $db::INVOICE, $this->input()), 503
        );
        Assert::same($before, $db->state);
        Assert::same(0, $db->paymentInsertAttempts);
        Assert::same([1, 0, 0, false], $db->transactionSummary());
    }

    public function testRefusedCommitDoesNotReturnSuccessAndCleansActiveTransaction(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $before = $db->state;
        $db->refuseCommit = true;
        Assert::throws(SifException::class, fn () =>
            $this->service($db)->registerByUuid($db, $db::INVOICE, $this->input()), 503
        );
        Assert::same($before, $db->state);
        Assert::same([1, 1, 1, false], $db->transactionSummary());
        Assert::same(1, $db->paymentInsertAttempts);
    }

    public function testLostCommitAcknowledgementDoesNotRepeatTheWriter(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $db->refuseCommit = true;
        $db->endTransactionOnRefusedCommit = true;
        Assert::throws(SifException::class, fn () =>
            $this->service($db)->registerByUuid($db, $db::INVOICE, $this->input()), 503
        );
        // This explicitly models durable COMMIT with lost acknowledgement.
        // The service must report uncertainty, never rerun or claim rollback.
        Assert::same([1, 1, 0, false], $db->transactionSummary());
        Assert::same(1, $db->paymentInsertAttempts);
        Assert::same([2, 2, 1, 3, 2, 'PARTIALLY_REFUNDED'], $db->summary());
    }

    public function testAuditedWrapperSuccessAndReplayKeepExactRequestTerminalPairs(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $writer = new ManualRefundBoundaryEventWriter();
        $service = $this->auditedService($db, $writer);
        $first = $service->registerByUuid($this->audit('first'), $db::INVOICE, $this->input());
        $second = $service->registerByUuid($this->audit('replay'), $db::INVOICE, $this->input());
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same([2, 2, 1, 3, 2, 'PARTIALLY_REFUNDED'], $db->summary());
        Assert::same(['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'REUSED'],
            array_column($db->state['audit_events'], 'result'));
        $this->assertAuditPair($db->state['audit_events'][0], $db->state['audit_events'][1], 'first');
        $this->assertAuditPair($db->state['audit_events'][2], $db->state['audit_events'][3], 'replay');
        foreach ([1, 3] as $index) {
            Assert::same($first['uuid_payment'], $db->state['audit_events'][$index]['uuid_payment']);
            Assert::same('REFUND|REF:UC028-RETURN-1',
                $db->state['audit_events'][$index]['payment_idempotency_key']);
            Assert::same(true, $db->state['audit_events'][$index]['written_in_transaction']);
        }
        Assert::same([2, 2, 0, false], $db->transactionSummary());
    }

    public function testAuditedWrapperProvenanceFailurePreservesRequestedFailedOnly(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $before = $db->summary();
        $db->failure = 'second-provenance';
        $writer = new ManualRefundBoundaryEventWriter();
        $error = Assert::throws(\RuntimeException::class, fn () =>
            $this->auditedService($db, $writer)->registerByUuid(
                $this->audit('fund-failure'), $db::INVOICE, $this->input()
            )
        );
        Assert::same('injected second provenance failure', $error->getMessage());
        Assert::same($before, $db->summary());
        Assert::same(['REQUESTED', 'FAILED'], array_column($db->state['audit_events'], 'result'));
        $this->assertAuditPair($db->state['audit_events'][0], $db->state['audit_events'][1], 'fund-failure');
        Assert::same(false, $db->state['audit_events'][1]['written_in_transaction']);
        Assert::same([1, 0, 1, false], $db->transactionSummary());
        Assert::same(2, $db->provenanceInsertAttempts);
    }

    public function testAuditedWrapperTerminalFailureRollsBackEconomicAndSuccessWrites(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $before = $db->summary();
        $writer = new ManualRefundBoundaryEventWriter();
        $writer->failSuccessTerminal = true;
        $error = Assert::throws(\RuntimeException::class, fn () =>
            $this->auditedService($db, $writer)->registerByUuid(
                $this->audit('terminal-failure'), $db::INVOICE, $this->input()
            )
        );
        Assert::same('injected terminal success failure', $error->getMessage());
        Assert::same($before, $db->summary());
        // The seam wrote a SUCCEEDED row before throwing: the gateway's
        // owning transaction must remove that row together with the refund.
        Assert::same(['REQUESTED', 'SUCCEEDED', 'FAILED'], $writer->attempts);
        Assert::same(['REQUESTED', 'FAILED'], array_column($db->state['audit_events'], 'result'));
        $this->assertAuditPair($db->state['audit_events'][0], $db->state['audit_events'][1], 'terminal-failure');
        Assert::same(false, $db->state['audit_events'][1]['written_in_transaction']);
        Assert::same([1, 0, 1, false], $db->transactionSummary());
        Assert::same(1, $db->paymentInsertAttempts);
        Assert::same(2, $db->provenanceInsertAttempts);
    }

    public function testManualAuditedRedsysRejectsDeclaredProviderBooleansBeforeMoney(): void
    {
        foreach (['REDSYS', ' redsys ', 'ReDsYs'] as $method) {
            $db = new ManualRefundBoundaryPdo();
            $before = $db->state;
            $writer = new ManualRefundBoundaryEventWriter();
            $input = $this->input();
            $input['method'] = $method;
            $input['provider_verified'] = true;
            $input['refund_confirmed'] = true;
            $error = Assert::throws(SifException::class, fn () =>
                $this->auditedService($db, $writer)->registerByUuid(
                    $this->audit('redsys-declared'), $db::INVOICE, $input
                ), 409
            );
            Assert::stringContainsString('authoritative provider evidence', $error->getMessage());
            Assert::same(['REQUESTED', 'REJECTED'], array_column($db->state['audit_events'], 'result'));
            $this->assertAuditPair($db->state['audit_events'][0], $db->state['audit_events'][1], 'redsys-declared');
            $before['audit_events'] = $db->state['audit_events'];
            Assert::same($before, $db->state);
            Assert::same(0, $db->paymentInsertAttempts);
            Assert::same(0, $db->provenanceInsertAttempts);
        }
    }

    public function testManualAuditedRedsysHistoricalReplayIsRejectedWithoutAlteringHistory(): void
    {
        $db = new ManualRefundBoundaryPdo();
        $input = $this->input();
        $input['method'] = 'REDSYS';
        // Seed through the generic service to represent an existing historical
        // REFUND. Its presence is deliberately not treated as provider evidence.
        $first = $this->service($db)->registerByUuid($db, $db::INVOICE, $input);
        $before = $db->state;
        $writer = new ManualRefundBoundaryEventWriter();
        $input['provider_verified'] = true;
        $input['refund_confirmed'] = true;
        Assert::throws(SifException::class, fn () =>
            $this->auditedService($db, $writer)->registerByUuid(
                $this->audit('redsys-history'), $db::INVOICE, $input
            ), 409
        );
        Assert::same(['REQUESTED', 'REJECTED'], array_column($db->state['audit_events'], 'result'));
        $this->assertAuditPair($db->state['audit_events'][0], $db->state['audit_events'][1], 'redsys-history');
        $before['audit_events'] = $db->state['audit_events'];
        Assert::same($before, $db->state);
        Assert::same('REDSYS', $db->state['payments'][$first['uuid_payment']]['METODE']);
        Assert::same(1, $db->paymentInsertAttempts);
        Assert::same(2, $db->provenanceInsertAttempts);
    }

    public function testManualAuditedRejectsNonStringMethodWithoutCastingObject(): void
    {
        $stringable = new class implements \Stringable {
            public int $casts = 0;
            public function __toString(): string
            {
                ++$this->casts;
                return 'REDSYS';
            }
        };
        foreach ([$stringable, 42, true, ['REDSYS']] as $method) {
            $db = new ManualRefundBoundaryPdo();
            $before = $db->state;
            $writer = new ManualRefundBoundaryEventWriter();
            $input = $this->input();
            $input['method'] = $method;
            Assert::throws(SifException::class, fn () =>
                $this->auditedService($db, $writer)->registerByUuid(
                    $this->audit('method-type'), $db::INVOICE, $input
                ), 422
            );
            Assert::same(0, $stringable->casts);
            Assert::same(['REQUESTED', 'REJECTED'], array_column($db->state['audit_events'], 'result'));
            $this->assertAuditPair($db->state['audit_events'][0], $db->state['audit_events'][1], 'method-type');
            $before['audit_events'] = $db->state['audit_events'];
            Assert::same($before, $db->state);
            Assert::same(0, $db->paymentInsertAttempts);
            Assert::same(0, $db->provenanceInsertAttempts);
        }
    }

    private function auditedService(
        ManualRefundBoundaryPdo $db,
        ManualRefundBoundaryEventWriter $writer
    ): ManualRefundActionService {
        return new ManualRefundActionService(
            new PaymentActionGateway($db, new TransactionRunner($db), $writer),
            $this->service($db)
        );
    }

    private function audit(string $suffix): array
    {
        return [
            'request_id' => 'uc028-request-' . $suffix,
            'correlation_id' => 'uc028-correlation-' . $suffix,
            'source_environment' => 'TEST',
            'source_channel' => 'CLI',
            'actor_type' => 'HUMAN',
            'actor_id' => 'synthetic-uc028-operator',
            'actor_role' => 'GESTIO',
            'reason_code' => 'REFUND_DECISION',
        ];
    }

    private function assertAuditPair(array $requested, array $terminal, string $suffix): void
    {
        foreach ([$requested, $terminal] as $event) {
            Assert::matchesRegularExpression(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $event['uuid_event']
            );
            Assert::same('LINK_REFUND', $event['action']);
            Assert::same('uc028-request-' . $suffix, $event['request_id']);
            Assert::same('uc028-correlation-' . $suffix, $event['correlation_id']);
        }
        Assert::notSame($requested['uuid_event'], $terminal['uuid_event']);
        Assert::same(false, $requested['is_terminal']);
        Assert::same(true, $terminal['is_terminal']);
        Assert::same(false, $requested['written_in_transaction']);
        Assert::same(null, $requested['changeset']['_uc086']['request_event_uuid']);
        Assert::same($requested['uuid_event'], $terminal['changeset']['_uc086']['request_event_uuid']);
    }

    private function assertExternalFailurePreservesState(
        ManualRefundBoundaryPdo $db,
        string $message,
        string $exceptionClass = \RuntimeException::class,
        ?array $input = null
    ): void {
        $db->beginTransaction();
        $db->state['unrelated'][] = 'before-refund';
        $before = $db->state;
        $summary = $db->summary();
        $error = Assert::throws($exceptionClass, fn () =>
            $this->service($db)->registerByUuid($db, $db::INVOICE, $input ?? $this->input())
        );
        Assert::same($message, $error->getMessage());
        Assert::same(true, $db->inTransaction());
        $db->state['unrelated'][] = 'after-caught-failure';
        $before['unrelated'][] = 'after-caught-failure';
        $db->commit();
        Assert::same($summary, $db->summary());
        Assert::same($before, $db->state);
        Assert::same([], $db->savepoints);
    }

    private function service(ManualRefundBoundaryPdo $runnerDb): ManualRefundService
    {
        return new ManualRefundService(
            new ManualPaymentInvoiceRepository(),
            new ManualRefundPayloadBuilder(),
            new PaymentService(
                new TransactionRunner($runnerDb),
                new PaymentPayloadValidator(),
                new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
            ),
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
    }

    private function input(): array
    {
        return [
            'amount' => '40.00',
            'movement_date' => '2026-10-01 10:00:00',
            'reference' => 'UC028-RETURN-1',
            'bank' => 'SYNTHETIC-TEST-BANK',
            'source_enrollment_id' => 28,
            'correlation_id' => 'UC028-ATOMIC-TEST',
        ];
    }
}

/** SQL is deliberately whitelisted; an unexpected query fails this test. */
final class ManualRefundBoundaryPdo extends \PDO
{
    public const INVOICE = '11111111-1111-4111-8111-111111111111';
    public const CHARGE = '22222222-2222-4222-8222-222222222222';
    public const SOURCE_ONE = '33333333-3333-4333-8333-333333333333';
    public const SOURCE_TWO = '44444444-4444-4444-8444-444444444444';
    public array $state;
    public array $savepoints = [];
    public array $transactionCalls = ['begin' => 0, 'commit' => 0, 'rollback' => 0];
    public ?string $failure = null;
    public bool $refuseBegin = false;
    public bool $refuseCommit = false;
    public bool $endTransactionOnRefusedCommit = false;
    public int $provenanceInsertAttempts = 0;
    public int $paymentInsertAttempts = 0;
    private bool $active = false;
    private array $transactionStart = [];

    public function __construct()
    {
        $this->state = [
            'invoice' => ['UUID_FACTURA' => self::INVOICE, 'NUM_VISIBLE' => 'A2026/28',
                'TOTAL' => '100.00', 'ESTAT_COBRAMENT' => 'PAID'],
            'payments' => [self::CHARGE => ['UUID_PAYMENT' => self::CHARGE,
                'IDEMPOTENCY_KEY' => 'SYNTHETIC-CHARGE', 'TIPUS_MOVIMENT' => 'CHARGE',
                'IMPORT' => '100.00', 'ESTAT' => 'CONFIRMED']],
            'allocations' => [['UUID_PAYMENT' => self::CHARGE, 'UUID_FACTURA' => self::INVOICE,
                'IMPORT_ASSIGNAT' => '100.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT']],
            'claims' => [], 'funds' => [], 'provenance' => [], 'unrelated' => [], 'audit_events' => [],
        ];
        foreach ([self::SOURCE_ONE => '20.00', self::SOURCE_TWO => '80.00'] as $uuid => $amount) {
            $this->state['funds'][$uuid] = [
                'ID' => count($this->state['funds']) + 1, 'UUID_MOVEMENT' => $uuid,
                'IDEMPOTENCY_KEY' => 'SYNTHETIC-SOURCE-' . $uuid, 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
                'ORDRE' => 1, 'UUID_PAYMENT' => self::CHARGE, 'UUID_CREDIT' => null,
                'UUID_FACTURA' => self::INVOICE, 'ID_FACTURA_LINIA' => 28,
                'ID_INSC_ORIGEN' => null, 'ID_INSC_DESTI' => 28, 'IMPORT' => $amount,
                'CURRENCY' => 'EUR', 'UUID_OPERATION' => null, 'CORRELATION_ID' => 'SOURCE',
                'REVERSES_UUID_MOVEMENT' => null, 'NOTES' => null,
                'SOURCE_UUID_FACTURA' => null, 'DESTINATION_UUID_FACTURA' => null,
            ];
        }
    }

    public function beginTransaction(): bool
    {
        ++$this->transactionCalls['begin'];
        if ($this->active) throw new \RuntimeException('nested BEGIN on caller transaction');
        if ($this->refuseBegin) return false;
        $this->transactionStart = $this->state;
        return $this->active = true;
    }

    public function commit(): bool
    {
        ++$this->transactionCalls['commit'];
        if (!$this->active) throw new \RuntimeException('COMMIT outside transaction');
        if ($this->refuseCommit && !$this->endTransactionOnRefusedCommit) return false;
        $this->active = false;
        $this->savepoints = [];
        return !$this->refuseCommit;
    }

    public function rollBack(): bool
    {
        ++$this->transactionCalls['rollback'];
        if (!$this->active) throw new \RuntimeException('ROLLBACK outside transaction');
        $this->state = $this->transactionStart;
        $this->savepoints = [];
        $this->active = false;
        return true;
    }

    public function inTransaction(): bool { return $this->active; }

    public function exec(string $statement): int|false
    {
        if (!$this->active) throw new \RuntimeException('savepoint outside transaction');
        if (preg_match('/^SAVEPOINT ([a-zA-Z0-9_]+)$/D', $statement, $m)) {
            $this->savepoints[$m[1]] = $this->state;
        } elseif (preg_match('/^ROLLBACK TO SAVEPOINT ([a-zA-Z0-9_]+)$/D', $statement, $m)) {
            if (!isset($this->savepoints[$m[1]])) throw new \RuntimeException('missing rollback savepoint');
            $this->state = $this->savepoints[$m[1]];
        } elseif (preg_match('/^RELEASE SAVEPOINT ([a-zA-Z0-9_]+)$/D', $statement, $m)) {
            if (!isset($this->savepoints[$m[1]])) throw new \RuntimeException('missing release savepoint');
            unset($this->savepoints[$m[1]]);
        } else {
            throw new \RuntimeException('Unexpected SQL exec: ' . $statement);
        }
        return 0;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $statement = $this->prepare($query);
        $statement->execute();
        return $statement;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new ManualRefundBoundaryStatement($this, trim((string) preg_replace('/\s+/', ' ', $query)));
    }

    public function summary(): array
    {
        return [count($this->state['payments']), count($this->state['allocations']),
            count($this->state['claims']), count($this->state['funds']),
            count($this->state['provenance']), $this->state['invoice']['ESTAT_COBRAMENT']];
    }

    public function transactionSummary(): array
    {
        return [$this->transactionCalls['begin'], $this->transactionCalls['commit'],
            $this->transactionCalls['rollback'], $this->active];
    }

    public function executeSql(string $sql, array $p): array
    {
        if (preg_match('/^(?:INSERT|UPDATE|DELETE) /D', $sql) && !$this->active) {
            throw new \RuntimeException('write outside transaction in UC028 PDO double');
        }
        if ($sql === 'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=? ORDER BY ID FOR UPDATE') {
            $rows = $this->filter('funds', static fn ($r) => $r['ID_INSC_DESTI'] === $p[0] || $r['ID_INSC_ORIGEN'] === $p[1]);
            usort($rows, static fn ($a, $b) => $a['ID'] <=> $b['ID']);
            return array_map(static fn ($r) => ['UUID_MOVEMENT' => $r['UUID_MOVEMENT']], $rows);
        }
        // The invoice in this fixture has no grouped UC004 key.
        if (str_starts_with($sql, 'SELECT l.SOURCE_TYPE,l.SOURCE_ID,f.IDEMPOTENCY_KEY FROM factura_linia l JOIN factura f')) return [];
        if ($sql === 'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?') {
            return $p === [self::INVOICE] ? [['IDEMPOTENCY_KEY' => 'SYNTHETIC-ORDINARY']] : [];
        }
        if (str_starts_with($sql, 'SELECT TABLE_NAME FROM information_schema.VIEWS ')
            || str_starts_with($sql, 'SELECT TABLE_NAME FROM information_schema.TABLES ')) return [];
        if (str_starts_with($sql, 'SELECT * FROM factura WHERE ')) {
            $column = str_contains($sql, 'NUM_VISIBLE =') ? 'NUM_VISIBLE' : 'UUID_FACTURA';
            return $this->state['invoice'][$column] === $p[0] ? [$this->state['invoice']] : [];
        }
        if (str_starts_with($sql, 'SELECT * FROM payment_transaction WHERE IDEMPOTENCY_KEY')) {
            return $this->filter('payments', static fn (array $r): bool => $r['IDEMPOTENCY_KEY'] === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT DISTINCT pt.* FROM payment_external_receipt_claim')) {
            $rows = [];
            foreach ($p as $key) {
                if (isset($this->state['claims'][$key])) {
                    $uuid = $this->state['claims'][$key]['UUID_PAYMENT'];
                    $rows[$uuid] = $this->state['payments'][$uuid];
                }
            }
            return array_values($rows);
        }
        if (preg_match('/^SELECT \* FROM payment_transaction WHERE (REFERENCIA_BANCARIA|PROVIDER_REF|DS_ORDER) =/', $sql, $m)) {
            return $this->filter('payments', static fn (array $r): bool => ($r[$m[1]] ?? null) === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT UUID_PAYMENT FROM payment_external_receipt_claim')) {
            return array_map(static fn (array $r): array => ['UUID_PAYMENT' => $r['UUID_PAYMENT']],
                $this->filter('claims', static fn (array $r): bool => in_array($r['RECEIPT_KEY'], $p, true)));
        }
        if (str_starts_with($sql, 'INSERT INTO payment_transaction ')) {
            ++$this->paymentInsertAttempts;
            $keys = ['UUID_PAYMENT', 'IDEMPOTENCY_KEY', 'TIPUS_MOVIMENT', 'METODE', 'SOURCE_CHANNEL',
                'IMPORT', 'DATA_MOVIMENT', 'PROVIDER_REF', 'DS_ORDER', 'IDPAG', 'REFERENCIA_BANCARIA',
                'BANK_NAME', 'PAYLOAD_HASH', 'NOTES'];
            $this->state['payments'][$p[0]] = array_combine($keys, $p)
                + ['PAYLOAD_HASH_VERSION' => 2, 'ESTAT' => 'CONFIRMED'];
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO payment_external_receipt_claim ')) {
            $this->state['claims'][$p[0]] = array_combine(
                ['RECEIPT_KEY', 'RECEIPT_TYPE', 'RECEIPT_VALUE', 'UUID_PAYMENT'], $p);
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO payment_allocation ')) {
            $this->state['allocations'][] = array_combine(
                ['UUID_PAYMENT', 'UUID_FACTURA', 'IMPORT_ASSIGNAT', 'TIPUS_ASSIGNACIO'], $p);
            return [];
        }
        if (str_starts_with($sql, 'SELECT TOTAL FROM factura WHERE UUID_FACTURA')) {
            return $p[0] === self::INVOICE ? [['TOTAL' => $this->state['invoice']['TOTAL']]] : [];
        }
        if (str_starts_with($sql, 'SELECT COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0)')) {
            $sum = 0;
            foreach ($this->state['allocations'] as $row) {
                $payment = $this->state['payments'][$row['UUID_PAYMENT']];
                if ($row['UUID_FACTURA'] === $p[0]
                    && in_array($payment['TIPUS_MOVIMENT'], array_slice($p, 1), true)) {
                    $sum += self::cents($row['IMPORT_ASSIGNAT']);
                }
            }
            return [['sum' => self::amount($sum)]];
        }
        if (str_starts_with($sql, 'UPDATE factura SET ESTAT_COBRAMENT')) {
            $this->state['invoice']['ESTAT_COBRAMENT'] = $p[0];
            return [];
        }
        if (str_starts_with($sql, 'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO FROM payment_allocation')) {
            return $this->filter('allocations', static fn (array $r): bool => $r['UUID_PAYMENT'] === $p[0]);
        }
        if (str_starts_with($sql, 'SELECT UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT')) {
            return isset($this->state['payments'][$p[0]]) ? [$this->state['payments'][$p[0]]] : [];
        }
        if (str_contains($sql, 'FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY =')) {
            if ($this->failure === 'fund-read') throw new \RuntimeException('injected fund read failure');
            return $this->filter('funds', static fn (array $r): bool => $r['IDEMPOTENCY_KEY'] === $p[0]);
        }
        if (str_contains($sql, "FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'REFUND_EXIT'")) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['MOVEMENT_TYPE'] === 'REFUND_EXIT' && $r['UUID_PAYMENT'] === $p[0]
                && $r['UUID_FACTURA'] === $p[1] && $r['ID_INSC_ORIGEN'] === $p[2]
                && $r['IMPORT'] === $p[3] && $r['CURRENCY'] === $p[4]);
        }
        if (str_starts_with($sql, 'SELECT m.ID, m.IMPORT FROM enrollment_fund_movement m')) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['UUID_PAYMENT'] === $p[0] && $r['MOVEMENT_TYPE'] === 'REFUND_EXIT');
        }
        if (str_starts_with($sql, 'SELECT m.ID, m.UUID_MOVEMENT, m.MOVEMENT_TYPE, m.ID_INSC_ORIGEN')) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['ID_INSC_ORIGEN'] === $p[0] || $r['ID_INSC_DESTI'] === $p[1]);
        }
        if (str_starts_with($sql, 'INSERT INTO enrollment_fund_movement (')) {
            if ($this->failure === 'fund-write') throw new \RuntimeException('injected fund insert failure');
            $this->state['funds'][$p[0]] = array_combine(
                ['UUID_MOVEMENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'ORDRE',
                    'UUID_PAYMENT', 'UUID_FACTURA', 'ID_INSC_ORIGEN', 'IMPORT',
                    'CURRENCY', 'UUID_OPERATION', 'CORRELATION_ID', 'NOTES'], $p
            ) + ['ID' => count($this->state['funds']) + 1, 'UUID_CREDIT' => null,
                'ID_FACTURA_LINIA' => null, 'ID_INSC_DESTI' => null,
                'REVERSES_UUID_MOVEMENT' => null, 'SOURCE_UUID_FACTURA' => null,
                'DESTINATION_UUID_FACTURA' => null];
            return [];
        }
        if (str_starts_with($sql, 'SELECT ID FROM enrollment_fund_movement WHERE UUID_MOVEMENT')) {
            return isset($this->state['funds'][$p[0]]) ? [['ID' => $this->state['funds'][$p[0]]['ID']]] : [];
        }
        if (str_contains($sql, 'FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN = ? AND ID <= ?')) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['ID_INSC_ORIGEN'] === $p[0] && $r['ID'] <= $p[1]);
        }
        if (str_starts_with($sql, 'SELECT p.ID, p.UUID_MOVEMENT, p.UUID_SOURCE_MOVEMENT,')) {
            return array_map(function (array $r): array {
                $s = $this->state['funds'][$r['UUID_SOURCE_MOVEMENT']];
                return $r + ['SOURCE_LEDGER_ID' => $s['ID'],
                    'SOURCE_MOVEMENT_TYPE' => $s['MOVEMENT_TYPE'],
                    'SOURCE_ID_INSC_DESTI' => $s['ID_INSC_DESTI'],
                    'SOURCE_CURRENCY' => $s['CURRENCY'], 'SOURCE_UUID_PAYMENT' => $s['UUID_PAYMENT'],
                    'SOURCE_UUID_CREDIT' => $s['UUID_CREDIT'], 'SOURCE_UUID_FACTURA' => $s['UUID_FACTURA'],
                    'SOURCE_DESTINATION_UUID_FACTURA' => $s['DESTINATION_UUID_FACTURA'], 'SOURCE_REVERSED' => 0];
            }, $this->filter('provenance', static fn (array $r): bool => $r['UUID_MOVEMENT'] === $p[0]));
        }
        if (str_contains($sql, 'FROM enrollment_fund_movement WHERE ID < ? AND CURRENCY = ?')) {
            return $this->filter('funds', static fn (array $r): bool =>
                $r['ID'] < $p[0] && $r['CURRENCY'] === $p[1] && $r['ID_INSC_DESTI'] === $p[2]);
        }
        if (str_starts_with($sql, 'SELECT COALESCE(SUM(p.IMPORT), 0)')) {
            $sum = 0;
            foreach ($this->state['provenance'] as $r) {
                if ($r['UUID_SOURCE_MOVEMENT'] === $p[0]) $sum += self::cents($r['IMPORT']);
            }
            return [['sum' => self::amount($sum)]];
        }
        if (str_starts_with($sql, 'INSERT INTO enrollment_fund_movement_provenance ')) {
            ++$this->provenanceInsertAttempts;
            if ($this->failure === 'second-provenance' && $this->provenanceInsertAttempts === 2) {
                throw new \RuntimeException('injected second provenance failure');
            }
            $this->state['provenance'][] = array_combine(
                ['UUID_MOVEMENT', 'UUID_SOURCE_MOVEMENT', 'RELATION_TYPE', 'ORDRE', 'IMPORT'], $p
            ) + ['ID' => count($this->state['provenance']) + 1];
            return [];
        }
        throw new \RuntimeException('Unexpected SQL in UC028 PDO double: ' . $sql);
    }

    private function filter(string $table, callable $predicate): array
    {
        return array_values(array_filter($this->state[$table], $predicate));
    }

    private static function cents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

final class ManualRefundBoundaryStatement extends \PDOStatement
{
    private array $rows = [];
    private int $cursor = 0;

    public function __construct(private ManualRefundBoundaryPdo $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        $this->cursor = 0;
        $this->rows = $this->db->executeSql($this->sql, $params ?? []);
        return true;
    }

    public function closeCursor(): bool { $this->cursor = count($this->rows); return true; }
    public function errorCode(): ?string { return '00000'; }
    public function rowCount(): int { return str_starts_with($this->sql, 'INSERT INTO ') ? 1 : count($this->rows); }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[$this->cursor++] ?? false;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = array_slice($this->rows, $this->cursor);
        $this->cursor = count($this->rows);
        return $mode === \PDO::FETCH_COLUMN
            ? array_map(static fn (array $row): mixed => array_values($row)[0], $rows) : $rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->rows[$this->cursor++] ?? null;
        return $row === null ? false : (array_values($row)[$column] ?? false);
    }
}

/** Only the event persistence interface is substituted; gateway/attempt are real. */
final class ManualRefundBoundaryEventWriter implements PaymentActionEventWriter
{
    public bool $failSuccessTerminal = false;
    public array $attempts = [];

    public function append(\PDO $db, array $event): string
    {
        if (!$db instanceof ManualRefundBoundaryPdo) {
            throw new \LogicException('UC028 event writer requires its transactional PDO double');
        }
        $this->attempts[] = $event['result'];
        $uuid = (new UuidGenerator())->generate();
        $db->state['audit_events'][] = $event + [
            'uuid_event' => $uuid,
            'written_in_transaction' => $db->inTransaction(),
        ];
        if ($this->failSuccessTerminal && $event['result'] === 'SUCCEEDED') {
            throw new \RuntimeException('injected terminal success failure');
        }
        return $uuid;
    }
}
