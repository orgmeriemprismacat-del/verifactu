<?php
declare(strict_types=1);

// Offline UC-012 policy check only; no DB, email, notification or legacy mutation.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/DebtClaimPolicyTest.php';

$suite = new \Prisma\Sif\Tests\Unit\DebtClaimPolicyTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($suite))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($suite); ++$passed; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL; }
}
echo "UC-012 policy: $passed passed, $failed failed" . PHP_EOL;
exit($passed === 7 && $failed === 0 ? 0 : 1);
