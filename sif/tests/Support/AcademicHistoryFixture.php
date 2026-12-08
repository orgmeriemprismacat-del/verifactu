<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

/**
 * Test-only fixture: the typed history query reads inscripcions twice.
 * MySQL cannot reopen a TEMPORARY table under a second alias. Use a
 * physical table only on the already guarded local sif_test* database.
 * Never remove an existing table: CREATE must succeed before we own it.
 */
trait AcademicHistoryFixture
{
    private ?\PDO $academicHistoryDb = null;
    private ?string $academicHistoryDatabase = null;
    private bool $academicGiftFixtureCreated = false;

    private function createAcademicHistoryTables(\PDO $db, string $enrollmentDdl): void
    {
        $config = require dirname(__DIR__, 2) . '/config/sif.php';
        TestDatabase::assertSafeTestConfig($config);
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if (preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $database) !== 1
            || $this->academicHistoryDb !== null
            || !str_starts_with($enrollmentDdl, 'CREATE TABLE inscripcions (')) {
            throw new \LogicException('Unsafe or duplicate academic history fixture');
        }

        // Without IF NOT EXISTS: a pre-existing table must never be adopted.
        if ($db->exec($enrollmentDdl) === false) {
            throw new \RuntimeException('Could not create academic history fixture');
        }
        $this->academicHistoryDb = $db;
        $this->academicHistoryDatabase = $database;
        if ($db->exec(
            'CREATE TEMPORARY TABLE regal (
                ID INT PRIMARY KEY,
                CODI VARCHAR(200) NOT NULL,
                USAT INT NULL,
                FACT_REL BIGINT NULL
            )'
        ) === false) {
            throw new \RuntimeException('Could not create gift history fixture');
        }
        $this->academicGiftFixtureCreated = true;
    }

    private function cleanupAcademicHistoryTables(): void
    {
        $db = $this->academicHistoryDb;
        if ($db === null) {
            return;
        }
        if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== $this->academicHistoryDatabase) {
            throw new \LogicException('Academic fixture database changed; refusing cleanup');
        }
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        try {
            if ($this->academicGiftFixtureCreated) {
                if ($db->exec('DROP TEMPORARY TABLE regal') === false) {
                    throw new \RuntimeException('Could not remove gift fixture');
                }
                $this->academicGiftFixtureCreated = false;
            }
        } finally {
            if ($db->exec('DROP TABLE inscripcions') === false) {
                throw new \RuntimeException('Could not remove academic history fixture');
            }
            $this->academicHistoryDb = null;
            $this->academicHistoryDatabase = null;
        }
    }
}
