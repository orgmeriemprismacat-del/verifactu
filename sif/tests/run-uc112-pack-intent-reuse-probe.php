<?php
declare(strict_types=1);

/**
 * UC-112 PACK strict UTC reuse offline regression (expected GREEN).
 * Called in the UC-112 PHP matrix CI workflow. No database or Redsys.
 * Usage: php sif/tests/run-uc112-pack-intent-reuse-probe.php
 */
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/Uc112PackIntentReuseExpiryTest.php';

$test = new \Prisma\Sif\Tests\Unit\Uc112PackIntentReuseExpiryTest();
$passed = 0;
$failed = 0;
foreach ((new \ReflectionClass($test))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        $passed++;
    } catch (\Throwable $error) {
        echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL;
        $failed++;
    }
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
