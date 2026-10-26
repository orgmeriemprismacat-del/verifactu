<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
// Optional exact dependency checkout; never load overrides in production.
$auditRoot = getenv('UC025_TEST_UC086_SOURCE_ROOT');
if (is_string($auditRoot) && $auditRoot !== '') {
    foreach (['Exception/CommitOutcomeUnknownException.php', 'Database/TransactionRunner.php',
        'Service/PaymentActionGateway.php', 'Repository/PaymentActionEventRepository.php'] as $path) {
        require_once $auditRoot . '/sif/src/' . $path;
    }
}
foreach (['mbstring', 'pdo_sqlite'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "[NO EXECUTAT] UC025 workflow: missing " . $extension . PHP_EOL);
        exit(2);
    }
}
require_once __DIR__ . '/Contract/Uc025DiagnosticWorkflowTest.php';
require_once __DIR__ . '/Unit/TpvReconciliationContractTest.php';
$tests = [new \Prisma\Sif\Tests\Contract\Uc025DiagnosticWorkflowTest(),
    new \Prisma\Sif\Tests\Unit\TpvReconciliationContractTest()];
if (method_exists(\Prisma\Sif\Service\PaymentActionGateway::class, 'runService')) {
    require_once __DIR__ . '/Contract/Uc025AuditCompositionTest.php';
    $tests[] = new \Prisma\Sif\Tests\Contract\Uc025AuditCompositionTest();
} else {
    echo '[NO EXECUTAT] UC086 runService dependency is not integrated in this source tree', PHP_EOL;
}
$passed = $failed = 0;
foreach ($tests as $test) {
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) continue;
        try {
            $method->invoke($test);
            echo '[PASS] ', $method->getName(), PHP_EOL; ++$passed;
        } catch (Throwable $error) {
            echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL; ++$failed;
        }
    }
}
echo "UC025 workflow: $passed PASS / $failed FAIL", PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
