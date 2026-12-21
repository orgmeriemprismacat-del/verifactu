<?php

// Pure UC-004 coverage origin tests: never instantiate PDO or issue invoices.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/InvoiceBeforePaymentCoverageRepositoryIdTest.php';

$test = new \Prisma\Sif\Tests\Unit\InvoiceBeforePaymentCoverageRepositoryIdTest();
$methods = array_filter(get_class_methods($test), static fn (string $method): bool => str_starts_with($method, 'test'));
$failed = 0;
foreach ($methods as $method) {
    try {
        $test->$method();
        echo "PASS {$method}\n";
    } catch (Throwable $error) {
        fwrite(STDERR, "FAIL {$method}: {$error->getMessage()}\n");
        ++$failed;
    }
}
echo (count($methods) - $failed) . '/' . count($methods) . " PASS\n";
exit($failed > 0 || count($methods) === 0 ? 1 : 0);
