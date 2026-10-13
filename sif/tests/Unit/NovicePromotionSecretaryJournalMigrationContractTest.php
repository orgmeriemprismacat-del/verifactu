<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

final class NovicePromotionSecretaryJournalMigrationContractTest
{
    public function testJournalMigrationIsImmutableAndRecipientHashesUseAnAdditiveMigration(): void
    {
        $base = dirname(__DIR__, 2) . '/database/migrations/';
        $originalPath = $base . '2026_10_09_000038_add_novice_secretary_decision_journal.sql';
        $extensionPath = $base . '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql';
        $original = file_get_contents($originalPath);
        $extension = file_get_contents($extensionPath);
        if (!is_string($original) || !is_string($extension)) {
            throw new \RuntimeException('UC-111 migrations must be present before testing delivery.');
        }

        // The migration ledger records SHA-256 of each applied file, so the
        // second PR cannot amend the original after it has been applied.
        Assert::same(true, str_contains($original, 'CREATE TABLE IF NOT EXISTS novice_secretary_decision_journal'));
        Assert::same(false, str_contains($original, 'STUDENT_RECIPIENT_HASH'));
        Assert::same(false, str_contains($original, 'SECRETARY_RECIPIENT_HASH'));
        Assert::same(true, str_contains($extension, 'ALTER TABLE novice_secretary_decision_journal'));
        Assert::same(true, str_contains($extension, 'ADD COLUMN STUDENT_RECIPIENT_HASH CHAR(64) NULL'));
        Assert::same(true, str_contains($extension, 'ADD COLUMN SECRETARY_RECIPIENT_HASH CHAR(64) NULL'));
        Assert::same(true, basename($originalPath) < basename($extensionPath));
    }
    public function testJournalMembershipLookupIsIndexedAdditively(): void
    {
        $base = dirname(__DIR__, 2) . '/database/migrations/';
        $extension = (string) file_get_contents(
            $base . '2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql'
        );
        Assert::same(true, str_contains($extension, 'ALTER TABLE novice_secretary_decision_journal'));
        Assert::same(true, str_contains(
            $extension,
            'idx_uc111_journal_student_notice (STUDENT_UUID_NOTIFICATION)'
        ));
        Assert::same(true, str_contains(
            $extension,
            'idx_uc111_journal_secretary_notice (SECRETARY_UUID_NOTIFICATION)'
        ));
        Assert::same(false, str_contains(
            (string) file_get_contents($base . '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql'),
            'idx_uc111_journal_student_notice'
        ));
    }

}
