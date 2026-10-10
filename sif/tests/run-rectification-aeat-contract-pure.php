<?php
/**
 * Independent no-DB gate for the normalized rectification -> AEAT/XML contract.
 *
 * Run from project root: php sif/tests/run-rectification-aeat-contract-pure.php
 * This does NOT replace MySQL/AEAT TEST E2E evidence.
 */
require __DIR__ . '/bootstrap.php';

$class = \Prisma\Sif\Tests\Unit\\ManualRectificationPayloadBuilderTest::class;
$passed = 0;
$failed = 0;
$instance = new $class();
foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($instance);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        ++$passed;
    } catch (Throwable $exception) {
        echo '[FAIL] ' . $method->getName() . ': ' . $exception->getMessage() . PHP_EOL;
        ++$failed;
    }
}
echo "Rectification AEAT pure: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
