<?php
declare(strict_types=1);

// Main validator/builders and unconnected source guard. No issuance or database.
require __DIR__ . '/bootstrap.php';
$passed = 0;
foreach ([
    Prisma\Sif\Tests\Unit\InvoicePayloadValidatorTest::class,
    Prisma\Sif\Tests\Unit\ManualInvoicePayloadBuilderTest::class,
    Prisma\Sif\Tests\Unit\CommercialTaxSnapshotGuardTest::class,
] as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) continue;
        $method->invoke($test); $passed++;
        echo '[PASS] ', $class, '::', $method->getName(), PHP_EOL;
    }
}
echo 'Fiscal main/source pure checks: ', $passed, ' PASS; no MySQL/AEAT. Source E1-only caller policy remains pending.', PHP_EOL;
exit($passed === 47 ? 0 : 1);
