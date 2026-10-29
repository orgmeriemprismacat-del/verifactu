<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupSchoolPayerTakeoverGuard;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Pure SQL boundary emulation. These tests DO NOT exercise a real InnoDB
 * transaction, isolation level, schema migration or bank callback.
 */
final class GroupSchoolPayerTakeoverGuardTest
{
    public function testCommittedSchoolAssumptionBlocksOriginalIndividualLinkWithRevocationFlagOff(): void
    {
        $this->withEnv(function (): void {
            $db = new GroupSchoolGuardFakePdo(
                ['STATUS' => 'COMMITTED', 'PARTICIPANTS_JSON' => '[{"id_insc":101},{"id_insc":102}]']
            );
            Assert::throws(SifException::class, static fn () =>
                (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed($db, 101, 940), 409
            );
            Assert::same(true, in_array('group_school_payer_assumption', $db->seen, true));
            Assert::same(false, in_array('payment_link_source_block', $db->seen, true));
        });
    }

    public function testUnrelatedGroupWithoutAssumptionRemainsAllowedByDormantGuard(): void
    {
        $this->withEnv(function (): void {
            $db = new GroupSchoolGuardFakePdo(null);
            (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed($db, 101, 940);
            Assert::same(false, in_array('payment_link_source_block', $db->seen, true));
        });
    }

    public function testCommittedScopeCannotBeBypassedWithForeignEnrollmentId(): void
    {
        $this->withEnv(function (): void {
            $db = new GroupSchoolGuardFakePdo(
                ['STATUS' => 'COMMITTED', 'PARTICIPANTS_JSON' => '[{"id_insc":101}]']
            );
            Assert::throws(SifException::class, static fn () =>
                (new GroupSchoolPayerTakeoverGuard())
                    ->assertOriginalIndividualCheckoutAllowed($db, 999, 940), 409
            );
        });
    }

    public function testInvalidOrDuplicateStoredScopeIsDenied(): void
    {
        $this->withEnv(function (): void {
            foreach (['not-json', '[{"id_insc":101},{"id_insc":101}]', '{}'] as $json) {
                $db = new GroupSchoolGuardFakePdo(
                    ['STATUS' => 'COMMITTED', 'PARTICIPANTS_JSON' => $json]
                );
                Assert::throws(SifException::class, static fn () =>
                    (new GroupSchoolPayerTakeoverGuard())
                        ->assertOriginalIndividualCheckoutAllowed($db, 101, 940), 409
                );
            }
        });
    }

    public function testMigrationAbsenceFailsClosedOnlyWhenCommitFlagIsOn(): void
    {
        $this->withEnv(function (): void {
            $db = new GroupSchoolGuardFakePdo(null, false);
            (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed($db, 101, 940);
            putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=1');
            Assert::throws(SifException::class, static fn () =>
                (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed($db, 101, 940), 409
            );
        });
    }

    public function testCommittedAssumptionRemainsEnforcedInIsolatedDevFixtureWithFlagOff(): void
    {
        $this->withEnv(function (): void {
            $db = new GroupSchoolGuardFakePdo(
                ['STATUS' => 'COMMITTED', 'PARTICIPANTS_JSON' => '[{"id_insc":101}]'],
                true, 'sif_dev_school_fixture'
            );
            Assert::throws(SifException::class, static fn () =>
                (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed($db, 101, 940), 409);
        });
    }

    private function withEnv(callable $callback): void
    {
        $keys = [
            'SIF_ENV' => 'DEV',
            'SIF_PAYMENT_LINK_REVOCATION_ENABLED' => '0',
            'SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED' => '0',
        ];
        $previous = [];
        foreach ($keys as $key => $value) {
            $previous[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        try {
            $callback();
        } finally {
            foreach ($previous as $key => $value) {
                $value === false ? putenv($key) : putenv($key . '=' . $value);
            }
        }
    }
}

final class GroupSchoolGuardFakePdo extends PDO
{
    public array $seen = [];

    public function __construct(
        private ?array $assumption,
        private bool $schemaExists = true,
        private string $database = 'sif_dev'
    ) {
    }

    public function inTransaction(): bool { return true; }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (trim($query) !== 'SELECT DATABASE()') {
            throw new \LogicException('Unexpected PDO query');
        }
        return new GroupSchoolGuardFakeStatement($this->database);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'information_schema.TABLES')) {
            $this->seen[] = 'information_schema.TABLES';
            return new GroupSchoolGuardFakeStatement($this->schemaExists ? 1 : 0);
        }
        if (str_contains($query, 'group_school_payer_assumption')) {
            $this->seen[] = 'group_school_payer_assumption';
            return new GroupSchoolGuardFakeStatement(null, $this->assumption);
        }
        if (str_contains($query, 'payment_link_source_block')) {
            $this->seen[] = 'payment_link_source_block';
            return new GroupSchoolGuardFakeStatement(false);
        }
        throw new \LogicException('Unexpected school-group guard query');
    }
}

final class GroupSchoolGuardFakeStatement extends PDOStatement
{
    public function __construct(
        private mixed $scalar = null,
        private ?array $row = null
    ) {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->scalar;
    }

    public function errorCode(): ?string
    {
        return '00000';
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->row === null ? false : $this->row;
    }
}
