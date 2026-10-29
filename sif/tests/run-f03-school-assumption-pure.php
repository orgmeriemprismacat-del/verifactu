<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\GroupSchoolPayerTakeoverCommitServiceTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolIntranetAdministrationTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolPayerTakeoverGuardTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolPayerTakeoverPolicyTest::class,
];

$pass = 0;
$fail = 0;
foreach ($classes as $name) {
    $test = new $name();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($test);
            echo '[PASS] ' . $name . '::' . $method->getName() . PHP_EOL;
            ++$pass;
        } catch (Throwable $e) {
            echo '[FAIL] ' . $name . '::' . $method->getName() . ': ' . $e->getMessage() . PHP_EOL;
            ++$fail;
        }
    }
}
echo "F-03 school assumption: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($pass > 0 && $fail === 0 ? 0 : 1);
