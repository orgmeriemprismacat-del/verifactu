<?php
declare(strict_types=1);

// UC-012/024 claim-payment money precision only. No DB or payments.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/ClaimPaymentBalancePrecisionTest.php';
$test = new \Prisma\Sif\Tests\Unit\ClaimPaymentBalancePrecisionTest();
$passed = $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$passed; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL; }
}
echo "UC-012/024 payment precision: $passed passed, $failed failed" . PHP_EOL;
exit($passed === 4 && $failed === 0 ? 0 : 1);
