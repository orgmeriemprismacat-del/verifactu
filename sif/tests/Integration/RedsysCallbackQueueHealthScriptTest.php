<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysCallbackQueueHealthScriptTest
{
    public function testEmptyQueueIsStructurallyHealthyAndReadOnly(): void
    {
        $db = TestDatabase::fresh();

        $result = ScriptRunner::run(
            'scripts/verify-redsys-callback-queue-health.php'
        );

        Assert::same(0, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(true, $json['ok']);
        Assert::same(true, $json['read_only']);
        Assert::same(0, $json['stale_processing']);
        Assert::same(0, $json['processing_without_owner']);
        Assert::same(0, $json['processed_without_invoice_or_payment']);
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM redsys_callback_queue'
            )->fetchColumn()
        );
    }

    public function testProcessingWithoutOwnerFailsHealthCheck(): void
    {
        $db = TestDatabase::fresh();
        $db->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $db->exec(
                "INSERT INTO redsys_callback_queue (
                    UUID_JOB, NOTIFICATION_ID, UUID_INTENT, STATUS,
                    ATTEMPTS, AVAILABLE_AT, LOCKED_AT, LOCKED_BY
                ) VALUES (
                    '11111111-1111-4111-8111-111111111111',
                    999,
                    '22222222-2222-4222-8222-222222222222',
                    'PROCESSING',
                    1,
                    NOW(),
                    NULL,
                    NULL
                )"
            );
        } finally {
            $db->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        $result = ScriptRunner::run(
            'scripts/verify-redsys-callback-queue-health.php'
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['ok']);
        Assert::same(1, $json['processing_without_owner']);
    }

    public function testScriptContainsNoQueueMutationStatements(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2)
            . '/scripts/verify-redsys-callback-queue-health.php'
        );
        if ($source === false) {
            Assert::fail('Could not read Redsys queue health script');
        }

        Assert::stringContainsString("'read_only' => true", $source);
        Assert::stringContainsString('stale_processing', $source);
        Assert::stringContainsString('processing_without_owner', $source);
        Assert::stringContainsString('processed_without_invoice_or_payment', $source);

        foreach (['INSERT INTO', 'UPDATE redsys_callback_queue', 'DELETE FROM'] as $mutation) {
            if (str_contains($source, $mutation)) {
                Assert::fail('Health verifier must remain read-only: ' . $mutation);
            }
        }
    }
}
