<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\GroupSchoolAdministrativeDecisionTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolIntranetAdministrationTest::class,
    \Prisma\Sif\Tests\Unit\SharedEnrollmentOrderedMixedReceiptTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolPayerTakeoverPolicyTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolPayerTakeoverCommitServiceTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolPayerTakeoverGuardTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolDebtReadModelTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolDebtPreviewBoundaryTest::class,
    \Prisma\Sif\Tests\Unit\PaymentLinkSourceBlockGuardTest::class,
];

$pass = 0;
$fail = 0;
foreach ($classes as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($test);
            echo '[PASS] ' . $class . '::' . $method->getName() . PHP_EOL;
            ++$pass;
        } catch (Throwable $error) {
            echo '[FAIL] ' . $class . '::' . $method->getName()
                . ': ' . $error->getMessage() . PHP_EOL;
            ++$fail;
        }
    }
}
echo "UC006 school assumption: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($pass > 0 && $fail === 0 ? 0 : 1);
