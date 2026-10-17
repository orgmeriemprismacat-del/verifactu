<?php
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\CommitOutcomeUnknownException;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Tests\Support\Assert;

require_once __DIR__ . '/PaymentActionGatewayTransactionTest.php';

final class PaymentActionServiceAuditTest
{
    public function testOwnedTransactionHasTerminalBeforeCommitWithoutNestedBegin(): void
    {
        $db = new GatewayMemoryPdo();
        $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $result = $gateway->runService(self::context(), static fn (TransactionRunner $tx): array =>
            $tx->run(static function (\PDO $db): array {
                $db->balance = 42;
                return ['uuid_run' => 'run-1', 'items' => ['secret bank data']];
            }));
        Assert::same('run-1', $result['uuid_run']);
        Assert::same(42, $db->balance);
        Assert::same([false, true], $events->active);
        Assert::same('event-1', $events->events[1]['causation_id']);
        Assert::same('run-1', $events->events[1]['changeset']['uuid_run']);
        Assert::same(false, isset($events->events[1]['changeset']['items']));
    }

    public function testServiceTerminalFailureRollsBackAndPreservesCausalFailure(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $events->failTerminal = true;
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        Assert::throws(\DomainException::class, static fn () => $gateway->runService(self::context(),
            static fn (TransactionRunner $tx): array => $tx->run(static function (\PDO $db): array {
                $db->balance = 42; return ['uuid_run' => 'run-2'];
            })));
        Assert::same(0, $db->balance);
        Assert::same(['REQUESTED', 'FAILED'], array_column($events->events, 'result'));
        Assert::same('event-1', $events->events[1]['causation_id']);
        Assert::same([false, false], $events->active);
    }

    public function testValidationBeforeServiceTransactionStillGetsFailure(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $original = new \DomainException('invalid service input');
        $caught = Assert::throws(\DomainException::class, static fn () => $gateway->runService(self::context(),
            static function () use ($original): never { throw $original; }));
        Assert::same($original, $caught);
        Assert::same(['REQUESTED', 'FAILED'], array_column($events->events, 'result'));
        Assert::same([false, false], $events->active);
    }

    public function testReusedRequestIdentifiersHaveSeparateCausalPairs(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        for ($i = 0; $i < 2; ++$i) {
            $gateway->run(self::context(), static fn (): array => ['idempotency_reused' => true]);
        }
        Assert::same('event-1', $events->events[1]['causation_id']);
        Assert::same('event-3', $events->events[3]['causation_id']);
        Assert::same('parent-command', $events->events[0]['causation_id']);
        Assert::same('REQUEST_CAUSE_V1', $events->events[0]['changeset']['payment_audit_contract']);
    }

    public function testNestedBoundaryFailsBeforeRequested(): void
    {
        $db = new GatewayMemoryPdo(); $db->beginTransaction();
        $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        Assert::throws(\LogicException::class, static fn () => $gateway->run(self::context(), static fn () => []));
        Assert::same([], $events->events);
        Assert::same(true, $db->inTransaction());
    }

    public function testServiceCannotReturnWithoutUsingAuditedRunner(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        Assert::throws(\LogicException::class, static fn () => $gateway->runService(self::context(), static fn () => ['ok' => true]));
        Assert::same(['REQUESTED', 'FAILED'], array_column($events->events, 'result'));
    }

    public function testPostCommitFailureDoesNotWriteContradictoryFailedTerminal(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $failure = new \DomainException('postcommit failure');
        $caught = Assert::throws(\DomainException::class, static fn () => $gateway->runService(
            self::context(), static function (TransactionRunner $tx) use ($failure): never {
                $tx->run(static function (\PDO $db): array {
                    $db->balance = 71;
                    return ['uuid_run' => 'run-postcommit'];
                });
                throw $failure;
            }
        ));
        Assert::same($failure, $caught);
        Assert::same(71, $db->balance);
        Assert::same(false, $db->inTransaction());
        Assert::same(['REQUESTED', 'SUCCEEDED'], array_column($events->events, 'result'));
        Assert::same([false, true], $events->active);
    }

