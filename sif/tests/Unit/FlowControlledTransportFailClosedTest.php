<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\FlowControlledTransport;
use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Tests\Support\Assert;

/** No AEAT endpoint and no database: deterministic persistence fault injection. */
final class FlowControlledTransportFailClosedTest
{
    public function testAccepted300SecondWaitPersistFailureLeavesDurableHold(): void
    {
        $db = new FakeFlowGatePdo();
        $db->failOnUpdate = 2;
        $remote = new FakeAcceptedFlowTransport();
        $result = (new FlowControlledTransport($db, $remote))->send(['test' => 'synthetic']);

        Assert::same('ACCEPTED', $result['status']);
        Assert::same('FLOW_WAIT_PERSIST_FAILED', $result['response']['flow_control_warning']);
        Assert::same(true, $result['response']['requires_review']);
        Assert::same('9999-12-31 23:59:59', $db->persistedDeadline);
        Assert::same(1, $remote->calls);
        Assert::same(2, $db->updates);
    }

    public function testPreSendHoldFailurePreventsHttp(): void
    {
        $db = new FakeFlowGatePdo();
        $db->failOnUpdate = 1;
        $remote = new FakeAcceptedFlowTransport();

        Assert::throws(\Prisma\Sif\Exception\AeatNotSentException::class, static fn () =>
            (new FlowControlledTransport($db, $remote))->send(['test' => 'synthetic'])
        );
        Assert::same(0, $remote->calls);
    }

    public function testSuccessfulResponseReplacesHoldWithActual300SecondWait(): void
    {
        $db = new FakeFlowGatePdo();
        $remote = new FakeAcceptedFlowTransport();
        $result = (new FlowControlledTransport($db, $remote))->send(['test' => 'synthetic']);

        Assert::same('ACCEPTED', $result['status']);
        Assert::same('WAIT:300', $db->persistedDeadline);
        Assert::same(1, $remote->calls);
    }
}

final class FakeAcceptedFlowTransport implements AeatTransport
{
    public int $calls = 0;
    public function send(array $payload): array
    {
        ++$this->calls;
        return ['status' => 'ACCEPTED', 'response' => ['flow_wait_seconds' => 300]];
    }
}

final class FakeFlowGatePdo extends \PDO
{
    public int $updates = 0;
    public int $failOnUpdate = 0;
    public ?string $persistedDeadline = null;

    public function __construct() {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new FakeFlowGateStatement($this, $query);
    }
}

final class FakeFlowGateStatement extends \PDOStatement
{
    public function __construct(private FakeFlowGatePdo $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        ++$this->db->updates;
        if ($this->db->updates === $this->db->failOnUpdate) {
            throw new \PDOException('Synthetic flow gate write failure');
        }
        $this->db->persistedDeadline = str_contains($this->sql, '9999-12-31')
            ? '9999-12-31 23:59:59'
            : 'WAIT:' . (string) ($params[0] ?? '');
        return true;
    }

    public function rowCount(): int
    {
        return 1;
    }
}
