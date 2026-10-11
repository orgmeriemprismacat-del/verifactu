<?php
declare(strict_types=1);
// Read-only covered-invoice payload unit suite; no database or invoice issuance.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/RedsysCoveredInvoicePaymentContractTest.php';
$suite = new \Prisma\Sif\Tests\Unit\RedsysCoveredInvoicePaymentContractTest();
$passed=$failed=0;
foreach ((new ReflectionClass($suite))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($suite); ++$passed; }
    catch (Throwable $exception) { ++$failed; echo '[FAIL] '.$method->getName().': '.$exception->getMessage().PHP_EOL; }
}
echo "UC-003 covered invoice contract: $passed passed, $failed failed".PHP_EOL;
exit($passed === 6 && $failed === 0 ? 0 : 1);
