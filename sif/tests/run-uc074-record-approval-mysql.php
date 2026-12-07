<?php

declare(strict_types=1);

/** Destructive opt-in UC-074/075/076 integration suite: local sif_test* only. */
require __DIR__ . '/bootstrap.php';

if (getenv('SIF_ENV') !== 'test'
    || getenv('SIF_UC074_ALLOW_DESTRUCTIVE_TESTS') !== '1'
) {
    fwrite(STDERR, "[NO EXECUTAT] Requires SIF_ENV=test and SIF_UC074_ALLOW_DESTRUCTIVE_TESTS=1\n");
    exit(2);
}
try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    \Prisma\Sif\Tests\Support\TestDatabase::assertSafeTestConfig($config);
    foreach (['pdo_mysql', 'mbstring', 'openssl'] as $ext) {
        if (!extension_loaded($ext)) {
            throw new \RuntimeException('Missing PHP extension: ' . $ext);
        }
    }
    $db = \Prisma\Sif\Tests\Support\TestDatabase::connect();
    $lockName = 'sif_uc074_record_tests:' . $db->query('SELECT DATABASE()')->fetchColumn();
    $stmt = $db->prepare('SELECT GET_LOCK(?, 0)');
    $stmt->execute([$lockName]);
    if ((int) $stmt->fetchColumn() !== 1) {
        throw new \RuntimeException('Another UC-074 record suite is using this test database');
    }
} catch (\Throwable $e) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $e->getMessage() . "\n");
    exit(2);
}
$pass = 0;
$fail = 0;
try {
    require_once __DIR__ . '/Integration/IssueInvoiceTest.php';
    require_once __DIR__ . '/Integration/FiscalRecordUc074BoundaryTest.php';
    $test = new \Prisma\Sif\Tests\Integration\FiscalRecordUc074BoundaryTest();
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
    $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
}
echo "UC-074/075/076 fiscal record: {$pass} PASS / {$fail} FAIL\n";
exit($pass > 0 && $fail === 0 ? 0 : 1);
