<?php

declare(strict_types=1);
// Offline manual transfer transaction contract; does not issue a payment.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/ManualPaymentTransactionalBoundaryTest.php';
$test = new \Prisma\Sif\Tests\Unit\ManualPaymentTransactionalBoundaryTest();
$pass = $fail = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$pass; }
    catch (Throwable $error) { ++$fail; echo '[FAIL] '.$method->getName().': '.$error->getMessage().PHP_EOL; }
}
echo "UC-022 transaction boundary: $pass passed, $fail failed" . PHP_EOL;
exit($pass === 4 && $fail === 0 ? 0 : 1);
