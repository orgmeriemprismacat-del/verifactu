<?php

declare(strict_types=1);

/**
 * UC-004 P06: unitats de representació PDF + contracte estàtic de l'endpoint.
 * No requereix DB, xarxa ni credencials; NO substitueix la suite SIF/E2E.
 *
 * php sif/tests/run-uc004-p06-unit.php
 */
require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\InvoiceBeforePaymentDocumentProjectionServiceTest::class,
    \Prisma\Sif\Tests\Integration\InvoiceBeforePaymentDocumentHttpEndpointTest::class,
];
$passed = 0;
$failed = 0;

foreach ($classes as $class) {
    $instance = new $class();
    $reflection = new ReflectionClass($instance);
    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($instance);
            echo '[PASS] ' . $class . '::' . $method->getName() . PHP_EOL;
            $passed++;
        } catch (Throwable $error) {
            fwrite(STDERR,
                '[FAIL] ' . $class . '::' . $method->getName()
                . ': ' . $error->getMessage() . PHP_EOL
            );
            $failed++;
        }
    }
}

printf("UC-004 P06: %d passed, %d failed\n", $passed, $failed);
exit($passed > 0 && $failed === 0 ? 0 : 1);
