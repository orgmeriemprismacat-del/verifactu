<?php

declare(strict_types=1);

/** Actual notification services, simulated PDO/SMTP; no network, DB or migrations. */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Support/RefundWorkflowPdo.php';
require_once __DIR__ . '/Unit/RefundRegistrationNotificationTest.php';
$test = new \Prisma\Sif\Tests\Unit\RefundRegistrationNotificationTest();
$passed = 0; $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); echo '[PASS] ', $method->getName(), PHP_EOL; ++$passed; }
    catch (Throwable $error) { echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL; ++$failed; }
}
echo "UC-028 refund notifications: {$passed} passed, {$failed} failed", PHP_EOL;
exit($passed > 0 && $failed === 0 ? 0 : 1);
