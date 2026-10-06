<?php

namespace Prisma\Sif\Tests\Database;

use Prisma\Sif\Tests\Support\Assert;

final class PaymentBankMetadataSchemaTest
{
    public function testPaymentLedgerPersistsBankMetadataWithoutUsingItAsIdentity(): void
    {
        $sql = file_get_contents(
            dirname(__DIR__, 2)
            . '/database/migrations/2026_10_05_000001_add_payment_bank_name.sql'
        );

        if ($sql === false) {
            Assert::fail('Could not read payment bank metadata migration');
        }

        Assert::stringContainsString(
            'ADD COLUMN BANK_NAME VARCHAR(120) NULL',
            $sql
        );
        Assert::same(false, str_contains($sql, 'UNIQUE'));
        Assert::same(false, str_contains($sql, 'INDEX'));
    }
}
