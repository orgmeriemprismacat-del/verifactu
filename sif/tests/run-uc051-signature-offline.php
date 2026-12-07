<?php
declare(strict_types=1);

// Synthetic V1/V2 keys only. No database, credentials or bank requests.
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/RedsysSignatureValidatorTest.php';

$test = new \Prisma\Sif\Tests\Unit\RedsysSignatureValidatorTest();
$passed = $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        $passed++;
        echo '[PASS] ', $method->getName(), PHP_EOL;
    } catch (Throwable $error) {
        $failed++;
        echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL;
    }
}
echo "UC-051 signatures: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
