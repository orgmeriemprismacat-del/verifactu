<?php

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

try {
    foreach (['pdo_mysql', 'openssl', 'mbstring'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("Missing PHP extension: {$extension}");
        }
    }

    $testLock = TestDatabase::connect();
    $lockName = 'sif_tests:' . $testLock->query('SELECT DATABASE()')->fetchColumn();
    $lock = $testLock->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another test suite is using this database.');
    }

    TestDatabase::fresh();
} catch (Throwable $exception) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

$relativeFiles = [
    'Integration/LegacyPackCallbackBoundaryTest.php',
    'Integration/LegacyPackInvoicePayloadBuilderTest.php',
    'Integration/NotificationOutboxDeliveryServiceTest.php',
    'Integration/PackCheckoutBoundaryTest.php',
    'Integration/PackCommercialOrderBoundaryTest.php',
    'Integration/PackConfirmationTokenBoundaryTest.php',
    'Integration/PackComponentAvailabilityBoundaryTest.php',
    'Integration/PackDeploymentParityBoundaryTest.php',
    'Integration/PackEnrollmentAtomicityBoundaryTest.php',
    'Integration/PackEnrollmentIdempotencyBoundaryTest.php',
    'Integration/PackEnrollmentTransportBoundaryTest.php',
    'Integration/PackMultiCourseCommunicationBoundaryTest.php',
    'Integration/PackPaymentPrivacyBoundaryTest.php',
    'Integration/PackPublicEnrollmentBoundaryTest.php',
    'Integration/PublicWebMutationAuthorizationTest.php',
    'Integration/RedsysPackEvidenceVerifierTest.php',
    'Integration/RedsysPackInvoiceServiceTest.php',
    'Integration/RedsysPackPreflightScriptTest.php',
    'Integration/RedsysPackPreproductionBoundaryTest.php',
    'Integration/RedsysPackPreproductionScriptTest.php',
    'Integration/RedsysPackWorkerEndToEndTest.php',
    'Integration/RedsysPaymentIntentTest.php',
    'Unit/LegacyPackSnapshotRepositoryTest.php',
    'Unit/PackConfirmationTokenTest.php',
    'Unit/PackPaymentGateTest.php',
    'Unit/EconomicPaymentDistributionPlannerTest.php',
    'Unit/GroupedInstallmentDiscountAllocationPlannerTest.php',
    'Unit/GroupedInstallmentFiscalRoutingContractTest.php',
    'Unit/RedsysFullInvoiceAmountGuardTest.php',
    'Unit/RedsysPackWorkerAcceptanceGateTest.php',
    'Unit/RedsysSignatureValidatorTest.php',
];

$before = get_declared_classes();

foreach ($relativeFiles as $relativeFile) {
    $path = __DIR__ . '/' . $relativeFile;
    if (!is_file($path)) {
        fwrite(STDERR, "[MISSING TEST FILE] {$relativeFile}" . PHP_EOL);
        exit(1);
    }
    require_once $path;
}

$classes = array_values(array_filter(
    array_diff(get_declared_classes(), $before),
    static fn (string $class): bool => str_starts_with($class, 'Prisma\\Sif\\Tests\\')
        && str_ends_with($class, 'Test')
));

$passed = 0;
$failed = 0;

foreach ($classes as $class) {
    $reflection = new ReflectionClass($class);
    if ($reflection->isAbstract()) {
        continue;
    }

    $instance = $reflection->newInstance();
    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }

        $name = $class . '::' . $method->getName();
        try {
            $method->invoke($instance);
            echo "[PASS] {$name}\n";
            $passed++;
        } catch (Throwable $exception) {
            echo "[FAIL] {$name}: {$exception->getMessage()}\n";
            $failed++;
        }
    }
}

echo "\nUC-015 selective suite: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
