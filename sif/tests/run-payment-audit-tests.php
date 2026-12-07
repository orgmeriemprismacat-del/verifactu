<?php

declare(strict_types=1);

// UC-086 focused suite: synthetic PDO doubles, no database configuration/reset.
require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
foreach ([
    'TransactionRunnerTest',
    'PaymentActionGatewayTest',
    'PaymentActionGatewayTransactionTest',
    'PaymentActionEventRepositoryTest',
    'PaymentAuditFieldLimitsTest',
    'PaymentActionUc086Test',
] as $name) {
    require_once __DIR__ . '/Unit/' . $name . '.php';
    $class = 'Prisma\\Sif\\Tests\\Unit\\' . $name;
    $test = new $class();
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        try {
            $test->$method();
            echo "[PASS] {$name}::{$method}\n";
            $passed++;
        } catch (Throwable $exception) {
            echo "[FAIL] {$name}::{$method}: {$exception->getMessage()}\n";
            $failed++;
        }
    }
}
echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
