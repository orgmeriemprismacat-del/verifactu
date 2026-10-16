<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Service\PaymentActionGateway;

final class PaymentActionGatewayTransactionTest
{
    public function testFailureRollsBackEconomicMutationAndPreservesAudit(): void
    {
        $db = new GatewayMemoryPdo();
        $events = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);

        try {
            $gateway->run(self::context(), static function (\PDO $db): array {
                if (!$db instanceof GatewayMemoryPdo || !$db->inTransaction()) {
                    throw new \RuntimeException('Expected active transaction');
                }
                $db->balance = 250;
                throw new \RuntimeException('fund allocation failed');
            });
            throw new \RuntimeException('Expected gateway failure');
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() !== 'fund allocation failed') {
                throw $exception;
            }
        }
        if ($db->balance !== 0 || $db->inTransaction()) {
            throw new \RuntimeException('Economic operation was not rolled back');
        }
        if (array_column($events->events, 'result') !== ['REQUESTED', 'FAILED']) {
            throw new \RuntimeException('Failure audit pair missing');
        }
    }

    public function testSuccessCommitsOperationAndTerminalAudit(): void
    {
        $db = new GatewayMemoryPdo();
        $events = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $result = $gateway->run(self::context(), static function (\PDO $db): array {
            if (!$db instanceof GatewayMemoryPdo) {
                throw new \RuntimeException('Unexpected PDO');
            }
            $db->balance = 100;
            return ['uuid_payment' => 'payment-1', 'idempotency_reused' => false];
        });
        if ($db->balance !== 100 || $db->inTransaction() || $result['uuid_payment'] !== 'payment-1') {
            throw new \RuntimeException('Successful operation not committed');
        }
        if (array_column($events->events, 'result') !== ['REQUESTED', 'SUCCEEDED']) {
            throw new \RuntimeException('Successful audit pair missing');
        }
    }

    public function testTerminalAuditFailureRollsBackOperation(): void
    {
        $db = new GatewayMemoryPdo();
        $events = new GatewayMemoryEvents();
        $events->failSuccess = true;
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        try {
            $gateway->run(self::context(), static function (\PDO $db): array {
                if ($db instanceof GatewayMemoryPdo) {
                    $db->balance = 99;
                }
                return ['uuid_payment' => 'payment-2'];
            });
            throw new \RuntimeException('Expected terminal audit failure');
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() !== 'terminal audit unavailable') {
                throw $exception;
            }
        }
        if ($db->balance !== 0 || array_column($events->events, 'result') !== ['REQUESTED', 'FAILED']) {
            throw new \RuntimeException('Terminal audit failure broke transaction contract');
        }
    }

    public function testIdempotencyReuseProducesReusedTerminalAudit(): void
    {
        $db = new GatewayMemoryPdo();
        $events = new GatewayMemoryEvents();
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $result = $gateway->run(self::context(), static function (\PDO $db): array {
            if (!$db->inTransaction()) {
                throw new \RuntimeException('Expected active transaction for reuse');
            }
            return ['uuid_payment' => 'payment-reused', 'idempotency_reused' => true];
        });
        if ($result['idempotency_reused'] !== true || $db->inTransaction()) {
            throw new \RuntimeException('Reuse transaction incomplete');
        }
        if (array_column($events->events, 'result') !== ['REQUESTED', 'REUSED']) {
            throw new \RuntimeException('Reuse must create REUSED terminal audit');
        }
    }

    public function testRequestedAuditFailurePreventsEconomicOperation(): void
    {
        $db = new GatewayMemoryPdo();
        $events = new GatewayMemoryEvents();
        $events->failRequested = true;
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $called = false;
        try {
            $gateway->run(self::context(), static function (\PDO $db) use (&$called): array {
                $called = true;
                return ['uuid_payment' => 'should-not-exist'];
            });
            throw new \RuntimeException('Expected requested audit failure');
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() !== 'requested audit unavailable') {
                throw $exception;
            }
        }
        if ($called || $db->inTransaction() || $events->events !== []) {
            throw new \RuntimeException('Economic operation occurred without requested audit');
        }
    }

    public function testFailedAuditFailurePreservesOriginalErrorAndOrphanRequest(): void
    {
        $db = new GatewayMemoryPdo();
        $events = new GatewayMemoryEvents();
        $events->failFailure = true;
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $original = new \DomainException('economic failure');
        try {
            $gateway->run(self::context(), static function (\PDO $db) use ($original): void {
                $db->balance = 200;
                throw $original;
            });
            throw new \RuntimeException('Expected original failure');
        } catch (\Throwable $caught) {
            if ($caught !== $original) {
                throw new \RuntimeException('Audit failure replaced original error', 0, $caught);
            }
        }
        if ($db->balance !== 0 || $db->inTransaction()
            || array_column($events->events, 'result') !== ['REQUESTED']) {
            throw new \RuntimeException('Orphan request must survive without economic mutation');
        }
    }

    public function testTerminalAndFailedAuditFailuresNeverReturnSuccess(): void
    {
        $db = new GatewayMemoryPdo();
        $events = new GatewayMemoryEvents();
        $events->failSuccess = true;
        $events->failFailure = true;
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        try {
            $gateway->run(self::context(), static function (\PDO $db): array {
                $db->balance = 200;
                return ['uuid_payment' => 'payment-failure'];
            });
            throw new \RuntimeException('Expected terminal audit failure');
        } catch (\RuntimeException $caught) {
            if ($caught->getMessage() !== 'terminal audit unavailable') {
                throw $caught;
            }
        }
        if ($db->balance !== 0 || $db->inTransaction()
            || array_column($events->events, 'result') !== ['REQUESTED']) {
            throw new \RuntimeException('Double audit failure must roll back and leave only REQUESTED');
        }
    }

    private static function context(): array
    {
        return ['request_id' => 'req-gateway-test', 'correlation_id' => 'corr-gateway-test'];
    }
}

final class GatewayMemoryPdo extends \PDO
{
    public int $balance = 0;
    private bool $active = false;
    private int $snapshot = 0;

    public function __construct() {}

    public function beginTransaction(): bool
    {
        if ($this->active) {
            throw new \RuntimeException('Nested transaction');
        }
        $this->active = true;
        $this->snapshot = $this->balance;
        return true;
    }

    public function commit(): bool
    {
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->balance = $this->snapshot;
        $this->active = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->active;
    }
}

final class GatewayMemoryEvents implements PaymentActionEventWriter
{
    public array $events = [];
    public bool $failSuccess = false;
    public bool $failRequested = false;
    public bool $failFailure = false;

    public function append(\PDO $db, array $event): string
    {
        if ($this->failFailure && ($event['result'] ?? '') === 'FAILED') {
            throw new \RuntimeException('failure audit unavailable');
        }
        if ($this->failRequested && ($event['result'] ?? '') === 'REQUESTED') {
            throw new \RuntimeException('requested audit unavailable');
        }
        if ($this->failSuccess && ($event['result'] ?? '') === 'SUCCEEDED') {
            throw new \RuntimeException('terminal audit unavailable');
        }
        $this->events[] = $event;
        return 'audit-' . count($this->events);
    }
}
