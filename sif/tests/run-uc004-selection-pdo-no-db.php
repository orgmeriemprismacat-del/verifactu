<?php

// UC-004 selection PDO silent-error tests: fake PDO objects, never a real DB.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/InvoiceBeforePaymentSelectionRepositoryPdoFailureTest.php';

$test = new \Prisma\Sif\Tests\Unit\InvoiceBeforePaymentSelectionRepositoryPdoFailureTest();
$methods = array_filter(get_class_methods($test), static fn (string $m): bool => str_starts_with($m, 'test'));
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
