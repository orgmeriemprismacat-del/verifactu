<?php
declare(strict_types=1);

// Offline UC-002 audit validation. No database, payment, or network.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Unit/PaymentAuditFieldLimitsTest.php';
$test = new \Prisma\Sif\Tests\Unit\PaymentAuditFieldLimitsTest();
$passed = $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$passed; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL; }
}
echo "UC-002 audit context: $passed passed, $failed failed" . PHP_EOL;
exit($passed === 9 && $failed === 0 ? 0 : 1);
