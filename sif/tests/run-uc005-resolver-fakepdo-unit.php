<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\FiscalCorrectionDecisionResolverFakePdoTest();
$pass = 0;
$fail = 0;

foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo "[PASS] {$method->getName()}\n";
        ++$pass;
    } catch (Throwable $error) {
        echo "[FAIL] {$method->getName()}: {$error->getMessage()}\n";
        ++$fail;
    }
}
echo "\nUC-005 UC-074 strict decision resolver: {$pass} passed, {$fail} failed\n";
exit($pass > 0 && $fail === 0 ? 0 : 1);
