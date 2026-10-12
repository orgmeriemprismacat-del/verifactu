<?php
declare(strict_types=1);
// Offline UC-021 lock contract; no database, migrations, payment or invoice.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/EnrollmentPaymentFlowLockRepositoryTest.php';
$test = new \Prisma\Sif\Tests\Unit\EnrollmentPaymentFlowLockRepositoryTest();
$passed = $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$passed; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] '.$method->getName().': '.$error->getMessage().PHP_EOL; }
}
echo "UC-021 lock unit: $passed passed, $failed failed".PHP_EOL;
exit($passed === 5 && $failed === 0 ? 0 : 1);
