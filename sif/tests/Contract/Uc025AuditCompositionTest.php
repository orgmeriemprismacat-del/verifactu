<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Contract;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\TpvReconciliationRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\TpvReconciliationService;
use Prisma\Sif\Tests\Support\Assert;

/** Composition against the exact UC086 dependency selected by the test runner. */
final class Uc025AuditCompositionTest
{
    public function testAuditedReconciliationKeepsOneCausalTerminalAfterRetry(): void
    {
        $db = $this->database();
        $db->failureCode = 1213;
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator()));
        $result = $gateway->runService($this->context(), fn (TransactionRunner $runner) => $this->reconcile($db, $runner));
        Assert::same(true, $result['ok']);
        $events = $db->query('SELECT UUID_EVENT, CAUSATION_ID, RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(2, count($events));
        Assert::same('REQUESTED', $events[0]['RESULT']);
        Assert::same('SUCCEEDED', $events[1]['RESULT']);
        Assert::same($events[0]['UUID_EVENT'], $events[1]['CAUSATION_ID']);
    }

    public function testAuditedCommitFailureDoesNotRetryAndRecordsFailure(): void
    {
        $db = $this->database();
        $db->failCommit = true;
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator()));
        Assert::throws(\PDOException::class, fn () => $gateway->runService($this->context(),
            fn (TransactionRunner $runner) => $this->reconcile($db, $runner)));
        Assert::same(1, $db->begins);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM reconciliation_run')->fetchColumn());
        $results = $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same(['REQUESTED', 'FAILED'], $results);
    }

    private function reconcile(Uc025MemoryPdo $db, TransactionRunner $runner): array
    {
        return (new TpvReconciliationService($runner, new TpvReconciliationRepository(new UuidGenerator())))->reconcile(
            str_repeat('a', 64), 'audited', 'operator', 'audit-corr',
            [['ds_order' => '001', 'movement_type' => 'CHARGE', 'amount' => '1.00']]
        );
    }

    private function context(): array
    {
        return ['request_id' => 'request-025', 'correlation_id' => 'audit-corr', 'action' => 'RECONCILE',
            'source_environment' => 'TEST', 'source_channel' => 'RECONCILIATION',
            'actor_type' => 'PROCESS', 'actor_id' => 'operator', 'actor_role' => 'FINANCE',
            'occurred_at' => '2026-10-16 12:00:00'];
    }

    private function database(): Uc025MemoryPdo
    {
        $db = new Uc025MemoryPdo();
        $db->exec('CREATE TABLE payment_action_event (ID INTEGER PRIMARY KEY, UUID_EVENT TEXT,
            UUID_PAYMENT TEXT, PAYMENT_IDEMPOTENCY_KEY TEXT, REQUEST_ID TEXT, CORRELATION_ID TEXT,
            CAUSATION_ID TEXT, ACTION TEXT, RESULT TEXT, IS_TERMINAL INTEGER, SOURCE_ENVIRONMENT TEXT,
            SOURCE_CHANNEL TEXT, ACTOR_TYPE TEXT, ACTOR_ID TEXT, ACTOR_ROLE TEXT, REASON_CODE TEXT,
            BEFORE_HASH TEXT, AFTER_HASH TEXT, CHANGESET_JSON TEXT, ERROR_CODE TEXT, OCCURRED_AT TEXT)');
        return $db;
    }
}
