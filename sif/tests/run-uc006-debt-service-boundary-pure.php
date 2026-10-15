<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\GroupSchoolDebtReadServiceBoundaryTest();
$passed = 0;
$failed = 0;
foreach ((new \ReflectionClass($test))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        ++$passed;
    } catch (\Throwable $error) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . "\n");
    }
}
echo "UC006 read-only debt service: {$passed} PASS / {$failed} FAIL\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
