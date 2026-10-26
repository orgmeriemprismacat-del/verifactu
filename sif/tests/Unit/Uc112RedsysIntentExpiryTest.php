<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * UC-112 expired-intent gate, with simulated SQL reads/duplicate-key races.
 * This does not establish real MySQL isolation, Redsys transport or rollout.
 */
final class Uc112RedsysIntentExpiryTest
{
    public function testRejectsExpiredPendingReplayBeforeReturningPaymentTerms(): void
    {
        $db = $this->db('2000-01-01 00:00:00');
        $db->visibleAtFirstRead = true;
        $error = Assert::throws(SifException::class, fn () => $this->service()->create(
            $db,
            $this->input('2000-01-01 00:00:00')
        ), 409);
        Assert::stringContainsString('expired and requires reconciliation', $error->getMessage());
        Assert::same(0, $db->inserts);
    }

    public function testRejectsMalformedPendingReplayBeforeReturningPaymentTerms(): void
    {
        $db = $this->db('2099-02-31 10:00:00');
        $db->visibleAtFirstRead = true;
        $error = Assert::throws(SifException::class, fn () => $this->service()->create(
            $db,
            $this->input('2099-02-31 10:00:00')
        ), 409);
        Assert::stringContainsString('expired and requires reconciliation', $error->getMessage());
        Assert::same(0, $db->inserts);
    }

    public function testFuturePendingEquivalentOrderStillReusesSnapshot(): void
    {
        $db = $this->db('2099-12-31 23:59:59');
        $db->visibleAtFirstRead = true;
        $result = $this->service()->create($db, $this->input('2099-12-31 23:59:59'));
        Assert::same(true, $result['idempotency_reused']);
        Assert::same('existing-uc112', $result['uuid_intent']);
        Assert::same(false, array_key_exists('snapshot', $result));
        Assert::same(0, $db->inserts);
    }

    public function testHistoricalNullDeadlineDoesNotAcquireInventedExpiry(): void
    {
        $db = $this->db(null);
        $db->visibleAtFirstRead = true;
        $result = $this->service()->create($db, $this->input(null));
        Assert::same(true, $result['idempotency_reused']);
        Assert::same(0, $db->inserts);
    }

    public function testRejectsNewAlreadyExpiredOrderBeforeInsert(): void
    {
        $db = $this->db(null);
        $db->winner = null;
        Assert::throws(SifException::class, fn () => $this->service()->create(
            $db,
            $this->input('2000-01-01 00:00:00')
        ), 422);
        Assert::same(0, $db->inserts);
    }

    public function testRejectsNewMalformedDeadlineBeforeInsert(): void
    {
        $db = $this->db(null);
        $db->winner = null;
        Assert::throws(SifException::class, fn () => $this->service()->create(
            $db,
            $this->input('2099-02-31 10:00:00')
        ), 422);
        Assert::same(0, $db->inserts);
    }

    public function testExpiredConcurrentWinnerCannotBecomeSuccessfulReplay(): void
    {
        $db = $this->db('2000-01-01 00:00:00');
        // First read misses; simulated INSERT loses a duplicate-key race.
        $error = Assert::throws(SifException::class, fn () => $this->service()->create(
            $db,
            $this->input('2099-12-31 23:59:59')
        ), 409);
        Assert::stringContainsString('expired and requires reconciliation', $error->getMessage());
        Assert::same(1, $db->inserts);
        Assert::same(1, $db->lockingReads);
    }

    public function testFreshFutureOrderInsertsSuccessfully(): void
    {
        $db = $this->db(null);
        $db->winner = null;
        $db->allowInsert = true;
        $result = $this->service()->create($db, $this->input('2099-12-31 23:59:59'));
        Assert::same(false, $result['idempotency_reused']);
        Assert::same('PENDING', $result['status']);
        Assert::same(1, $db->inserts);
        Assert::same(0, $db->lockingReads);
    }

    public function testNewNullDeadlineIsStillCompatibleWithLegacyCallers(): void
    {
        $db = $this->db(null);
        $db->winner = null;
        $db->allowInsert = true;
        $result = $this->service()->create($db, $this->input(null));
        Assert::same(false, $result['idempotency_reused']);
        Assert::same(1, $db->inserts);
    }

    public function testConcurrentFutureEquivalentWinnerReusesIdempotently(): void
    {
        $db = $this->db('2099-12-31 23:59:59');
        $result = $this->service()->create($db, $this->input('2099-12-31 23:59:59'));
        Assert::same(true, $result['idempotency_reused']);
        Assert::same('existing-uc112', $result['uuid_intent']);
        Assert::same(1, $db->inserts);
        Assert::same(1, $db->lockingReads);
    }

