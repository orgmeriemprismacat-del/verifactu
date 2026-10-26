<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class LegacyTestDatabaseSafetyTest
{
    public function testLegacyFixturesRequireExplicitTestEnvironmentAndLocalDatabase(): void
    {
        foreach (['127.0.0.1', 'localhost'] as $host) {
            foreach (['sif_legacy_test', 'sif_legacy_test_uc019'] as $database) {
                TestDatabase::assertSafeLegacyTestConfig([
                    'env' => 'test', 'db' => ['dsn' => "mysql:host=$host;dbname=$database"],
                ]);
            }
        }
        foreach (['sif_test', 'sif_dev', 'sif_pre', 'factures', 'gestio', 'web_dev',
            'intranet_prisma', 'sif_legacy_testevil', 'sif_legacy_test-x', ''] as $database) {
            Assert::throws(\RuntimeException::class, fn () => TestDatabase::assertSafeLegacyTestConfig([
                'env' => 'test', 'db' => ['dsn' => "mysql:host=127.0.0.1;dbname=$database"],
            ]));
        }
        foreach (['production', 'development', 'preproduction', 'local', ''] as $environment) {
            Assert::throws(\RuntimeException::class, fn () => TestDatabase::assertSafeLegacyTestConfig([
                'env' => $environment, 'db' => ['dsn' => 'mysql:host=127.0.0.1;dbname=sif_legacy_test'],
            ]));
        }
        foreach (['mysql:host=remote.invalid;dbname=sif_legacy_test',
            'mysql:dbname=sif_legacy_test', 'sqlite::memory:'] as $dsn) {
            Assert::throws(\RuntimeException::class, fn () => TestDatabase::assertSafeLegacyTestConfig([
                'env' => 'test', 'db' => ['dsn' => $dsn],
            ]));
        }
    }

    public function testFiscalResetGuardStillRejectsEveryLegacyFixtureName(): void
    {
        foreach (['sif_legacy_test', 'sif_legacy_test_uc019', 'sif_legacy_intranet_test'] as $database) {
            Assert::throws(\RuntimeException::class, fn () => TestDatabase::assertSafeTestConfig([
                'env' => 'test', 'db' => ['dsn' => "mysql:host=127.0.0.1;dbname=$database"],
            ]));
        }
        TestDatabase::assertSafeTestConfig([
            'env' => 'test', 'db' => ['dsn' => 'mysql:host=127.0.0.1;dbname=sif_test'],
        ]);
    }
}
