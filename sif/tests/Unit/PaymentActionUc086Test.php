<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentActionUc086Test
{
    public function testOuterTransactionIsPreservedAndOperationNeverStarts(): void
    {
        $db = new GatewayMemoryPdo();
        $db->beginTransaction();
        $db->balance = 77;
        $writer = new GatewayMemoryEvents();
        $called = false;
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        Assert::throws(SifException::class, function () use ($gateway, &$called): void {
            $gateway->run([], function () use (&$called): void { $called = true; });
        });
        Assert::same(false, $called);
        Assert::same(true, $db->inTransaction());
        Assert::same(77, $db->balance);
        Assert::same([], $writer->events);
    }

    public function testBusinessRejectionsAreTerminalAndRollback(): void
    {
        foreach ([401, 403, 404, 409, 422] as $code) {
            $db = new GatewayMemoryPdo();
            $writer = new GatewayMemoryEvents();
            $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
            $failure = new SifException('sensitive details never copied', $code);
            try {
                $gateway->run([], static function () use ($db, $failure): void {
                    $db->balance = 100;
                    throw $failure;
                });
                throw new \RuntimeException('Expected rejection');
            } catch (SifException $actual) {
                Assert::same($failure, $actual);
            }
            Assert::same(0, $db->balance);
            Assert::same(['REQUESTED', 'REJECTED'], array_column($writer->events, 'result'));
            Assert::same(true, $writer->events[1]['is_terminal']);
            Assert::same(false, str_contains(json_encode($writer->events), 'sensitive details'));
        }
    }

    public function testEmptyPersistenceReceiptBlocksOperation(): void
    {
        $db = new GatewayMemoryPdo();
        $writer = new class implements PaymentActionEventWriter {
            public function append(\PDO $db, array $event): string { return ''; }
        };
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        $called = false;
        Assert::throws(SifException::class, function () use ($gateway, &$called): void {
            $gateway->run([], function () use (&$called): void { $called = true; });
        });
        Assert::same(false, $called);
        Assert::same(false, $db->inTransaction());
    }

    public function testAuditPhasesUseCurrentUtcOccurrenceTimes(): void
    {
        $db = new GatewayMemoryPdo();
        $writer = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        $gateway->run(['occurred_at' => '2000-01-01 00:00:00'], static fn () => []);
        foreach ($writer->events as $event) {
            Assert::same(gmdate('Y-m-d'), substr($event['occurred_at'], 0, 10));
            Assert::same(26, strlen($event['occurred_at']));
        }
    }

    public function testEmptyTerminalReceiptRollsBackBusinessMutation(): void
    {
        $db = new GatewayMemoryPdo();
        $writer = new class implements PaymentActionEventWriter {
            public array $results = [];
            public function append(\PDO $db, array $event): string
            {
                $this->results[] = $event['result'];
                return $event['result'] === 'SUCCEEDED' ? '' : 'event-id';
            }
        };
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        Assert::throws(SifException::class, static function () use ($gateway, $db): void {
            $gateway->run([], static function () use ($db): array {
                $db->balance = 100;
                return [];
            });
        });
        Assert::same(0, $db->balance);
        Assert::same(['REQUESTED', 'SUCCEEDED', 'FAILED'], $writer->results);
    }

    public function testFailureAuditOutagePreservesOriginalException(): void
    {
        $db = new GatewayMemoryPdo();
        $writer = new class implements PaymentActionEventWriter {
            public function append(\PDO $db, array $event): string
            {
                if ($event['is_terminal']) {
                    throw new \RuntimeException('ledger offline');
                }
                return 'requested-id';
            }
        };
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        $failure = SifException::conflict('original conflict');
        try {
            $gateway->run([], static function () use ($failure): void { throw $failure; });
            throw new \RuntimeException('Expected original conflict');
        } catch (SifException $actual) {
            Assert::same($failure, $actual);
        }
        Assert::same(false, $db->inTransaction());
    }

    public function testCanonicalChannelsArePreserved(): void
    {
        foreach (['SIF_PANEL', 'CLI', 'SCHEDULED_PROCESS', 'REDSYS_CALLBACK', 'REDSYS_WORKER', 'MIGRATION', 'LEGACY_SYNC', 'INTRANET', 'STUDENT_PORTAL', 'PAY_PRISMA', 'SIF_API', 'ADMIN_TOOL', 'RECONCILIATION', 'ECOMMERCE'] as $channel) {
            $context = (new PaymentAuditContextFactory())->build(
                ['env' => 'test'], ['request_id' => 'uc086-channel'], [], 'VIEW', $channel
            );
            Assert::same($channel, $context['source_channel']);
        }
    }

    public function testCallerCannotForgeTheRequestEventLink(): void
    {
        $db = new GatewayMemoryPdo();
        $writer = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        $gateway->run(['changeset' => ['_uc086' => ['version' => 1, 'request_event_uuid' => 'forged']]],
            static fn () => ['payment_audit_changeset' => ['_uc086' => ['request_event_uuid' => 'forged-again']]]);
        Assert::same(null, $writer->events[0]['changeset']['_uc086']['request_event_uuid']);
        Assert::same('audit-1', $writer->events[1]['changeset']['_uc086']['request_event_uuid']);
    }

    public function testInvalidChangesetBlocksBeforeOperation(): void
    {
        $db = new GatewayMemoryPdo();
        $writer = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        $called = false;
        Assert::throws(SifException::class, function () use ($gateway, &$called): void {
            $gateway->run(['changeset' => 'invalid'], function () use (&$called): void { $called = true; });
        });
        Assert::same(false, $called);
        Assert::same([], $writer->events);
    }

    public function testStartedAttemptSurvivesIndependentCommittedWorkAndCanOnlyFinishOnce(): void
    {
        $db = new GatewayMemoryPdo();
        $writer = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        $attempt = $gateway->begin([]);
        Assert::same(false, $db->inTransaction());
        Assert::same(['REQUESTED'], array_column($writer->events, 'result'));
        (new TransactionRunner($db))->run(static function () use ($db): void { $db->balance = 80; });
        $gateway->runStarted($attempt, static fn () => ['payment_audit_result' => 'NO_CHANGE']);
        Assert::same(80, $db->balance);
        Assert::same(['REQUESTED', 'NO_CHANGE'], array_column($writer->events, 'result'));
        Assert::throws(SifException::class, fn () => $gateway->runStarted($attempt, static fn () => []));
        $attempt->fail(new \RuntimeException('postcommit error'));
        Assert::same(2, count($writer->events));
    }

    public function testStartedAttemptCannotMoveToAnotherConnection(): void
    {
        $db = new GatewayMemoryPdo(); $other = new GatewayMemoryPdo();
        $writer = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        $attempt = $gateway->begin([]);
        $foreign = new PaymentActionGateway($other, new TransactionRunner($other), $writer);
        Assert::throws(SifException::class, fn () => $foreign->runStarted($attempt, static fn () => []));
        Assert::same(1, count($writer->events));
        $gateway->runStarted($attempt, static fn () => []);
        Assert::same(['REQUESTED', 'SUCCEEDED'], array_column($writer->events, 'result'));
    }

    public function testAttemptFailureDoesNotMaskConnectionLoss(): void
    {
        $db = new class extends \PDO {
            public bool $broken = false;
            public function __construct() {}
            public function inTransaction(): bool {
                if ($this->broken) { throw new \RuntimeException('connection lost'); }
                return false;
            }
        };
        $writer = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $writer);
        $attempt = $gateway->begin([]);
        $db->broken = true;
        $attempt->fail(new \RuntimeException('original failure'));
        Assert::same(['REQUESTED'], array_column($writer->events, 'result'));
    }
}
