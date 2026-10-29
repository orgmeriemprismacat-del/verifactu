<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Unit/WebInvoiceRelationWriterNoDbTest.php';

$test = new \Prisma\Sif\Tests\Unit\WebInvoiceRelationWriterNoDbTest();
$passed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try {
        $method->invoke($test);
        $passed++;
        echo '[PASS] ' . $method->getName() . PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, '[FAIL] ' . $method->getName() . ': '
            . $error->getMessage() . PHP_EOL);
        exit(1);
    }
}
if ($passed === 0) exit(1);
echo "PASS: SIF->WEB relation writer offline contracts\n";
