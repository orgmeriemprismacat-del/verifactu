<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/IncidentIntranetUrlTest.php';

$test = new \Prisma\Sif\Tests\Unit\IncidentIntranetUrlTest();
$reflection = new ReflectionClass($test);
$passed = 0;
$failed = 0;

foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }

    try {
        $method->invoke($test);
        ++$passed;
        echo '[PASS] ' . $method->getName() . PHP_EOL;
    } catch (Throwable $exception) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $method->getName() . ': ' . $exception->getMessage() . PHP_EOL);
    }
}

echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
