<?php
declare(strict_types=1);

// Selected real unit tests; no config, connection, migration or network.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (!extension_loaded('mbstring')) {
    fwrite(STDERR, "[INFRASTRUCTURE BLOCKED] mbstring required; tests not executed\n");
    exit(2);
}
require __DIR__ . '/bootstrap.php';

$passed = $failed = 0;
foreach (['PaymentActionEventRepositoryTest', 'PaymentActionGatewayTest', 'PaymentActionGatewayTransactionTest', 'TransactionRunnerTest', 'PaymentActionServiceAuditTest', 'PaymentActionHistoryTest'] as $name) {
    $class = 'Prisma\\Sif\\Tests\\Unit\\' . $name;
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->name, 'test')) { continue; }
        try {
            $method->invoke($test);
            ++$passed;
            echo "[PASS] {$name}::{$method->name}\n";
        } catch (Throwable $error) {
            ++$failed;
            echo "[FAIL] {$name}::{$method->name}: {$error->getMessage()}\n";
        }
    }
}
echo "{$passed} passed, {$failed} failed\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
