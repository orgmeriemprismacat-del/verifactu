<?php

declare(strict_types=1);

/**
 * Pure UC-006 refund payload/precision/ownership-contract tests.
 * No MySQL, no AEAT, no bank calls and no migration side effects.
 * Usage: php sif/tests/run-uc006-refund-money-no-db.php
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/ManualRefundPayloadBuilderTest.php';

$test = new \Prisma\Sif\Tests\Unit\ManualRefundPayloadBuilderTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ', $method->getName(), PHP_EOL;
        ++$passed;
    } catch (Throwable $exception) {
        echo '[FAIL] ', $method->getName(), ': ', $exception->getMessage(), PHP_EOL;
        ++$failed;
    }
}
echo "UC-006 exact refund contract: {$passed} passed, {$failed} failed", PHP_EOL;
exit($passed > 0 && $failed === 0 ? 0 : 1);
