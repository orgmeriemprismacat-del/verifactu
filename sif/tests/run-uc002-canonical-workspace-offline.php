<?php

declare(strict_types=1);

/**
 * Non-destructive UC-002 workspace unit runner.
 * Uses the promoted intranet/ source; never invokes TestDatabase::fresh().
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Unit/SifPaymentWorkspaceTest.php';

$expected = realpath(dirname(__DIR__, 2) . '/intranet/SifPaymentWorkspace.php');
$actual = realpath((string) (new ReflectionClass(\SifPaymentWorkspace::class))->getFileName());
if ($expected === false || $actual === false || !hash_equals($expected, $actual)) {
    fwrite(STDERR, "[FAIL] UC-002 workspace test must load intranet/SifPaymentWorkspace.php, not codi-drive/original\n");
    exit(1);
}
echo "[PASS] Canonical workspace source loaded\n";

if (!extension_loaded('mbstring')) {
    fwrite(STDERR, "[INFRASTRUCTURE NOT EXECUTED] Full UC-002 workspace unit suite requires PHP mbstring\n");
    exit(2);
}

$test = new \Prisma\Sif\Tests\Unit\SifPaymentWorkspaceTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        ++$passed;
        echo '[PASS] ' . $method->getName() . "\n";
    } catch (Throwable $error) {
        ++$failed;
        echo '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . "\n";
    }
}
echo "UC-002 canonical workspace: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
