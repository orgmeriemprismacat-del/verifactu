<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifVersionActivationRepository;
use Prisma\Sif\Repository\SifVersionRepository;
use Prisma\Sif\Tests\Support\Assert;

/** Synthetic PDO connection that never opens a real database. */
final class Uc010AckPdo extends PDO
{
    public array $executed = [];
    public array $options = [];
    public ?array $persisted = null;
    public bool $transactionOpen = false;
    public int $commits = 0;
    public int $rollbacks = 0;

    public function __construct(array $options = [])
    {
        $this->options = $options;
    }

    public function beginTransaction(): bool
    {
        $this->transactionOpen = true;
        return true;
    }

    public function commit(): bool
    {
        $this->transactionOpen = false;
        $this->commits++;
        return true;
    }

    public function rollBack(): bool
    {
        $this->transactionOpen = false;
        $this->rollbacks++;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transactionOpen;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $type = match (true) {
            str_contains($query, 'FROM sif_version_activation WHERE IDEMPOTENCY_KEY') => 'lookup_activation',
            str_contains($query, 'INSERT INTO sif_version_activation') => 'insert_activation',
            str_contains($query, 'FROM sif_version WHERE UUID_VERSION =') => 'find_version',
            str_contains($query, "SET STATUS = 'SUPERSEDED'") => 'supersede',
            str_contains($query, "SET STATUS = 'ACTIVE'") => 'activate_version',
            str_contains($query, 'UPDATE sif_version_state') => 'update_state',
            default => throw new \RuntimeException('Unexpected SQL in UC-010 fake: ' . $query),
        };
        if (($this->options['prepare_false'] ?? null) === $type) {
            return false;
        }
        return new Uc010AckStatement($this, $type);
    }
}

final class Uc010AckStatement extends PDOStatement
{
    private int $affected = 0;

    public function __construct(private Uc010AckPdo $db, private string $kind) {}

    public function execute(?array $params = null): bool
    {
        $this->db->executed[] = $this->kind;
        if (($this->db->options['execute_false'] ?? null) === $this->kind) {
            return false;
        }
        $this->affected = match ($this->kind) {
            'supersede' => 0,
            'activate_version', 'update_state', 'insert_activation' =>
                (int) ($this->db->options['affected_' . $this->kind] ?? 1),
            default => 0,
        };
        if ($this->kind === 'insert_activation') {
            $this->db->persisted = [
                'UUID_ACTIVATION' => (string) ($params[0] ?? ''),
                'IDEMPOTENCY_KEY' => (string) ($params[1] ?? ''),
                'IDEMPOTENCY_PAYLOAD_HASH' => (string) ($params[2] ?? ''),
                'UUID_VERSION' => (string) ($params[3] ?? ''),
                'STATUS' => 'ACTIVATED',
            ];
        }
        return true;
    }

    public function rowCount(): int
    {
        return $this->affected;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if ($this->kind === 'find_version') {
            return ['UUID_VERSION' => '11111111-1111-4111-8111-111111111111', 'STATUS' => 'DRAFT'];
        }
        if ($this->kind === 'lookup_activation') {
            if (($this->db->options['readback_missing'] ?? false) === true) {
                return false;
            }
            $row = $this->db->persisted;
            if (!is_array($row)) {
                return false;
            }
            if (isset($this->db->options['readback_change'])) {
                $row = array_replace($row, $this->db->options['readback_change']);
            }
            return $row;
        }
        return false;
    }
}

final class Uc010PersistenceAckTest
{
    private function activationInput(): array
    {
        return [
            'idempotency_key' => 'UC010|ACTIVATE|PERSISTENCE-ACK',
            'uuid_version' => '11111111-1111-4111-8111-111111111111',
            'previous_uuid_version' => null,
            'uuid_declaration' => '22222222-2222-4222-8222-222222222222',
            'uuid_backup_evidence' => null,
            'actor_id' => 'synthetic-actor',
            'actor_role' => 'SIF_ADMIN',
            'reason_code' => 'APPROVED_RELEASE',
            'correlation_id' => 'synthetic-correlation',
            'environment' => 'test',
            'runtime_git_revision' => str_repeat('a', 40),
            'runtime_artifact_hash' => str_repeat('b', 64),
            'runtime_config_hash' => str_repeat('c', 64),
            'runtime_database_version' => '2026_10_08_000012_harden_uc010.sql',
            'runtime_evidence' => ['synthetic' => true],
        ];
    }

