<?php

require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/InvoiceBeforePaymentHttpInputValidatorTest.php';

$test = new \Prisma\Sif\Tests\Unit\InvoiceBeforePaymentHttpInputValidatorTest();
$methods = array_filter(get_class_methods($test), static fn (string $method): bool => str_starts_with($method, 'test'));
$failed = 0;
foreach ($methods as $method) {
    try {
        $test->$method();
        echo "PASS {$method}\n";
    } catch (Throwable $error) {
        fwrite(STDERR, "FAIL {$method}: {$error->getMessage()}\n");
        $failed++;
    }
}
echo (count($methods) - $failed) . '/' . count($methods) . " PASS\n";
exit($failed > 0 ? 1 : 0);
