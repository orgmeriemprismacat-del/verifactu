<?php

declare(strict_types=1);

/**
 * UC-117/UC-017/UC-018 isolated MySQL integration gate.
 *
 * DESTRUCTIVE TEST FIXTURES: explicitly opt in to TEST only. Never call
 * automatically from CI, DEV/PRE/PROD, checkout or a public HTTP handler.
 *
 * Example for an authorized isolated sif_test:
 *   SIF_ENV=test SIF_UC117_MYSQL_TESTS=1 \
 *     php sif/tests/run-uc117-gift-integration-mysql.php --mysql-test
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 2
    || ($argv[1] ?? null) !== '--mysql-test') {
    fwrite(STDERR, "UC117_MYSQL_TEST_REQUIRES_EXPLICIT_CLI_FLAG\n");
    exit(2);
}
if (getenv('SIF_ENV') !== 'test' || getenv('SIF_UC117_MYSQL_TESTS') !== '1') {
    fwrite(STDERR, "UC117_MYSQL_TEST_REQUIRES_EXPLICIT_SIF_TEST_ENVIRONMENT\n");
    exit(2);
}
$dsn = trim((string) getenv('SIF_DB_DSN'));
if ($dsn === '' || preg_match('/(?:^|;)dbname=sif_test(?:;|$)/D', $dsn) !== 1) {
    fwrite(STDERR, "UC117_MYSQL_TEST_REQUIRES_ISOLATED_SIF_TEST_DSN\n");
    exit(2);
}

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

try {
    $guardDb = TestDatabase::connect();
    $actualSchema = $guardDb->query('SELECT DATABASE()')->fetchColumn();
    if ($actualSchema !== 'sif_test') {
        throw new RuntimeException('UC117_MYSQL_TEST_SCHEMA_MISMATCH');
    }
    // Share the existing global sif_test advisory lock with other suites:
    // fresh() TRUNCATEs test tables and must never run concurrently with
    // run-pay-domain-tests.php --mysql or another authorized test runner.
    $name = 'sif_tests:' . $actualSchema;
    $lock = $guardDb->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$name]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('UC117_MYSQL_TEST_DATABASE_IN_USE');
    }
    try {
        $files = [
            'Integration/GiftEnrollmentStagerTest.php',
            'Integration/GiftRedemptionServiceTest.php',
            'Integration/GiftRedemptionConcurrencyTest.php',
            'Integration/GiftRedemptionEndToEndTest.php',
        ];
        $passed = 0;
        $failed = 0;
        foreach ($files as $file) {
            require_once __DIR__ . '/' . $file;
            $nameClass = 'Prisma\\Sif\\Tests\\'
                . str_replace('/', '\\', substr($file, 0, -4));
            $instance = new $nameClass();
            foreach (get_class_methods($instance) as $method) {
                if (!str_starts_with($method, 'test')) continue;
                try {
                    $instance->$method();
                    $passed++;
                    echo "PASS $nameClass::$method\n";
                } catch (Throwable $error) {
                    $failed++;
                    // Do not log credentials, SQL parameters, PII or DSNs.
                    echo "FAIL $nameClass::$method [" . get_class($error) . "]\n";
                }
            }
            unset($instance);
        }
        echo "UC117 GIFT integration: $passed passed, $failed failed (isolated sif_test only)\n";
        $resultCode = $failed === 0 ? 0 : 1;
    } finally {
        $unlock = $guardDb->prepare('SELECT RELEASE_LOCK(?)');
        $unlock->execute([$name]);
    }
    exit($resultCode);
} catch (Throwable $error) {
    fwrite(STDERR, "UC117_MYSQL_TEST_UNAVAILABLE [" . get_class($error) . "]\n");
    exit(2);
}
