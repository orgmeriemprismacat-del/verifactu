<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Read-only check of the committed migration and its projection in expectedSchema().
 * Does not connect to MySQL or apply any DDL.
 */
final class AeatReleaseMigrationDeclarationTest
{
    public function testReleaseMigrationIsAdditiveAndPreservesExistingAttempts(): void
    {
        $filename = '2026_10_08_000001_add_aeat_attempt_release_id.sql';
        $path = dirname(__DIR__, 2) . '/database/migrations/' . $filename;
        $sql = file_get_contents($path);
        if (!is_string($sql)) {
            Assert::fail('AEAT release migration is missing');
        }

        Assert::stringContainsString('ALTER TABLE aeat_submission_attempt', $sql);
        Assert::stringContainsString(
            'ADD COLUMN RELEASE_ID VARCHAR(128) NULL AFTER ENDPOINT_CODE',
            $sql
        );
        Assert::stringContainsString(
            'ADD KEY idx_aeat_attempt_release (ENVIRONMENT, RELEASE_ID)',
            $sql
        );
        foreach (['DROP ', 'TRUNCATE ', 'DELETE ', 'UPDATE aeat_submission_attempt'] as $forbidden) {
            if (str_contains(strtoupper($sql), strtoupper($forbidden))) {
                Assert::fail('AEAT release migration must be additive: ' . $forbidden);
            }
        }
    }

    public function testMigrationRunnerProjectsExactlyOneReleaseIdColumn(): void
    {
        $runner = new MigrationRunner(dirname(__DIR__, 2) . '/database');
        $columns = $runner->expectedSchema()['aeat_submission_attempt'] ?? [];
        $releases = array_values(array_filter(
            $columns,
            static fn (string $column): bool => strtoupper($column) === 'RELEASE_ID'
        ));

        Assert::same(1, count($releases));
        Assert::same(true, in_array('ENVIRONMENT', $columns, true));
        Assert::same(true, in_array('ENDPOINT_CODE', $columns, true));
        Assert::same(true, in_array('REQUEST_HASH', $columns, true));
    }
}
