<?php

require __DIR__ . '/bootstrap.php';

try {
    foreach (['pdo_mysql', 'openssl', 'mbstring'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("Missing PHP extension: {$extension}");
        }
    }

    $testLock = \Prisma\Sif\Tests\Support\TestDatabase::connect();
    $lockName = 'sif_tests_uc005:' . $testLock->query('SELECT DATABASE()')->fetchColumn();
    $lock = $testLock->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another UC-005 test suite is using this database.');
    }

    \Prisma\Sif\Tests\Support\TestDatabase::fresh();
} catch (Throwable $exception) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

$files = [
    __DIR__ . '/Integration/IssueInvoiceTest.php',
    __DIR__ . '/Integration/ManualRectificationServiceTest.php',
    __DIR__ . '/Integration/ManualRectificationAtomicityTest.php',
    __DIR__ . '/Integration/ManualRectificationFiscalTest.php',
    __DIR__ . '/Integration/ManualRectificationAeatMappingTest.php',
    __DIR__ . '/Integration/ManualRectificationConcurrencyTest.php',
    __DIR__ . '/Integration/RectificationCommandServiceTest.php',
    __DIR__ . '/Integration/RectificationHttpEndpointTest.php',
    __DIR__ . '/Integration/RectificationPreflightScriptTest.php',
    __DIR__ . '/Integration/RectificationIntranetProxyContractTest.php',
    __DIR__ . '/Integration/RectificationDecisionReadModelTest.php',
    __DIR__ . '/Integration/FiscalCorrectionDecisionResolverTest.php',
    __DIR__ . '/Integration/FiscalCorrectionClassifierTest.php',
    __DIR__ . '/Integration/FiscalCorrectionClassificationHttpEndpointTest.php',
    __DIR__ . '/Integration/FiscalCorrectionUc005EndToEndTest.php',
    __DIR__ . '/Unit/FiscalCorrectionDecisionResolverFakePdoTest.php',
    __DIR__ . '/Integration/FiscalCorrectionApprovalServiceTest.php',
    __DIR__ . '/Integration/RectificationSourceAeatSendGuardTest.php',
    __DIR__ . '/Integration/FiscalQueueProcessorTest.php',
    __DIR__ . '/Unit/RectificationQueuePreflightContractTest.php',
    __DIR__ . '/Unit/VerifactuFiscalPdfRendererTest.php',
    __DIR__ . '/Unit/FiscalIssuerAddressSnapshotTest.php',
    __DIR__ . '/Unit/ManualRectificationPayloadBuilderTest.php',
    __DIR__ . '/Unit/FiscalCorrectionDecisionGuardTest.php',
    __DIR__ . '/Unit/FiscalRectificationTypeCompatibilityTest.php',
    __DIR__ . '/Unit/FiscalCorrectionSourceGuardTest.php',
    __DIR__ . '/Unit/InternalFiscalCorrectionScopeResolverTest.php',
    __DIR__ . '/Unit/RectificationSourceAeatStatePolicyTest.php',
    __DIR__ . '/Unit/RectificationQueuePreflightContractTest.php',
    __DIR__ . '/Unit/RectificationSourceAeatSendGuardFakePdoTest.php',
    __DIR__ . '/Unit/FiscalCorrectionSourceFingerprintTest.php',
    __DIR__ . '/Unit/InternalRectificationScopeResolverTest.php',
    __DIR__ . '/Unit/AeatRectificationProtocolTest.php',
];

foreach ($files as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, '[TEST FILE MISSING] ' . $file . PHP_EOL);
        exit(1);
    }

    require_once $file;
}

$classes = [
    \Prisma\Sif\Tests\Integration\ManualRectificationServiceTest::class,
    \Prisma\Sif\Tests\Integration\ManualRectificationAtomicityTest::class,
    \Prisma\Sif\Tests\Integration\ManualRectificationFiscalTest::class,
    \Prisma\Sif\Tests\Integration\ManualRectificationAeatMappingTest::class,
    \Prisma\Sif\Tests\Integration\ManualRectificationConcurrencyTest::class,
    \Prisma\Sif\Tests\Integration\RectificationCommandServiceTest::class,
    \Prisma\Sif\Tests\Integration\RectificationHttpEndpointTest::class,
    \Prisma\Sif\Tests\Integration\RectificationPreflightScriptTest::class,
    \Prisma\Sif\Tests\Integration\RectificationIntranetProxyContractTest::class,
    \Prisma\Sif\Tests\Integration\RectificationDecisionReadModelTest::class,
    \Prisma\Sif\Tests\Integration\FiscalCorrectionDecisionResolverTest::class,
    \Prisma\Sif\Tests\Integration\FiscalCorrectionClassifierTest::class,
    \Prisma\Sif\Tests\Integration\FiscalCorrectionClassificationHttpEndpointTest::class,
    \Prisma\Sif\Tests\Integration\FiscalCorrectionUc005EndToEndTest::class,
    \Prisma\Sif\Tests\Unit\FiscalCorrectionDecisionResolverFakePdoTest::class,
    \Prisma\Sif\Tests\Integration\FiscalCorrectionApprovalServiceTest::class,
    \Prisma\Sif\Tests\Integration\RectificationSourceAeatSendGuardTest::class,
    \Prisma\Sif\Tests\Integration\FiscalQueueProcessorTest::class,
    \Prisma\Sif\Tests\Unit\RectificationQueuePreflightContractTest::class,
    \Prisma\Sif\Tests\Unit\VerifactuFiscalPdfRendererTest::class,
    \Prisma\Sif\Tests\Unit\FiscalIssuerAddressSnapshotTest::class,
    \Prisma\Sif\Tests\Unit\ManualRectificationPayloadBuilderTest::class,
    \Prisma\Sif\Tests\Unit\FiscalCorrectionDecisionGuardTest::class,
    \Prisma\Sif\Tests\Unit\FiscalRectificationTypeCompatibilityTest::class,
    \Prisma\Sif\Tests\Unit\FiscalCorrectionSourceGuardTest::class,
    \Prisma\Sif\Tests\Unit\InternalFiscalCorrectionScopeResolverTest::class,
    \Prisma\Sif\Tests\Unit\RectificationSourceAeatStatePolicyTest::class,
    \Prisma\Sif\Tests\Unit\RectificationQueuePreflightContractTest::class,
    \Prisma\Sif\Tests\Unit\RectificationSourceAeatSendGuardFakePdoTest::class,
    \Prisma\Sif\Tests\Unit\FiscalCorrectionSourceFingerprintTest::class,
    \Prisma\Sif\Tests\Unit\InternalRectificationScopeResolverTest::class,
    \Prisma\Sif\Tests\Unit\AeatRectificationProtocolTest::class,
];

$passed = 0;
$failed = 0;

foreach ($classes as $class) {
    $reflection = new ReflectionClass($class);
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

echo "\nUC-005: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
