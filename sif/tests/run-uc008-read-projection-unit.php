<?php

declare(strict_types=1);

/**
 * UC-008 read projection unit tests; safe without a database.
 * Execute: php sif/tests/run-uc008-read-projection-unit.php
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/IncidentReadProjectionUnitTest.php';

$test = new \Prisma\Sif\Tests\Unit\IncidentReadProjectionUnitTest();
$reflection = new \ReflectionClass($test);
$passed = 0;
$failed = 0;
foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        ++$passed;
        echo '[PASS] ' . $method->getName() . PHP_EOL;
    } catch (\Throwable $error) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL);
    }
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
