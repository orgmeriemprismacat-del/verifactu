<?php

declare(strict_types=1);

// UC-020b: safe unit-only runner. No DB, SMTP, AEAT, Redsys or filesystem writes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/ResolvedInvoiceVisibilityPolicyTest.php';

$test = new \Prisma\Sif\Tests\Unit\ResolvedInvoiceVisibilityPolicyTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ', $method->getName(), PHP_EOL;
        ++$passed;
    } catch (Throwable $error) {
        echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL;
        ++$failed;
    }
}

echo "UC-020b invoice projection: {$passed} passed, {$failed} failed; no DB/HTTP/SMTP", PHP_EOL;
exit($passed === 0 || $failed !== 0 ? 1 : 0);
