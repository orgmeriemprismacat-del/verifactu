<?php

declare(strict_types=1);

// Offline USOC snapshot policy only. No SIF DB, legacy DB or Redsys.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/UsocIntentSnapshotValidatorOfflineTest.php';
$test = new \Prisma\Sif\Tests\Unit\UsocIntentSnapshotValidatorOfflineTest();
$passed = $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$passed; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . PHP_EOL; }
}
echo "USOC snapshot: $passed passed, $failed failed" . PHP_EOL;
exit($passed === 6 && $failed === 0 ? 0 : 1);
