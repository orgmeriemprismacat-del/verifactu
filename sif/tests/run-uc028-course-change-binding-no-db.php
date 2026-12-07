<?php

declare(strict_types=1);
/** UC028/UC071 read-only proof tests. PDO simulated; no database, migrations or network. */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Support/RefundCourseChangeFixture.php';
require_once __DIR__ . '/Support/RefundCourseChangePdo.php';
require_once __DIR__ . '/Unit/RefundRegistrationCourseChangeBindingTest.php';
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$test = new \Prisma\Sif\Tests\Unit\RefundRegistrationCourseChangeBindingTest(); $pass = 0; $fail = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$pass; echo '[PASS] ', $method->getName(), PHP_EOL; }
    catch (Throwable $e) { ++$fail; echo '[FAIL] ', $method->getName(), ': ', $e->getMessage(), PHP_EOL; }
}
echo "UC028 course-change binding: {$pass} passed, {$fail} failed; SQL simulated, no real database", PHP_EOL;
exit($pass > 0 && $fail === 0 ? 0 : 1);
