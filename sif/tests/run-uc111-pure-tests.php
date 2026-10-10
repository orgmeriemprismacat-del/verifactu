<?php

declare(strict_types=1);

/**
 * Deterministic UC-111 pure-regression runner.
 *
 * Usage: php sif/tests/run-uc111-pure-tests.php
 *
 * Runs NO SQL, database connections, migrations, HTTP, SMTP or other
 * production side effects. The MySQL integration suite is separate:
 *   SIF_ENV=test ... php sif/tests/run-uc111-tests.php
 *
 * This runner allows safe QA without pdo_mysql. Its PASS cannot authorize
 * journal migration, worker cutover or live secretary mail delivery.
 */
require __DIR__ . '/bootstrap.php';

$testClasses = [
    \Prisma\Sif\Tests\Unit\NovicePromotionSecretaryNotificationPlanTest::class,
    \Prisma\Sif\Tests\Unit\NovicePromotionSecretaryJournalPolicyTest::class,
    \Prisma\Sif\Tests\Unit\NovicePromotionSecretaryOutboxDeliveryGateUnitTest::class,
    \Prisma\Sif\Tests\Unit\NovicePromotionSecretaryJournalMigrationContractTest::class,
];

$passed = 0;
$failed = 0;
$testsFound = 0;

foreach ($testClasses as $testClass) {
    try {
        if (!class_exists($testClass)) {
            throw new \RuntimeException("Expected UC-111 pure test class {$testClass} is missing");
        }
        $reflection = new \ReflectionClass($testClass);
        if (!$reflection->isFinal() || $reflection->isAbstract()) {
            throw new \RuntimeException("Unexpected test class type: {$testClass}");
        }
        $test = $reflection->newInstance();
        $methods = array_filter(
            $reflection->getMethods(\ReflectionMethod::IS_PUBLIC),
            static fn (\ReflectionMethod $method): bool =>
                str_starts_with($method->getName(), 'test')
                && $method->getNumberOfRequiredParameters() === 0
        );
        if ($methods === []) {
            throw new \RuntimeException("No pure test methods found: {$testClass}");
        }

        foreach ($methods as $method) {
            $testsFound++;
            $name = $testClass . '::' . $method->getName();
            try {
                $method->invoke($test);
                echo "[PASS] {$name}\n";
                $passed++;
            } catch (\Throwable $error) {
                fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
                $failed++;
            }
        }
    } catch (\Throwable $error) {
        $testsFound++;
        fwrite(STDERR, "[FAIL] {$testClass}: {$error->getMessage()}\n");
        $failed++;
    }
}

echo "UC-111 pure gates: {$passed} passed, {$failed} failed, {$testsFound} total\n";
echo "NOTE: no MySQL, HTTP, SMTP, concurrency or production behavior tested.\n";

exit($failed !== 0 || $testsFound === 0 ? 1 : 0);
