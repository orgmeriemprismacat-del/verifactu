<?php

declare(strict_types=1);

/**
 * Safe UC-106 regression runner. No PDO drivers, MySQL, SMTP, HTTP or fiscal
 * mutation are required. Real MySQL query behavior requires the integration
 * tests in the isolated sif_test* database.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Unit/Uc106PersistentEnrollmentReadTest.php';

$test = new \Prisma\Sif\Tests\Unit\Uc106PersistentEnrollmentReadTest();
$methods = array_filter(
    get_class_methods($test),
    static fn (string $method): bool => str_starts_with($method, 'test')
);

$passed = 0;
$failed = 0;
foreach ($methods as $method) {
    try {
        $test->{$method}();
        echo '[PASS] ' . $method . PHP_EOL;
        ++$passed;
    } catch (\Throwable $error) {
        echo '[FAIL] ' . $method . ': ' . $error->getMessage() . PHP_EOL;
        ++$failed;
    }
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
if ($failed !== 0 || $passed === 0) {
    exit(1);
}
// Keep the established UC-106 command covering both persistence and status.
require __DIR__ . '/run-uc106-course-status-no-db.php';
