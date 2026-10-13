<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\GroupSchoolAdministrativeDecisionTest::class,
    \Prisma\Sif\Tests\Unit\GroupSchoolDebtReadModelTest::class,
];
$pass = 0; $fail = 0;
foreach ($classes as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) continue;
        try { $method->invoke($test); ++$pass; }
        catch (Throwable $e) { ++$fail; fwrite(STDERR, "[FAIL] {$class}::{$method->getName()}: {$e->getMessage()}\n"); }
    }
}
echo "UC006 readonly pure: {$pass} PASS / {$fail} FAIL\n";
exit($pass > 0 && $fail === 0 ? 0 : 1);
