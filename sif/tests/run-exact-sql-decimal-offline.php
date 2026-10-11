<?php

declare(strict_types=1);

// Offline payment-aggregate precision regression. No MySQL or payment mutations.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Domain/ExactSqlDecimal.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/ExactSqlDecimalTest.php';
$test = new \Prisma\Sif\Tests\Unit\ExactSqlDecimalTest();
$passed = $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$passed; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL; }
}
echo "Exact SQL decimal: $passed passed, $failed failed" . PHP_EOL;
exit($passed === 5 && $failed === 0 ? 0 : 1);