    public function testPreviousAfterCommitHookFailureStillPreservesCommittedTerminal(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $failure = new \DomainException('external after-commit hook failed');
        $tx = new TransactionRunner($db, null, static function (\PDO $db, mixed $result) use ($failure): never {
            throw $failure;
        });
        $gateway = new PaymentActionGateway($db, $tx, $events);
        $caught = Assert::throws(\DomainException::class, static fn () => $gateway->runService(
            self::context(), static fn (TransactionRunner $auditedTx): array =>
                $auditedTx->run(static function (\PDO $db): array {
                    $db->balance = 72;
                    return ['uuid_run' => 'run-postcommit-hook'];
                })
        ));
        Assert::same($failure, $caught);
        Assert::same(72, $db->balance);
        Assert::same(false, $db->inTransaction());
        Assert::same(['REQUESTED', 'SUCCEEDED'], array_column($events->events, 'result'));
    }

    public function testDirectRunPostCommitHookFailurePreservesCommittedTerminal(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $failure = new \DomainException('postcommit failure in direct run');
        $tx = new TransactionRunner($db, null, static function (\PDO $db, mixed $result) use ($failure): never {
            throw $failure;
        });
        $gateway = new PaymentActionGateway($db, $tx, $events);
        $caught = Assert::throws(\DomainException::class, static fn () => $gateway->run(
            self::context(), static function (\PDO $db): array {
                $db->balance = 73;
                return ['uuid_run' => 'direct-run'];
            }
        ));
        Assert::same($failure, $caught);
        Assert::same(73, $db->balance);
        Assert::same(false, $db->inTransaction());
        Assert::same(['REQUESTED', 'SUCCEEDED'], array_column($events->events, 'result'));
    }

    public function testUnknownCommitNeverWritesContradictoryFailureForDirectGateway(): void
    {
        $db = new Uc086UnknownCommitPdo(); $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $exception = Assert::throws(CommitOutcomeUnknownException::class, static fn () =>
            $gateway->run(self::context(), static fn (): array => ['uuid_payment' => 'payment-ambiguous']));
        Assert::same(true, $db->attempted);
        Assert::same(true, $db->rolledBack);
        Assert::same(true, $exception->getPrevious() instanceof \RuntimeException);
        Assert::same(false, in_array('FAILED', array_column($events->events, 'result'), true));
        // The fake writer is not transactional. A real rolled-back terminal
        // disappears; no economic outcome can be inferred from these doubles.
    }

    public function testUnknownCommitNeverWritesContradictoryFailureForServiceGateway(): void
    {
        $db = new Uc086UnknownCommitPdo(); $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        Assert::throws(CommitOutcomeUnknownException::class, static fn () =>
            $gateway->runService(self::context(), static fn (TransactionRunner $tx): array =>
                $tx->run(static fn (): array => ['uuid_run' => 'ambiguous-run'])));
        Assert::same(true, $db->attempted);
        Assert::same(false, in_array('FAILED', array_column($events->events, 'result'), true));
    }

    public function testSecondAuditedServiceTransactionIsRejectedBeforeItsCallback(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $secondCallbackRan = false;
        $error = Assert::throws(\LogicException::class, static function () use ($gateway, &$secondCallbackRan): void {
            $gateway->runService(self::context(),
            static function (TransactionRunner $tx) use (&$secondCallbackRan): array {
                $tx->run(static function (\PDO $db): array {
                    $db->balance = 74;
                    return ['uuid_run' => 'first-committed'];
                });
                return $tx->run(static function (\PDO $db) use (&$secondCallbackRan): array {
                    $secondCallbackRan = true;
                    $db->balance = 999;
                    return ['uuid_run' => 'second-never-executed'];
                });
            });
        });
        Assert::stringContainsString('only once', $error->getMessage());
        Assert::same(false, $secondCallbackRan);
        Assert::same(74, $db->balance);
        Assert::same(false, $db->inTransaction());
        Assert::same(['REQUESTED', 'SUCCEEDED'], array_column($events->events, 'result'));
        Assert::same('parent-command', $events->events[0]['causation_id'] ?? null);
        Assert::same('event-1', $events->events[1]['causation_id']);
    }

