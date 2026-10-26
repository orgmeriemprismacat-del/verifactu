<?php

declare(strict_types=1);

/**
 * Destructive integration checks. Requires dedicated local sif_test* MySQL.
 * Never run without an explicit opt-in or on DEV/PRE/PROD.
 */
require __DIR__ . '/bootstrap.php';

if (getenv('SIF_ENV') !== 'test'
    || getenv('SIF_UC074_ALLOW_DESTRUCTIVE_TESTS') !== '1'
) {
    fwrite(STDERR, "[NO EXECUTAT] UC-074 MySQL suite requires SIF_ENV=test and SIF_UC074_ALLOW_DESTRUCTIVE_TESTS=1\n");
    exit(2);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    \Prisma\Sif\Tests\Support\TestDatabase::assertSafeTestConfig($config);
    foreach (['pdo_mysql', 'mbstring', 'openssl'] as $ext) {
        if (!extension_loaded($ext)) {
            throw new \RuntimeException("Missing PHP extension: {$ext}");
        }
    }
    $lock = \Prisma\Sif\Tests\Support\TestDatabase::connect();
    $dbName = $lock->query('SELECT DATABASE()')->fetchColumn();
    $key = 'sif_uc074_tests:' . $dbName;
    $statement = $lock->prepare('SELECT GET_LOCK(?, 0)');
    $statement->execute([$key]);
    if ((int) $statement->fetchColumn() !== 1) {
        throw new \RuntimeException('UC-074 test database is locked');
    }
} catch (\Throwable $e) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $e->getMessage() . "\n");
    exit(2);
}

$pass = 0;
$fail = 0;
try {
    require_once __DIR__ . '/Integration/IssueInvoiceTest.php';
    require_once __DIR__ . '/Integration/FiscalNoEffectApprovalServiceTest.php';
    $test = new \Prisma\Sif\Tests\Integration\FiscalNoEffectApprovalServiceTest();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($test);
            echo '[PASS] ' . $method->getName() . "\n";
            ++$pass;
        } catch (\Throwable $e) {
            echo '[FAIL] ' . $method->getName() . ': ' . $e->getMessage() . "\n";
            ++$fail;
        }
    }
} finally {
    $lock->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
}
echo "UC-074 NO_FISCAL_EFFECT MySQL: $pass PASS / $fail FAIL\n";
exit($pass > 0 && $fail === 0 ? 0 : 1);
