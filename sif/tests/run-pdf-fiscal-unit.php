<?php

declare(strict_types=1);

// Safe focused test runner: unit tests with simulated PDO only. No DB connections, migrations,
// TRUNCATE, AEAT requests, external services or fiscal document publication.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/VerifactuFiscalPdfRendererTest.php';
require_once __DIR__ . '/Unit/FiscalIssuerAddressSnapshotTest.php';
require_once __DIR__ . '/Unit/InvoiceDocumentPrevalidationTest.php';
require_once __DIR__ . '/Unit/InvoicePayloadValidatorTest.php';

$testClasses = [
    \Prisma\Sif\Tests\Unit\VerifactuFiscalPdfRendererTest::class,
    \Prisma\Sif\Tests\Unit\FiscalIssuerAddressSnapshotTest::class,
    \Prisma\Sif\Tests\Unit\InvoiceDocumentPrevalidationTest::class,
    \Prisma\Sif\Tests\Unit\InvoicePayloadValidatorTest::class,
];
$passed = 0;
$failed = 0;
foreach ($testClasses as $class) {
    $test = new $class();
    $reflection = new \ReflectionClass($test);
    foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($test);
            echo '[PASS] ' . $class . '::' . $method->getName() . PHP_EOL;
            ++$passed;
        } catch (\Throwable $exception) {
            fwrite(STDERR, '[FAIL] ' . $class . '::' . $method->getName() . ': '
                . $exception->getMessage() . PHP_EOL);
            ++$failed;
        }
    }
}

echo "{$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
