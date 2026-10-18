<?php

declare(strict_types=1);

// Standalone filesystem regression runner. No MySQL, HTTP, fiscal writes
// or private hosting configuration are required.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Integration/PrivateDocumentWriterTest.php';

use Prisma\Sif\Tests\Integration\PrivateDocumentWriterTest;

$test = new PrivateDocumentWriterTest();
$passed = 0;
$failed = 0;

foreach (get_class_methods($test) as $method) {
    if (!str_starts_with($method, 'test')) {
        continue;
    }

    try {
        $test->{$method}();
        echo 'PASS ' . $method . PHP_EOL;
        ++$passed;
    } catch (\Throwable $error) {
        fwrite(STDERR, 'FAIL ' . $method . ': ' . $error->getMessage() . PHP_EOL);
        ++$failed;
    }
}

echo 'UC-078 private custody: ' . $passed . ' PASS, ' . $failed . ' FAIL' . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