    public function testCaseDistinctDsOrderNeverReusesAnIndexedMatch(): void
    {
        $db = $this->db('2099-12-31 23:59:59');
        $db->visibleAtFirstRead = true;
        $db->winner['DS_ORDER'] = '2026uc11201';
        Assert::throws(SifException::class, fn () => $this->service()->create(
            $db,
            $this->input('2099-12-31 23:59:59')
        ), 409);
        Assert::same(0, $db->inserts);
    }

    public function testDistinctFrozenSnapshotStillConflictsForPendingOrder(): void
    {
        $db = $this->db('2099-12-31 23:59:59');
        $db->visibleAtFirstRead = true;
        $input = $this->input('2099-12-31 23:59:59');
        $input['snapshot']['reference'] = 'altered';
        Assert::throws(SifException::class, fn () => $this->service()->create($db, $input), 409);
        Assert::same(0, $db->inserts);
    }

    public function testReviewIntentIsNeverOfferedAsPendingReplay(): void
    {
        $db = $this->db('2099-12-31 23:59:59');
        $db->visibleAtFirstRead = true;
        $db->winner['STATUS'] = 'REVIEW';
        Assert::throws(SifException::class, fn () => $this->service()->create(
            $db,
            $this->input('2099-12-31 23:59:59')
        ), 409);
        Assert::same(0, $db->inserts);
    }

    private function service(): RedsysPaymentIntentService
    {
        return new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
    }

    private function input(?string $expiresAt): array
    {
        return [
            'ds_order' => '2026UC11201',
            'source_type' => 'GRUP',
            'idpag' => 42,
            'source_id' => '42',
            'expected_amount' => '12.30',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => ['reference' => 'uc112', 'items' => [1, 2]],
            'created_by' => 'test',
            'expires_at' => $expiresAt,
        ];
    }

    private function db(?string $expiresAt): Uc112ExpiryPdo
    {
        $db = new Uc112ExpiryPdo();
        $db->winner = [
            'UUID_INTENT' => 'existing-uc112',
            'DS_ORDER' => '2026UC11201',
            'STATUS' => 'PENDING',
            'IDPAG' => 42,
            'SOURCE_TYPE' => 'GRUP',
            'SOURCE_ID' => '42',
            'EXPECTED_AMOUNT' => '12.30',
            'CURRENCY' => 'EUR',
            'TERMINAL' => '1',
            'SNAPSHOT_JSON' => '{"reference":"uc112","items":[1,2]}',
            'CREATED_BY' => 'test',
            'EXPIRES_AT' => $expiresAt,
        ];
        return $db;
    }
}

final class Uc112ExpiryPdo extends \PDO
{
    public ?array $winner = null;
    public bool $visibleAtFirstRead = false;
    public int $inserts = 0;
    public int $lockingReads = 0;
    public bool $allowInsert = false;

    private bool $transaction=false;
    public function __construct() {}
    public function inTransaction(): bool {return $this->transaction;}
    public function beginTransaction(): bool {$this->transaction=true;return true;}
    public function commit(): bool {$this->transaction=false;return true;}
    public function rollBack(): bool {$this->transaction=false;return true;}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc112ExpiryStatement($this, $query);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') {
            throw new \LogicException('Unexpected query in UC-112 fake PDO: ' . $query);
        }
        return new Uc112ExpiryStatement($this, $query);
    }
}

final class Uc112ExpiryStatement extends \PDOStatement
{
    public function __construct(private Uc112ExpiryPdo $db, private string $sql) {}

    public function fetchColumn(int $column = 0): mixed {
        if($this->sql==='SELECT DATABASE()') return 'sif_test';
        if(str_contains($this->sql,'information_schema.TABLES')) return 0;
        if(preg_match('/^SELECT 1 FROM (redsys_signed_callback_evidence|redsys_notifications|payment_transaction|payment_external_receipt_claim|redsys_callback_queue)\\b/',$this->sql)) return false;
        throw new \LogicException('Unexpected scalar query');
    }

    public function errorCode(): ?string {return '00000';}
    public function execute(?array $params = null): bool
    {
        if(str_contains($this->sql,'information_schema.TABLES') || preg_match('/^SELECT 1 FROM (redsys_signed_callback_evidence|redsys_notifications|payment_transaction|payment_external_receipt_claim|redsys_callback_queue)\\b/',$this->sql)) return true;
        if (str_starts_with($this->sql, 'INSERT INTO redsys_payment_intent')) {
            $this->db->inserts++;
            if (!$this->db->allowInsert) {
                $error = new \PDOException('Simulated duplicate-key collision');
                $error->errorInfo = ['23000', 1062, 'simulated'];
                throw $error;
            }
            return true;
        }
        if (!str_starts_with($this->sql, 'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ?')) {
            throw new \LogicException('Unexpected query in UC-112 fake PDO');
        }
        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FOR UPDATE')) {
            $this->db->lockingReads++;
            return $this->db->winner ?: false;
        }
        return $this->db->visibleAtFirstRead ? ($this->db->winner ?: false) : false;
    }
}
