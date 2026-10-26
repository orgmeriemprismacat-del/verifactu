<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocValidationDecisionRepository;
use Prisma\Sif\Service\UsocValidationDecisionService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class UsocValidationDecisionServiceTest
{
    public function testMysqlGeneratedActiveInscriptionIndexIsVerifiedAndEnforced(): void
    {
        $db = TestDatabase::fresh();
        $schema = (new \Prisma\Sif\Database\UsocValidationSerializationSchemaInspector())->inspect($db);
        Assert::same(true, $schema['ready']);
        $insert = $db->prepare(
            "INSERT INTO usoc_validation_decision
                (UUID_DECISION,REQUEST_ID,CORRELATION_ID,ID_INSC,DESIRED_VALID_DESC,
                 STATE,ACTOR_ID,LEGACY_BEFORE_VALID_DESC)
             VALUES (UUID(),?,'synthetic-index-proof',880,1,'REQUESTED','qa',0)"
        );
        $insert->execute(['first-active-decision']);
        $error = Assert::throws(\PDOException::class, fn () => $insert->execute(['second-active-decision']));
        Assert::same(1062, $error->errorInfo[1]);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM usoc_validation_decision')->fetchColumn());
        $db->exec("UPDATE usoc_validation_decision SET STATE='COMMITTED'");
        $insert->execute(['second-active-decision']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM usoc_validation_decision')->fetchColumn());
    }

    public function testBeginCreatesRequestedAndRetryAfterLegacyMutationAutoCommitsWithoutReapply(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $first = $service->begin(
            $db,
            $legacy,
            'req-usoc-validation-1',
            880,
            1,
            'secretaria-test',
            ['ADMIN']
        );

        Assert::same(true, $first['tracked']);
        Assert::same('REQUESTED', $first['state']);
        Assert::same(true, $first['should_apply_legacy']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM usoc_validation_decision')->fetchColumn());

        $legacy->exec('UPDATE inscripcions SET VALID_DESC = 1 WHERE ID = 880');

        $retry = $service->begin(
            $db,
            $legacy,
            'req-usoc-validation-1',
            880,
            1,
            'secretaria-test',
            ['ADMIN']
        );

        Assert::same(true, $retry['tracked']);
        Assert::same('COMMITTED', $retry['state']);
        Assert::same(false, $retry['should_apply_legacy']);
        Assert::same(1, $retry['legacy_valid_desc']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM usoc_validation_decision')->fetchColumn());
        Assert::same('COMMITTED', (string) $db->query('SELECT STATE FROM usoc_validation_decision')->fetchColumn());
    }

    public function testCompleteCommitsOnlyAfterLegacyReachedDesiredState(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-validation-2',
            880,
            2,
            'secretaria-test',
            ['ADMIN']
        );

        $pending = $service->complete($db, $legacy, 'req-usoc-validation-2', 'secretaria-test');
        Assert::same('REQUESTED', $pending['state']);
        Assert::same(true, $pending['should_apply_legacy']);

        $legacy->exec('UPDATE inscripcions SET VALID_DESC = 2 WHERE ID = 880');

        $committed = $service->complete($db, $legacy, 'req-usoc-validation-2', 'secretaria-test');
        Assert::same('COMMITTED', $committed['state']);
        Assert::same(false, $committed['should_apply_legacy']);
        Assert::same(2, $committed['legacy_valid_desc']);
    }

    public function testConflictingLegacyDecisionMovesRequestToReviewRequired(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-validation-3',
            880,
            1,
            'secretaria-test',
            ['ADMIN']
        );

        $legacy->exec('UPDATE inscripcions SET VALID_DESC = 2 WHERE ID = 880');

        $result = $service->complete($db, $legacy, 'req-usoc-validation-3', 'secretaria-test');

        Assert::same('REVIEW_REQUIRED', $result['state']);
        Assert::same(false, $result['should_apply_legacy']);
        Assert::same('LEGACY_DECISION_CONFLICT', $result['review_reason']);
    }

    public function testDeniedUsocCommitsAfterLegacyReclassifiesDiscountType(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-denied-reclassified',
            880,
            2,
            'secretaria-test',
            ['ADMIN']
        );

        $legacy->exec('UPDATE inscripcions SET TIPUS_DESC = 1, VALID_DESC = 2 WHERE ID = 880');

        $result = $service->complete(
            $db,
            $legacy,
            'req-usoc-denied-reclassified',
            'secretaria-test'
        );

        Assert::same('COMMITTED', $result['state']);
        Assert::same(2, $result['legacy_valid_desc']);
        Assert::same(false, $result['should_apply_legacy']);
    }

    public function testRetryOfDeniedUsocReconcilesExistingDecisionAfterLegacyReclassification(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-denied-retry',
            880,
            2,
            'secretaria-test',
            ['ADMIN']
        );

        $legacy->exec('UPDATE inscripcions SET TIPUS_DESC = 0, VALID_DESC = 2 WHERE ID = 880');

        $retry = $service->begin(
            $db,
            $legacy,
            'req-usoc-denied-retry',
            880,
            2,
            'secretaria-test',
            ['ADMIN']
        );

        Assert::same(true, $retry['tracked']);
        Assert::same('COMMITTED', $retry['state']);
        Assert::same(2, $retry['legacy_valid_desc']);
        Assert::same(false, $retry['should_apply_legacy']);
    }

    public function testDeniedUsocWithUnexpectedLegacyTypeRequiresReview(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-denied-unexpected-type',
            880,
            2,
            'secretaria-test',
            ['ADMIN']
        );

        $legacy->exec('UPDATE inscripcions SET TIPUS_DESC = 5, VALID_DESC = 2 WHERE ID = 880');

        $result = $service->complete(
            $db,
            $legacy,
            'req-usoc-denied-unexpected-type',
            'secretaria-test'
        );

        Assert::same('REVIEW_REQUIRED', $result['state']);
        Assert::same('LEGACY_NO_LONGER_USOC', $result['review_reason']);
    }

    public function testApprovedUsocStillRequiresLegacyTypeToRemainUsoc(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-approved-type-drift',
            880,
            1,
            'secretaria-test',
            ['ADMIN']
        );

        $legacy->exec('UPDATE inscripcions SET TIPUS_DESC = 0, VALID_DESC = 1 WHERE ID = 880');

        $result = $service->complete(
            $db,
            $legacy,
            'req-usoc-approved-type-drift',
            'secretaria-test'
        );

        Assert::same('REVIEW_REQUIRED', $result['state']);
        Assert::same('LEGACY_NO_LONGER_USOC', $result['review_reason']);
    }

    public function testCommittedUsocDecisionRejectsIncompatibleLegacyTypeDrift(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-committed-type-drift',
            880,
            1,
            'secretaria-test',
            ['ADMIN']
        );
        $legacy->exec('UPDATE inscripcions SET VALID_DESC = 1 WHERE ID = 880');
        Assert::same(
            'COMMITTED',
            $service->complete(
                $db,
                $legacy,
                'req-usoc-committed-type-drift',
                'secretaria-test'
            )['state']
        );

        $legacy->exec('UPDATE inscripcions SET TIPUS_DESC = 5 WHERE ID = 880');
        Assert::throws(SifException::class, function () use ($db, $legacy, $service): void {
            $service->complete(
                $db,
                $legacy,
                'req-usoc-committed-type-drift',
                'secretaria-test'
            );
        }, 409);
    }

    public function testSameRequestIdCannotBeReusedForDifferentDecision(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-validation-4',
            880,
            1,
            'secretaria-test',
            ['ADMIN']
        );

        Assert::throws(SifException::class, function () use ($db, $legacy, $service): void {
            $service->begin(
                $db,
                $legacy,
                'req-usoc-validation-4',
                880,
                2,
                'secretaria-test',
                ['ADMIN']
            );
        }, 409);
    }


    public function testDifferentRequestCannotRaceSamePendingInscription(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $first = $service->begin(
            $db,
            $legacy,
            'req-usoc-validation-race-a',
            880,
            1,
            'secretaria-a',
            ['ADMIN']
        );

        Assert::same('REQUESTED', $first['state']);

        Assert::throws(SifException::class, function () use ($db, $legacy, $service): void {
            $service->begin(
                $db,
                $legacy,
                'req-usoc-validation-race-b',
                880,
                2,
                'secretaria-b',
                ['ADMIN']
            );
        }, 409);

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM usoc_validation_decision
                 WHERE ID_INSC = 880 AND STATE = 'REQUESTED'"
            )->fetchColumn()
        );
    }

    /**
     * These are two real PDO/MySQL connections, not a single-session replay.
     * The calls here are sequential; a fully overlapping two-worker race
     * remains a separate integration gate.
     */
    public function testSecondMysqlConnectionCannotOwnSamePendingUsocInscription(): void
    {
        $db = TestDatabase::fresh();
        $secondConnection = TestDatabase::connect();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        Assert::same(
            (string) $db->query('SELECT DATABASE()')->fetchColumn(),
            (string) $secondConnection->query('SELECT DATABASE()')->fetchColumn()
        );
        $created = $service->begin(
            $db,
            $legacy,
            'req-usoc-connection-a',
            880,
            1,
            'secretaria-a',
            ['ADMIN']
        );
        Assert::same('REQUESTED', $created['state']);

        Assert::throws(SifException::class, function () use (
            $secondConnection,
            $legacy,
            $service
        ): void {
            $service->begin(
                $secondConnection,
                $legacy,
                'req-usoc-connection-b',
                880,
                2,
                'secretaria-b',
                ['ADMIN']
            );
        }, 409);

        Assert::same(
            1,
            (int) $secondConnection->query(
                "SELECT COUNT(*) FROM usoc_validation_decision
                 WHERE ID_INSC = 880 AND STATE = 'REQUESTED'"
            )->fetchColumn()
        );
    }

    public function testNonUsocDiscountIsNotTrackedAndMayContinueLegacyFlow(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(2, 0);

        $result = $this->service()->begin(
            $db,
            $legacy,
            'req-other-discount-1',
            880,
            1,
            'secretaria-test',
            ['ADMIN']
        );

        Assert::same(false, $result['tracked']);
        Assert::same('NOT_USOC', $result['reason']);
        Assert::same(true, $result['should_apply_legacy']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_validation_decision')->fetchColumn());
    }

    public function testCommittedDecisionDetectsLaterLegacyDrift(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-validation-drift',
            880,
            1,
            'secretaria-test',
            ['ADMIN']
        );
        $legacy->exec('UPDATE inscripcions SET VALID_DESC = 1 WHERE ID = 880');
        $service->complete($db, $legacy, 'req-usoc-validation-drift', 'secretaria-test');

        $legacy->exec('UPDATE inscripcions SET VALID_DESC = 2 WHERE ID = 880');

        Assert::throws(SifException::class, function () use ($db, $legacy, $service): void {
            $service->begin(
                $db,
                $legacy,
                'req-usoc-validation-drift',
                880,
                1,
                'secretaria-test',
                ['ADMIN']
            );
        }, 409);

        Assert::throws(SifException::class, function () use ($db, $legacy, $service): void {
            $service->complete(
                $db,
                $legacy,
                'req-usoc-validation-drift',
                'secretaria-test'
            );
        }, 409);
    }

    public function testCompleteRejectsAnotherActor(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb(4, 0);
        $service = $this->service();

        $service->begin(
            $db,
            $legacy,
            'req-usoc-validation-5',
            880,
            1,
            'secretaria-a',
            ['ADMIN']
        );

        Assert::throws(SifException::class, function () use ($db, $legacy, $service): void {
            $service->complete($db, $legacy, 'req-usoc-validation-5', 'secretaria-b');
        }, 403);
    }

    private function service(): UsocValidationDecisionService
    {
        return new UsocValidationDecisionService(
            new UsocValidationDecisionRepository(new UuidGenerator())
        );
    }

    private function legacyDb(int $tipusDesc, int $validDesc): \PDO
    {
        $dsn = (string) getenv('SIF_LEGACY_DB_DSN');
        $user = (string) getenv('SIF_LEGACY_DB_USER');
        $password = (string) getenv('SIF_LEGACY_DB_PASSWORD');
        if ($dsn === '') {
            throw new \RuntimeException('SIF_LEGACY_DB_DSN is required for USOC validation decision tests');
        }

        TestDatabase::assertSafeLegacyTestConfig([
            'env' => (string) getenv('SIF_ENV'),
            'db' => ['dsn' => $dsn],
        ]);
        $db = new \PDO($dsn, $user, $password, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $actualDatabase = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $actualDatabase)) {
            throw new \RuntimeException('Refusing destructive legacy fixture outside sif_legacy_test*');
        }
        $db->exec('DROP TABLE IF EXISTS inscripcions');
        $db->exec(
            'CREATE TABLE inscripcions (
                ID BIGINT PRIMARY KEY,
                TIPUS_DESC INT NOT NULL,
                VALID_DESC INT NOT NULL
            ) ENGINE=InnoDB'
        );
        $stmt = $db->prepare(
            'INSERT INTO inscripcions (ID, TIPUS_DESC, VALID_DESC) VALUES (880, ?, ?)'
        );
        $stmt->execute([$tipusDesc, $validDesc]);

        return $db;
    }
}
