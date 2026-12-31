<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Service\EnrollmentCancellationExecutionService;
use Prisma\Sif\Tests\Support\Assert;

/** Real executor, validator and case repository; PDO only simulates the case lock. */
final class EnrollmentCancellationExecutionReplayTest
{
    public function testSameDecisionReplaysEveryAppliedStateUnderLock(): void
    {
        foreach (['ECONOMIC_FISCAL_APPLIED', 'ACADEMIC_REVIEW_REQUIRED', 'ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED', 'COMPLETED'] as $state) {
            [$service, $db, $input] = $this->fixture($state);
            $result = $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input);
            Assert::same(true, $result['idempotency_reused']);
            Assert::same($state, $result['state']);
            Assert::same(['begin', 'locked-case', 'commit'], $db->events);
            Assert::same(false, $db->inTransaction());
        }
    }

    public function testChangedEconomicDecisionConflictsInEveryAppliedState(): void
    {
        foreach (['ECONOMIC_FISCAL_APPLIED', 'ACADEMIC_REVIEW_REQUIRED', 'ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED', 'COMPLETED'] as $state) {
            [$service, $db, $input] = $this->fixture($state);
            $input['economic_action'] = 'NO_RETURN';
            $input['economic_reason'] = 'Changed destination';
            Assert::throws(SifException::class, fn () => $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input), 409);
            Assert::same(['begin', 'locked-case', 'rollback'], $db->events);
        }
    }

    public function testChangedAdministrativeOrFiscalEvidenceConflicts(): void
    {
        foreach (['administrative_reason' => 'Another cancellation reason', 'classification_event_uuid' => 'different-evidence'] as $field => $value) {
            [$service, $db, $input] = $this->fixture();
            $input[$field] = $value;
            Assert::throws(SifException::class, fn () => $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input), 409);
            Assert::same('rollback', end($db->events));
        }
    }

    public function testEquivalentInputReplaysUsingOriginalSnapshotAfterFundsWereConsumed(): void
    {
        [$service, $db, $input] = $this->fixture();
        $input['economic_action'] = ' credit ';
        $input['credit_amount'] = '100,00';
        $input['administrative_reason'] = '  Requested cancellation  ';
        // No snapshot service is injected: replay must not resolve the live, consumed funds.
        Assert::same(true, $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input)['idempotency_reused']);
        Assert::same(['begin', 'locked-case', 'commit'], $db->events);
    }

    public function testMissingOrCorruptStoredEvidenceNeverReturnsSuccess(): void
    {
        foreach ([['SNAPSHOT_JSON', '{}'], ['DECISION_JSON', '{}'], ['DECISION_HASH', null],
            ['SNAPSHOT_JSON', '{"enrollment_id":42,"invoice_count":0,"available_funds":"99.99"}']] as [$field, $value]) {
            [$service, $db, $input] = $this->fixture();
            $db->row[$field] = $value;
            Assert::throws(SifException::class, fn () => $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input), 409);
        }
    }

    public function testDatabaseJsonObjectKeyOrderDoesNotBreakReplay(): void
    {
        [$service, $db, $input] = $this->fixture();
        foreach (['SNAPSHOT_JSON', 'DECISION_JSON'] as $field) {
            $object = json_decode($db->row[$field], true, 512, JSON_THROW_ON_ERROR);
            ksort($object);
            $db->row[$field] = json_encode($object, JSON_THROW_ON_ERROR);
        }
        Assert::same(true, $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input)['idempotency_reused']);
    }

    public function testOtherActorAndMissingCaseRemainRejected(): void
    {
        [$service, $db, $input] = $this->fixture();
        Assert::throws(SifException::class, fn () => $service->execute('cancel-1', 'other-operator', ['GESTIO'], $input), 403);
        $db->row = null;
        Assert::throws(SifException::class, fn () => $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input), 409);
    }

    public function testCallerOwnsTransactionForBothSuccessfulAndRejectedReplay(): void
    {
        [$service, $db, $input] = $this->fixture();
        $db->beginTransaction();
        Assert::same(true, $service->executeInTransaction('cancel-1', 'operator-1', ['GESTIO'], $input)['idempotency_reused']);
        $input['administrative_reason'] = 'Changed reason';
        Assert::throws(SifException::class, fn () => $service->executeInTransaction('cancel-1', 'operator-1', ['GESTIO'], $input), 409);
        Assert::same(true, $db->inTransaction());
        Assert::same(['begin', 'locked-case', 'locked-case'], $db->events);
        $db->rollBack();
    }

    public function testStandaloneMethodRejectsNestedTransactionWithoutTouchingIt(): void
    {
        [$service, $db, $input] = $this->fixture();
        $db->beginTransaction();
        Assert::throws(\LogicException::class, fn () => $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input));
        Assert::same(['begin'], $db->events);
        Assert::same(true, $db->inTransaction());
    }

    public function testSharedMethodRequiresActiveTransaction(): void
    {
        [$service, $db, $input] = $this->fixture();
        Assert::throws(\LogicException::class, fn () => $service->executeInTransaction('cancel-1', 'operator-1', ['GESTIO'], $input));
        Assert::same([], $db->events);
    }

    public function testBeginFailureDoesNotReadOrWriteTheCase(): void
    {
        [$service, $db, $input] = $this->fixture();
        $db->beginResult = false;
        Assert::throws(SifException::class, fn () => $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input), 503);
        Assert::same(['begin'], $db->events);
    }

    public function testUnconfirmedCommitNeverReturnsSuccess(): void
    {
        [$service, $db, $input] = $this->fixture();
        $db->commitResult = false;
        Assert::throws(SifException::class, fn () => $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input), 503);
        Assert::same(['begin', 'locked-case', 'commit', 'rollback'], $db->events);
    }

    public function testRollbackFailurePreservesOriginalConflict(): void
    {
        [$service, $db, $input] = $this->fixture();
        $db->rollbackThrows = true;
        $input['administrative_reason'] = 'Changed reason';
        $failure = Assert::throws(\Prisma\Sif\Exception\OwningTransactionRollbackRequired::class,
            fn () => $service->execute('cancel-1', 'operator-1', ['GESTIO'], $input));
        Assert::same(true, $failure->getPrevious() instanceof SifException);
        Assert::same(409, $failure->getPrevious()->getCode());
        Assert::same(true, $failure->cleanupFailure instanceof \RuntimeException);
    }

    private function fixture(string $state = 'ECONOMIC_FISCAL_APPLIED'): array
    {
        $snapshot = ['enrollment_id' => 42, 'invoice_count' => 0, 'available_funds' => '100.00'];
        $input = ['administrative_reason' => 'Requested cancellation', 'economic_action' => 'CREDIT', 'fiscal_action' => 'NO_FISCAL_EFFECT'];
        $validator = new EnrollmentCancellationDecisionValidator();
        $decision = $validator->validate($snapshot, $input);
        $json = static fn (array $data): string => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        $db = new CancellationReplayPdo([
            'ACTOR_ID' => 'operator-1', 'STATE' => $state,
            'SNAPSHOT_JSON' => $json($snapshot), 'SNAPSHOT_HASH' => hash('sha256', $json($snapshot)),
            'DECISION_JSON' => $json($decision), 'DECISION_HASH' => hash('sha256', $json($decision)),
            'RESULT_JSON' => '{"can_apply_academic":true}',
        ]);
        $service = (new \ReflectionClass(EnrollmentCancellationExecutionService::class))->newInstanceWithoutConstructor();
        foreach (['db' => $db, 'cases' => new EnrollmentCancellationCaseRepository(new UuidGenerator()), 'validator' => $validator] as $name => $value) {
            (new \ReflectionProperty($service, $name))->setValue($service, $value);
        }
        return [$service, $db, $input];
    }
}

final class CancellationReplayPdo extends \PDO
{
    public array $events = [];
    public bool $beginResult = true;
    public bool $commitResult = true;
    public bool $rollbackThrows = false;
    private bool $active = false;
    public function __construct(public ?array $row) {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool
    {
        $this->events[] = 'begin';
        $this->active = $this->beginResult;
        return $this->beginResult;
    }
    public function commit(): bool
    {
        $this->events[] = 'commit';
        if ($this->commitResult) { $this->active = false; }
        return $this->commitResult;
    }
    public function rollBack(): bool
    {
        $this->events[] = 'rollback';
        if ($this->rollbackThrows) { throw new \RuntimeException('Synthetic cleanup failure'); }
        $this->active = false;
        return true;
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        Assert::same('SELECT * FROM enrollment_cancellation_case WHERE REQUEST_ID = ? FOR UPDATE', $query);
        Assert::same(true, $this->active);
        $this->events[] = 'locked-case';
        return new CancellationReplayStatement($this->row);
    }
}

final class CancellationReplayStatement extends \PDOStatement
{
    public function __construct(private ?array $row) {}
    public function execute(?array $params = null): bool { Assert::same(['cancel-1'], $params); return true; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->row ?? false; }
}
