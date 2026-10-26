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
        Assert::same('0630Race0001', $result['ds_order']);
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

    public function testPendingReplayReturnsContractWithoutPrivateSnapshot(): void
    {
        $db = $this->raceDb();
        $reused = $this->service()->create($db, $this->input());

        Assert::same('PENDING', $reused['status']);
        Assert::same('12.30', $reused['expected_amount']);
        Assert::same('GRUP', $reused['source_type']);
        Assert::same('42', $reused['source_id']);
        Assert::same(true, $reused['idempotency_reused']);
        Assert::same(false, array_key_exists('snapshot', $reused));
        Assert::same(false, array_key_exists('billing', $reused));
        $this->assertPublicContract($reused);
    }

    public function testExistingIntentOnFirstSelectNeverInserts(): void
    {
        $db = $this->raceDb();
        $db->initialVisible = true;
        $reused = $this->service()->create($db, $this->input());

        Assert::same('existing-uuid', $reused['uuid_intent']);
        Assert::same(true, $reused['idempotency_reused']);
        Assert::same(0, $db->insertsAttempted);
        Assert::same(1, $db->lockingReads);
    }

    public function testDifferentCaseDsOrderFoundInitiallyIsConflict409(): void
    {
        $db = $this->raceDb();
        $db->initialVisible = true;
        // The DB unique index uses a case-insensitive collation.
        $db->winner['DS_ORDER'] = '0630race0001';

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        }, 409);
        Assert::same(0, $db->insertsAttempted);
        Assert::same(1, $db->lockingReads);
    }

    public function testDifferentCaseDsOrderAfterInsertRaceIsConflict409(): void
    {
        $db = $this->raceDb();
        $db->winner['DS_ORDER'] = '0630race0001';

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        }, 409);
        Assert::same(1, $db->insertsAttempted);
        Assert::same(1, $db->lockingReads);
    }

    public function testNonPendingFirstReadRequiresReconciliation(): void
    {
        foreach (['REVIEW', 'CANCELLED', 'EXPIRED', 'PROCESSED', 'UNKNOWN', ''] as $status) {
            $db = $this->raceDb();
            $db->initialVisible = true;
            $db->winner['STATUS'] = $status;
            $error = Assert::throws(SifException::class, function () use ($db): void {
                $this->service()->create($db, $this->input());
            }, 409);
            Assert::same('Redsys payment intent is not pending; reconcile before retry', $error->getMessage());
            Assert::same(0, $db->insertsAttempted);
            Assert::same(1, $db->lockingReads);
        }
    }

    public function testNonPendingRaceWinnerRequiresReconciliation(): void
    {
        foreach (['REVIEW', 'CANCELLED', 'EXPIRED', 'PROCESSED', 'UNKNOWN', ''] as $status) {
            $db = $this->raceDb();
            $db->winner['STATUS'] = $status;
            $error = Assert::throws(SifException::class, function () use ($db): void {
                $this->service()->create($db, $this->input());
            }, 409);
            Assert::same('Redsys payment intent is not pending; reconcile before retry', $error->getMessage());
            Assert::same(1, $db->insertsAttempted);
            Assert::same(1, $db->lockingReads);
        }
    }

    public function testEveryMaterialIdentityChangeConflictsOnBothReadPaths(): void
    {
        $changes = [
            'DS_ORDER' => '0630Other001', 'IDPAG' => 7, 'SOURCE_TYPE' => 'PACK',
            'SOURCE_ID' => '43', 'EXPECTED_AMOUNT' => '12.31', 'CURRENCY' => 'USD',
            'TERMINAL' => '2', 'CREATED_BY' => 'other-actor',
            'EXPIRES_AT' => '2099-01-01 00:00:00',
        ];
        foreach ([true, false] as $initialVisible) {
            foreach ($changes as $field => $value) {
                $db = $this->raceDb();
                $db->initialVisible = $initialVisible;
                $db->winner[$field] = $value;
                $this->assertIdentityConflict($db);
            }
        }
    }

    public function testInvalidStoredSnapshotConflictsOnBothReadPaths(): void
    {
        foreach ([true, false] as $initialVisible) {
            foreach (['{broken', 'null', '"scalar"'] as $snapshot) {
                $db = $this->raceDb();
                $db->initialVisible = $initialVisible;
                $db->winner['SNAPSHOT_JSON'] = $snapshot;
                $this->assertIdentityConflict($db);
            }
        }
    }

    public function testListOrderIsMaterialOnBothReadPaths(): void
    {
        foreach ([true, false] as $initialVisible) {
            $db = $this->raceDb();
            $db->initialVisible = $initialVisible;
            $db->winner['SNAPSHOT_JSON'] = '{"items":[2,1],"reference":"example"}';
            $this->assertIdentityConflict($db);
        }
    }

    public function testFreshInsertPersistsIntentOnlyAndReturnsLimitedContract(): void
    {
        $db = $this->raceDb();
        $db->failInsert = false;
        $result = $this->service()->create($db, $this->input());
        Assert::same(false, $result['idempotency_reused']);
        Assert::same('PENDING', $result['status']);
        Assert::same(1, $db->insertsAttempted);
        Assert::same(0, $db->lockingReads);
        Assert::same($result['uuid_intent'], $db->insertParams[0]);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/D', $result['uuid_intent']);
        Assert::same('0630Race0001', $db->insertParams[1]);
        Assert::same('12.30', $db->insertParams[5]);
        Assert::same($this->input()['snapshot'], json_decode($db->insertParams[8], true));
        Assert::same('PENDING', $db->insertParams[9]);
        $this->assertPublicContract($result);
        // The double rejects every query other than the intent SELECT/INSERT.
        // This establishes this boundary, not the effects of upstream wrappers.
    }

    public function testOtherUniqueViolationPreservesOriginalException(): void
    {
        $db = $this->raceDb();
        $db->winner = null;
        $error = Assert::throws(\PDOException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        });
        Assert::same($db->lastInsertException, $error);
        Assert::same(1, $db->insertsAttempted);
        Assert::same(1, $db->lockingReads);
    }

    public function testExpiredPendingInitialReadRequiresReconciliation(): void
    {
        $db = $this->raceDb();
        $db->initialVisible = true;
        $db->winner['EXPIRES_AT'] = '2000-01-01 00:00:00';
        $input = $this->input();
        $input['expires_at'] = '2000-01-01 00:00:00';

        $error = Assert::throws(SifException::class, function () use ($db, $input): void {
            $this->service()->create($db, $input);
        }, 409);
        Assert::same('Redsys payment intent expired and requires reconciliation before retry', $error->getMessage());
        Assert::same(0, $db->insertsAttempted);
    }

    public function testExpiredRaceWinnerRejectsEvenWhenNewCandidateIsFresh(): void
    {
        $db = $this->raceDb();
        $db->winner['EXPIRES_AT'] = '2000-01-01 00:00:00';
        $input = $this->input();
        $input['expires_at'] = '2099-01-01 00:00:00';

        $error = Assert::throws(SifException::class, function () use ($db, $input): void {
            $this->service()->create($db, $input);
        }, 409);
        Assert::same('Redsys payment intent expired and requires reconciliation before retry', $error->getMessage());
        Assert::same(1, $db->insertsAttempted);
        Assert::same(1, $db->lockingReads);
    }

    public function testNewIntentWithPastDeadlineRejectedBeforeInsert(): void
    {
        $db = $this->raceDb();
        $db->winner = null;
        $db->failInsert = false;
        $input = $this->input();
        $input['expires_at'] = '2000-01-01 00:00:00';

        Assert::throws(SifException::class, function () use ($db, $input): void {
            $this->service()->create($db, $input);
        }, 422);
        Assert::same(0, $db->insertsAttempted);
    }

    public function testMalformedDeadlineRejectedBeforeInsert(): void
    {
        foreach (['2099-02-31 00:00:00', '2099-01-01T00:00:00Z', 'not-a-date'] as $raw) {
            $db = $this->raceDb();
            $db->winner = null;
            $db->failInsert = false;
            $input = $this->input();
            $input['expires_at'] = $raw;
            Assert::throws(SifException::class, function () use ($db, $input): void {
                $this->service()->create($db, $input);
            }, 422);
            Assert::same(0, $db->insertsAttempted);
        }
    }

    public function testFutureDeadlineMayBeReusedOnBothReadPaths(): void
    {
        foreach ([true, false] as $firstRead) {
            $db = $this->raceDb();
            $db->initialVisible = $firstRead;
            $db->winner['EXPIRES_AT'] = '2099-01-01 00:00:00';
            $input = $this->input();
            $input['expires_at'] = '2099-01-01 00:00:00';
            $result = $this->service()->create($db, $input);
            Assert::same('PENDING', $result['status']);
            Assert::same(true, $result['idempotency_reused']);
            Assert::same($firstRead ? 0 : 1, $db->insertsAttempted);
            Assert::same(1, $db->lockingReads);
        }
    }

    public function testInvalidBankOrderNeverReachesDatabase(): void
    {
        $invalid = [
            '123', 'ABCD1234', '1234567890123', '1234-invalid',
            '1234 invalid', '1234/1234', "1234\nX", '1234é',
            ' 1234', '1234 ', "1234\t",
        ];
        foreach ($invalid as $badOrder) {
            $db = $this->raceDb();
            $db->winner = null;
            $db->failInsert = false;
            $input = $this->input();
            $input['ds_order'] = $badOrder;

            $error = Assert::throws(SifException::class, function () use ($db, $input): void {
                $this->service()->create($db, $input);
            }, 422);
            Assert::same(
                'Redsys payment intent DS_ORDER must be 4-12 alphanumeric characters and start with four digits',
                $error->getMessage()
            );
            Assert::same(0, $db->insertsAttempted);
            Assert::same(0, $db->lockingReads);
        }
    }

    public function testBankOrderBoundaryLengthsCanCreateFreshIntents(): void
    {
        foreach (['1234', '1234AbCd5678', '987654321012'] as $bankOrder) {
            $db = $this->raceDb();
            $db->winner = null;
            $db->failInsert = false;
            $input = $this->input();
            $input['ds_order'] = $bankOrder;
            $result = $this->service()->create($db, $input);
            Assert::same($bankOrder, $result['ds_order']);
            Assert::same(false, $result['idempotency_reused']);
            Assert::same(1, $db->insertsAttempted);
            Assert::same(0, $db->lockingReads);
        }
    }

    public function testUnsupportedThreeLetterCurrenciesRejectedBeforeDatabase(): void
    {
        foreach (['USD', 'GBP', 'JPY', 'EUR ', ' EUR', 'EURO'] as $currency) {
            $db = $this->raceDb();
            $db->winner = null;
            $db->failInsert = false;
            $input = $this->input();
            $input['currency'] = $currency;
            $error = Assert::throws(SifException::class, function () use ($db, $input): void {
                $this->service()->create($db, $input);
            }, 422);
            Assert::same('Redsys payment intent currency must be EUR', $error->getMessage());
            Assert::same(0, $db->insertsAttempted);
            Assert::same(0, $db->lockingReads);
        }
    }

    public function testInvalidBankTerminalsRejectedBeforeDatabase(): void
    {
        foreach (['ABC', '1234', '01x', ' 1', '1 ', "1\n", '+1', '1.0'] as $terminal) {
            $db = $this->raceDb();
            $db->winner = null;
            $db->failInsert = false;
            $input = $this->input();
            $input['terminal'] = $terminal;
            $error = Assert::throws(SifException::class, function () use ($db, $input): void {
                $this->service()->create($db, $input);
            }, 422);
            Assert::same('Redsys payment intent terminal must be 1-3 digits', $error->getMessage());
            Assert::same(0, $db->insertsAttempted);
            Assert::same(0, $db->lockingReads);
        }
    }

    public function testEuroAndBankTerminalBoundariesAcceptedForFreshIntents(): void
    {
        foreach (['1', '01', '001', '123'] as $terminal) {
            $db = $this->raceDb();
            $db->winner = null;
            $db->failInsert = false;
            $input = $this->input();
            $input['currency'] = 'eur';
            $input['terminal'] = $terminal;
            $result = $this->service()->create($db, $input);
            Assert::same('EUR', $result['currency']);
            Assert::same($terminal, $result['terminal']);
            Assert::same('PENDING', $result['status']);
            Assert::same(1, $db->insertsAttempted);
            Assert::same(0, $db->lockingReads);
        }
    }

    public function testInvalidBankIdentityCannotReachGiftCommercialLedger(): void
    {
        foreach ([
            ['ds_order', 'BAD-ORDER'],
            ['currency', 'USD'],
            ['terminal', 'ABC'],
        ] as [$field, $bad]) {
            $db = $this->raceDb();
            $db->winner = null;
            $db->failInsert = false;
            $input = $this->input();
            $input['source_type'] = 'REGAL';
            $input['source_id'] = '77';
            $input['snapshot'] = [
                'gift' => ['ID' => 77, 'IMPORT' => '12.30', 'CODI' => 'UC063-GIFT-77'],
            ];
            $input[$field] = $bad;

            // The fake PDO throws on commercial_operation SELECT. Reaching
            // the gift ledger therefore fails this expected 422 assertion.
            Assert::throws(SifException::class, function () use ($db, $input): void {
                $this->service()->create($db, $input);
            }, 422);
            Assert::same(0, $db->insertsAttempted);
            Assert::same(0, $db->lockingReads);
        }
    }

    private function assertIdentityConflict(Uc063RacePdo $db): void
    {
        $error = Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->input());
        }, 409);
        Assert::same('Redsys payment intent DS_ORDER already exists with different data', $error->getMessage());
        Assert::same($db->initialVisible ? 0 : 1, $db->insertsAttempted);
        Assert::same(1, $db->lockingReads);
    }

    private function assertPublicContract(array $result): void
    {
        $expected = ['uuid_intent', 'ds_order', 'status', 'idempotency_reused',
            'idpag', 'source_type', 'source_id', 'expected_amount', 'currency', 'terminal'];
        $actual = array_keys($result);
        sort($expected);
        sort($actual);
        Assert::same($expected, $actual);
        Assert::same(42, $result['idpag']);
        Assert::same('GRUP', $result['source_type']);
        Assert::same('42', $result['source_id']);
        Assert::same('12.30', $result['expected_amount']);
        Assert::same('EUR', $result['currency']);
        Assert::same('1', $result['terminal']);
    }

    public function testReplayRejectsEvidenceInEachCanonicalBankSource(): void
    {
        foreach(['redsys_signed_callback_evidence','redsys_notifications','payment_transaction',
            'payment_external_receipt_claim','redsys_callback_queue'] as $source) {
            $db=$this->raceDb();$db->initialVisible=true;$db->evidenceSource=$source;
            Assert::throws(SifException::class,fn()=>$this->service()->create($db,$this->input()),409);
            Assert::same(0,$db->insertsAttempted);
            Assert::same(false,$db->inTransaction());
        }
    }

    public function testFailedEvidenceReadCannotBecomeAnEquivalentReplay(): void
    {
        $db=$this->raceDb();$db->initialVisible=true;$db->evidenceReadError=true;
        Assert::throws(SifException::class,fn()=>$this->service()->create($db,$this->input()),503);
        Assert::same(0,$db->insertsAttempted);
        Assert::same(false,$db->inTransaction());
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
            'ds_order' => '0630Race0001',
            'source_type' => 'GRUP',
            'idpag' => 42,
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
            'DS_ORDER' => '0630Race0001',
            'STATUS' => 'PENDING',
            'IDPAG' => 42,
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
    public ?string $evidenceSource=null;
    public bool $evidenceReadError=false;
    public string $sqlState = '23000';
    public int $driverCode = 1062;
    public int $lockingReads = 0;
    public int $insertsAttempted = 0;
    public bool $initialVisible = false;
    public bool $failInsert = true;
    public array $insertParams = [];
    public ?\PDOException $lastInsertException = null;

    private bool $transaction=false;
    public function __construct() {}
    public function inTransaction(): bool {return $this->transaction;}
    public function beginTransaction(): bool {$this->transaction=true;return true;}
    public function commit(): bool {$this->transaction=false;return true;}
    public function rollBack(): bool {$this->transaction=false;return true;}

    public function query(string $query,?int $fetchMode=null,mixed ...$args): \PDOStatement|false {
        if($query!=='SELECT DATABASE()') throw new \LogicException('Unexpected database query');
        return new Uc063RaceStatement($this,$query);
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc063RaceStatement($this, $query);
    }
}

