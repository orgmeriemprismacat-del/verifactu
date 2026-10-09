<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Driver-free regression of the DS_ORDER INSERT recovery boundary.
 * A fake PDO supplies a simulated MySQL error and locking read; this does
 * NOT establish actual InnoDB locking or concurrent transactions.
 */
final class RedsysPaymentIntentRecoveryUnitTest
{
    public function testEquivalentDuplicateReusesCommittedWinner(): void
    {
        $db = $this->raceDb();
        $result = $this->service()->create($db, $this->input());

        Assert::same('existing-uuid', $result['uuid_intent']);
        Assert::same('RACEUC06301', $result['ds_order']);
        Assert::same('PENDING', $result['status']);
        Assert::same(true, $result['idempotency_reused']);
        Assert::same(1, $db->lockingReads);
        Assert::same(1, $db->insertsAttempted);
        Assert::same(false, array_key_exists('snapshot', $result));
    }

    public function testDivergentDuplicateBecomesConflict409(): void
    {
        $db = $this->raceDb();
        $db->winner['TERMINAL'] = '2';

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        }, 409);
        Assert::same(1, $db->lockingReads);
        Assert::same(1, $db->insertsAttempted);
    }

    public function testDifferentSqlFailurePropagatesWithoutRetry(): void
    {
        $db = $this->raceDb();
        $db->sqlState = '42000';
        $db->driverCode = 1064;

        Assert::throws(\PDOException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        });
        Assert::same(0, $db->lockingReads);
    }

    public function testDuplicateOfDifferentKeyDoesNotBecomeSuccessfulReplay(): void
    {
        $db = $this->raceDb();
        $db->winner = null; // Duplicate UUID or another key: no DS_ORDER row.

        Assert::throws(\PDOException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        });
        Assert::same(1, $db->lockingReads);
    }

    public function testDuplicateCodeWithNonIntegritySqlStatePropagates(): void
    {
        $db = $this->raceDb();
        $db->sqlState = 'HY000'; // Do not infer a duplicate from errno alone.

        Assert::throws(\PDOException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        });
        Assert::same(0, $db->lockingReads);
        Assert::same(1, $db->insertsAttempted);
    }

    public function testForeignKeyIntegrityErrorDoesNotRecover(): void
    {
        $db = $this->raceDb();
        $db->driverCode = 1452; // MySQL integrity error, but not duplicate key.

        Assert::throws(\PDOException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        });
        Assert::same(0, $db->lockingReads);
        Assert::same(1, $db->insertsAttempted);
    }

    public function testChangedFrozenSnapshotBecomesConflict409(): void
    {
        $db = $this->raceDb();
        $db->winner['SNAPSHOT_JSON'] = '{"items":[1,3],"reference":"example"}';

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        }, 409);
        Assert::same(1, $db->lockingReads);
    }

    public function testReplayReturnsWinnerStatusWithoutPrivateSnapshot(): void
    {
        $db = $this->raceDb();
        $db->winner['STATUS'] = 'REVIEW';
        $reused = $this->service()->create($db, $this->input());

        Assert::same('REVIEW', $reused['status']);
        Assert::same('12.30', $reused['expected_amount']);
        Assert::same('GRUP', $reused['source_type']);
        Assert::same('42', $reused['source_id']);
        Assert::same(true, $reused['idempotency_reused']);
        Assert::same(false, array_key_exists('snapshot', $reused));
        Assert::same(false, array_key_exists('billing', $reused));
    }

    public function testExistingIntentOnFirstSelectNeverInserts(): void
    {
        $db = $this->raceDb();
        $db->initialVisible = true;
        $reused = $this->service()->create($db, $this->input());

        Assert::same('existing-uuid', $reused['uuid_intent']);
        Assert::same(true, $reused['idempotency_reused']);
        Assert::same(0, $db->insertsAttempted);
        Assert::same(0, $db->lockingReads);
    }

    public function testDifferentCaseDsOrderFoundInitiallyIsConflict409(): void
    {
        $db = $this->raceDb();
        $db->initialVisible = true;
        // The DB unique index uses a case-insensitive collation.
        $db->winner['DS_ORDER'] = 'raceuc06301';

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        }, 409);
        Assert::same(0, $db->insertsAttempted);
        Assert::same(0, $db->lockingReads);
    }

    public function testDifferentCaseDsOrderAfterInsertRaceIsConflict409(): void
    {
        $db = $this->raceDb();
        $db->winner['DS_ORDER'] = 'raceuc06301';

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        }, 409);
        Assert::same(1, $db->insertsAttempted);
        Assert::same(1, $db->lockingReads);
    }

    private function service(): RedsysPaymentIntentService
    {
        return new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
    }

    private function input(): array
    {
        return [
            'ds_order' => 'RACEUC06301',
            'source_type' => 'GRUP',
            'source_id' => '42',
            'expected_amount' => '12.30',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => ['reference' => 'example', 'items' => [1, 2]],
            'created_by' => 'test',
        ];
    }

    private function raceDb(): Uc063RacePdo
    {
        $db = new Uc063RacePdo();
        $db->winner = [
            'UUID_INTENT' => 'existing-uuid',
            'DS_ORDER' => 'RACEUC06301',
            'STATUS' => 'PENDING',
            'IDPAG' => null,
            'SOURCE_TYPE' => 'GRUP',
            'SOURCE_ID' => '42',
            'EXPECTED_AMOUNT' => '12.30',
            'CURRENCY' => 'EUR',
            'TERMINAL' => '1',
            'SNAPSHOT_JSON' => '{"items":[1,2],"reference":"example"}',
            'CREATED_BY' => 'test',
            'EXPIRES_AT' => null,
        ];
        return $db;
    }
}

/** In-memory PDO boundary: no MySQL driver, network or disk writes. */
final class Uc063RacePdo extends \PDO
{
    public ?array $winner = null;
    public string $sqlState = '23000';
    public int $driverCode = 1062;
    public int $lockingReads = 0;
    public int $insertsAttempted = 0;
    public bool $initialVisible = false;

    public function __construct() {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc063RaceStatement($this, $query);
    }
}

final class Uc063RaceStatement extends \PDOStatement
{
    public function __construct(private Uc063RacePdo $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->sql, 'INSERT INTO redsys_payment_intent')) {
            $this->db->insertsAttempted++;
            $error = new \PDOException('Simulated database constraint failure');
            $error->errorInfo = [$this->db->sqlState, $this->db->driverCode, 'simulated'];
            throw $error;
        }
        if (!str_starts_with($this->sql, 'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ?')) {
            throw new \LogicException('Unexpected statement in UC-063 test double');
        }
        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!str_contains($this->sql, 'FROM redsys_payment_intent')) {
            throw new \LogicException('Unexpected SQL in UC-063 test double');
        }
        if (str_contains($this->sql, 'FOR UPDATE')) {
            $this->db->lockingReads++;
            return $this->db->winner ?: false;
        }
        return $this->db->initialVisible ? ($this->db->winner ?: false) : false;
    }
}
