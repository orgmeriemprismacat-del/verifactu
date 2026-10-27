<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Integration\PaymentSingleRecipientTest;
use Prisma\Sif\Tests\Support\TestDatabase;

try {
    $db = TestDatabase::connect();
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute(['sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn()]);
    if ((int) $lock->fetchColumn() !== 1) throw new RuntimeException('Another suite owns this test database');
    $passed = $failed = 0;
    $test = new PaymentSingleRecipientTest();
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) continue;
        try {
            $test->$method();
            echo "[PASS] {$method}\n";
            ++$passed;
        } catch (Throwable $e) {
            echo "[FAIL] {$method}: {$e->getMessage()}\n";
            ++$failed;
        }
    }
    echo "\n{$passed} passed, {$failed} failed\n";
    exit($failed === 0 && $passed > 0 ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $e->getMessage() . "\n");
    exit(1);
}