final class Uc063RaceStatement extends \PDOStatement
{
    public function __construct(private Uc063RacePdo $db, private string $sql) {}

    public function errorCode(): ?string {return $this->db->evidenceReadError?'HY000':'00000';}
    public function fetchColumn(int $column=0): mixed {
        if($this->sql==='SELECT DATABASE()') return 'sif_test';
        if(str_contains($this->sql,'information_schema.TABLES')) return 0;
        if(preg_match('/^SELECT 1 FROM (redsys_signed_callback_evidence|redsys_notifications|payment_transaction|payment_external_receipt_claim|redsys_callback_queue)\\b/',$this->sql,$source)) return $this->db->evidenceSource===$source[1]?1:false;
        throw new \LogicException('Unexpected scalar query');
    }
    public function execute(?array $params = null): bool
    {
        if(str_contains($this->sql,'information_schema.TABLES') || preg_match('/^SELECT 1 FROM (redsys_signed_callback_evidence|redsys_notifications|payment_transaction|payment_external_receipt_claim|redsys_callback_queue)\\b/',$this->sql)) return true;
        if (str_starts_with($this->sql, 'INSERT INTO redsys_payment_intent')) {
            $this->db->insertsAttempted++;
            $this->db->insertParams = $params ?? [];
            if (!$this->db->failInsert) {
                return true;
            }
            $error = new \PDOException('Simulated database constraint failure');
            $error->errorInfo = [$this->db->sqlState, $this->db->driverCode, 'simulated'];
            $this->db->lastInsertException = $error;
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