    public function testSingleUseGuardSurvivesDerivedRunnerHooks(): void
    {
        $db = new GatewayMemoryPdo(); $order = [];
        $runner = (new TransactionRunner($db))
            ->withSingleUse()
            ->withBeforeCommit(static function (\PDO $db, mixed $result) use (&$order): void {
                $order[] = 'before';
            })
            ->withAfterCommit(static function (\PDO $db, mixed $result) use (&$order): void {
                $order[] = 'after';
            });
        $runner->run(static function (\PDO $db) use (&$order): array {
            $order[] = 'operation';
            return ['ok' => true];
        });
        Assert::same(['operation', 'before', 'after'], $order);
        Assert::throws(\LogicException::class, static function () use ($runner, &$order): void {
            $runner->run(static function (\PDO $db) use (&$order): void {
                $order[] = 'second operation';
            });
        });
        Assert::same(['operation', 'before', 'after'], $order);
    }

    private static function context(): array
    {
        return ['request_id' => 'same-request', 'correlation_id' => 'same-correlation',
            'causation_id' => 'parent-command', 'action' => 'RECONCILE',
            'changeset' => ['audit_scope' => 'TPV_RECONCILIATION']];
    }

    public function testFailedBeginNeverRunsOperation(): void
    {
        $db = new class extends \PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return false; }
            public function inTransaction(): bool { return false; }
        };
        $called = false;
        Assert::throws(\RuntimeException::class, static function () use ($db, &$called): void {
            (new TransactionRunner($db))->run(static function () use (&$called): void { $called = true; });
        });
        Assert::same(false, $called);
    }

    public function testGenericReconciliationDoesNotClaimThatNoMoneyWasCreated(): void
    {
        $db = new GatewayMemoryPdo(); $events = new ServiceAuditEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $context = self::context(); unset($context['changeset']);
        $gateway->run($context, static fn () => ['uuid_payment' => 'payment-1']);
        Assert::same(null, $events->events[1]['changeset']);
        Assert::same('payment-1', $events->events[1]['uuid_payment']);
    }

    public function testFailedCommitRollsBackInsteadOfReturningSuccess(): void
    {
        $db = new class extends \PDO {
            public bool $active = false, $rolledBack = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->active = true; return true; }
            public function commit(): bool { return false; }
            public function rollBack(): bool { $this->active = false; $this->rolledBack = true; return true; }
            public function inTransaction(): bool { return $this->active; }
        };
        Assert::throws(\RuntimeException::class, static fn () => (new TransactionRunner($db))->run(static fn () => ['ok' => true]));
        Assert::same(true, $db->rolledBack);
    }
}

final class ServiceAuditEvents implements PaymentActionEventWriter
{
    public array $events = [], $active = [];
    public bool $failTerminal = false;
    public function append(\PDO $db, array $event): string
    {
        if ($this->failTerminal && $event['result'] === 'SUCCEEDED') {
            throw new \DomainException('terminal unavailable');
        }
        $this->events[] = $event; $this->active[] = $db->inTransaction();
        return 'event-' . count($this->events);
    }
}

/** Commit attempt can fail before the client knows whether InnoDB committed. */
final class Uc086UnknownCommitPdo extends \PDO
{
    public bool $attempted = false;
    public bool $rolledBack = false;
    private bool $active = false;
    public function __construct() {}
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function commit(): bool { $this->attempted = true; return false; }
    public function rollBack(): bool { $this->active = false; $this->rolledBack = true; return true; }
    public function inTransaction(): bool { return $this->active; }
}
