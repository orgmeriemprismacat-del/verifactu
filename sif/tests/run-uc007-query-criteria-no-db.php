<?php

// Only the pure search-input validator: no DB, HTTP, document access or deferred UC080 suite.
if (PHP_SAPI !== 'cli') {
    http_response_code(405);
    exit(1);
}
require __DIR__ . '/bootstrap.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$tests = new \Prisma\Sif\Tests\Unit\InvoiceQueryCriteriaValidatorTest();
$passed = 0;
$failed = 0;
foreach (get_class_methods($tests) as $method) {
    if (!str_starts_with($method, 'test')) continue;
    try {
        $tests->$method();
        echo '[PASS] ', $method, PHP_EOL;
        $passed++;
    } catch (Throwable $error) {
        echo '[FAIL] ', $method, ': ', $error->getMessage(), PHP_EOL;
        $failed++;
    }
}
restore_error_handler();
echo $passed, ' passed, ', $failed, ' failed (pure criteria tests; no DB)', PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
