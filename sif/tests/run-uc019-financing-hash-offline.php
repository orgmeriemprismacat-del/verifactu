<?php
declare(strict_types=1);
// Offline USOC financing fingerprint checks; no database or fiscal effects.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/UsocFinancingTermsStateHasherTest.php';
$tests = new \Prisma\Sif\Tests\Unit\UsocFinancingTermsStateHasherTest();
$passed = $failed = 0;
foreach ((new ReflectionClass($tests))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($tests); ++$passed; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL; }
}
echo "$passed passed, $failed failed" . PHP_EOL;
exit($passed === 5 && $failed === 0 ? 0 : 1);