    public function testVersionActivationAcknowledgesAllThreeWrites(): void
    {
        $db = new Uc010AckPdo();
        (new SifVersionRepository())->activate($db, '11111111-1111-4111-8111-111111111111');
        Assert::same(['find_version', 'supersede', 'activate_version', 'update_state'], $db->executed);
    }

    public function testSupersessionSilentFailureCannotProceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'supersede']);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 503);
        Assert::same(['find_version', 'supersede'], $db->executed);
    }

    public function testCandidateUpdateSilentFailureCannotProceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'activate_version']);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 503);
        Assert::same(['find_version', 'supersede', 'activate_version'], $db->executed);
    }

    public function testCandidateZeroAffectedRowsIsAConflict(): void
    {
        $db = new Uc010AckPdo(['affected_activate_version' => 0]);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 409);
        Assert::same(false, in_array('update_state', $db->executed, true));
    }

    public function testStateSilentFailureCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'update_state']);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 503);
    }

    public function testStateZeroAffectedRowsIsAConflict(): void
    {
        $db = new Uc010AckPdo(['affected_update_state' => 0]);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 409);
    }

    public function testStateMultipleAffectedRowsIsAConflict(): void
    {
        $db = new Uc010AckPdo(['affected_update_state' => 2]);
        Assert::throws(SifException::class, static fn () => (new SifVersionRepository())->activate(
            $db, '11111111-1111-4111-8111-111111111111'
        ), 409);
    }

    public function testActivationJournalPersistsAndReadsBackOneRow(): void
    {
        $db = new Uc010AckPdo();
        $output = (new SifVersionActivationRepository())->append($db, $this->activationInput());
        Assert::same(false, $output['reused']);
        Assert::same($db->persisted['UUID_ACTIVATION'], $output['activation']['UUID_ACTIVATION']);
        Assert::same('ACTIVATED', $output['activation']['STATUS']);
        Assert::same(['lookup_activation', 'insert_activation', 'lookup_activation'], $db->executed);
    }

    public function testActivationJournalSilentInsertFailureCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'insert_activation']);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
        Assert::same(['lookup_activation', 'insert_activation'], $db->executed);
    }

    public function testActivationJournalZeroAffectedRowsCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['affected_insert_activation' => 0]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalMissingReadbackCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_missing' => true]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalDifferentUuidCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_change' => ['UUID_ACTIVATION' => '33333333-3333-4333-8333-333333333333']]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalWrongStatusCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_change' => ['STATUS' => 'PENDING']]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalWrongVersionCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_change' => ['UUID_VERSION' => '44444444-4444-4444-8444-444444444444']]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testActivationJournalWrongPayloadHashCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['readback_change' => ['IDEMPOTENCY_PAYLOAD_HASH' => str_repeat('0', 64)]]);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 409);
    }

    public function testActivationJournalLookupSilentFailureCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'lookup_activation']);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
        Assert::same(['lookup_activation'], $db->executed);
    }

    public function testActivationJournalInsertPrepareFailureCannotSucceed(): void
    {
        $db = new Uc010AckPdo(['prepare_false' => 'insert_activation']);
        Assert::throws(SifException::class, fn () => (new SifVersionActivationRepository())->append(
            $db, $this->activationInput()
        ), 503);
    }

    public function testFailedStateUpdateTriggersTransactionRollback(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'update_state']);
        Assert::throws(SifException::class, static fn () => (new TransactionRunner($db))->run(
            static fn (PDO $connection) => (new SifVersionRepository())->activate(
                $connection, '11111111-1111-4111-8111-111111111111'
            )
        ), 503);
        Assert::same(0, $db->commits);
        Assert::same(1, $db->rollbacks);
    }

    public function testFailedActivationJournalTriggersTransactionRollback(): void
    {
        $db = new Uc010AckPdo(['execute_false' => 'insert_activation']);
        Assert::throws(SifException::class, fn () => (new TransactionRunner($db))->run(
            fn (PDO $connection) => (new SifVersionActivationRepository())->append(
                $connection, $this->activationInput()
            )
        ), 503);
        Assert::same(0, $db->commits);
        Assert::same(1, $db->rollbacks);
    }

    public function testConfirmedJournalCommitsSyntheticTransactionOnce(): void
    {
        $db = new Uc010AckPdo();
        $result = (new TransactionRunner($db))->run(fn (PDO $connection) =>
            (new SifVersionActivationRepository())->append($connection, $this->activationInput())
        );
        Assert::same(false, $result['reused']);
        Assert::same(1, $db->commits);
        Assert::same(0, $db->rollbacks);
    }
}
