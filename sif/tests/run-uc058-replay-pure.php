<?php

declare(strict_types=1);

/**
 * UC-058 / UC-014 replay contract only: no PDO MySQL, SMTP, Redsys, or
 * fiscal mutations. Execute separately when deferred tests are authorised.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/CoursePaymentNotificationContractTest.php';

$test = new \Prisma\Sif\Tests\Unit\CoursePaymentNotificationContractTest();
$reflection = new \ReflectionClass($test);
$passed = 0;
$failed = 0;
foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ', $method->getName(), PHP_EOL;
        $passed++;
    } catch (\Throwable $exception) {
        echo '[FAIL] ', $method->getName(), ': ', $exception->getMessage(), PHP_EOL;
        $failed++;
    }
}
echo 'UC-058 replay contract: ', $passed, ' passed, ', $failed, ' failed', PHP_EOL;
exit($passed === 0 || $failed > 0 ? 1 : 0);
