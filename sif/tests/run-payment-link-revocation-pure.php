<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\PaymentLinkSourceBlockGuardTest::class,
    \Prisma\Sif\Tests\Unit\PaymentLinkIntranetAclTest::class,
    \Prisma\Sif\Tests\Unit\PaymentLinkSourcePreviewTest::class,
    \Prisma\Sif\Tests\Unit\WithdrawnDebtCancellationGateTest::class,
    \Prisma\Sif\Tests\Unit\PaymentLinkSourceBlockServiceGateTest::class,
    \Prisma\Sif\Tests\Unit\RedsysCancelledCourseStatusReadOnlyTest::class,
    \Prisma\Sif\Tests\Unit\WithdrawalDebtEligibilityPolicyTest::class,
    \Prisma\Sif\Tests\Unit\WithdrawnDebtBillingConfirmationPolicyTest::class,
    \Prisma\Sif\Tests\Unit\WithdrawnDebtLinkCancellationPolicyTest::class,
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
        ++$pass;
        echo '[PASS] ' . $method->getName() . PHP_EOL;
    } catch (Throwable $error) {
        ++$fail;
        echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
    }
    }
}
echo "Payment link revocation policy: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($fail === 0 && $pass > 0 ? 0 : 1);
