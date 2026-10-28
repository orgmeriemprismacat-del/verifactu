<?php

declare(strict_types=1);
/** UC028 workflow regressions over production classes and a strict simulated PDO. No database or migrations. */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Support/RefundCourseChangeFixture.php';
require_once __DIR__ . '/Support/RefundCancellationFixture.php';
require_once __DIR__ . '/Support/RefundWorkflowPdo.php';
require_once __DIR__ . '/Unit/RefundRegistrationWorkflowTest.php';
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$test = new \Prisma\Sif\Tests\Unit\RefundRegistrationWorkflowTest();
$passed = 0; $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); echo '[PASS] ', $method->getName(), PHP_EOL; ++$passed; }
    catch (Throwable $error) { echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL; ++$failed; }
}
echo "UC028 workflow: {$passed} passed, {$failed} failed", PHP_EOL;
exit($passed > 0 && $failed === 0 ? 0 : 1);
