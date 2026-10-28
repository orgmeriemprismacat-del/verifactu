<?php

declare(strict_types=1);
/** UC028 cancellation reader: simulated PDO, no database, migrations or network. */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Support/RefundCancellationFixture.php';
require_once __DIR__ . '/Support/RefundCancellationPdo.php';
require_once __DIR__ . '/Unit/RefundRegistrationCancellationBindingTest.php';
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$test = new \Prisma\Sif\Tests\Unit\RefundRegistrationCancellationBindingTest(); $pass = 0; $fail = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$pass; echo '[PASS] ', $method->getName(), PHP_EOL; }
    catch (Throwable $e) { ++$fail; echo '[FAIL] ', $method->getName(), ': ', $e->getMessage(), PHP_EOL; }
}
echo "UC028 cancellation binding: {$pass} passed, {$fail} failed; SQL simulated, no real database", PHP_EOL;
exit($pass > 0 && $fail === 0 ? 0 : 1);
