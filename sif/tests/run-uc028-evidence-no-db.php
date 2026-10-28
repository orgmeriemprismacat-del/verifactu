<?php

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/RefundRegistrationEvidenceTest.php';
$test = new \Prisma\Sif\Tests\Unit\RefundRegistrationEvidenceTest();
$pass = 0; $fail = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$pass; echo '[PASS] ', $method->getName(), PHP_EOL; }
    catch (Throwable $error) { ++$fail; echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL; }
}
echo "UC-028 signed evidence/custody: {$pass} passed, {$fail} failed", PHP_EOL;
exit($pass > 0 && $fail === 0 ? 0 : 1);
