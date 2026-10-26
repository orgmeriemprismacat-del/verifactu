<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;

/** Observes a process with its own commits. Never wraps or undoes those commits. */
final class PaymentProcessPhaseAudit
{
    public function __construct(private ?PaymentActionEventWriter $events = null) {}

    public function run(
        \PDO $db, array $config, string $correlationId, string $actorId, callable $process,
        string $action = 'REDSYS_WORKER_RESULT', string $scope = 'REDSYS_DIRECT_CLI_PROCESS'
    ): array {
        $context = (new PaymentAuditContextFactory())->build($config,
            ['request_id' => (new UuidGenerator())->generate(), 'actor_id' => $actorId, 'roles' => ['SYSTEM']],
            ['correlation_id' => $correlationId], $action, 'CLI', 'UC086_PROCESS_PHASE');
        $context['changeset'] = ['scope' => $scope, 'execution_boundary' => 'INDEPENDENT_COMMITS'];
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db),
            $this->events ?? new PaymentActionEventRepository(new UuidGenerator()));
        return $this->runStarted($db, $gateway->begin($context), $process);
    }

    public function runStarted(\PDO $db, PaymentActionAttempt $attempt, callable $process): array
    {
        $attempt->startIndependentWork($db);
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db),
            $this->events ?? new PaymentActionEventRepository(new UuidGenerator()));
        try {
            $result = $process($db);
            if (!is_array($result)) { throw new \UnexpectedValueException('Payment processor returned no result'); }
        } catch (\Throwable $exception) {
            $attempt->fail($exception);
            throw $exception;
        }
        $recorded = $gateway->runStarted($attempt, static fn (): array => [
            'process_result' => $result,
            'uuid_payment' => $result['uuid_payment'] ?? null,
            'idempotency_reused' => ($result['idempotency_reused'] ?? false) === true,
            'payment_audit_result' => ($result['ok'] ?? true) === false ? 'PARTIAL'
                : (($result['idempotency_reused'] ?? false) === true ? 'REUSED' : 'SUCCEEDED'),
        ]);
        return $recorded['process_result'];
    }
}
