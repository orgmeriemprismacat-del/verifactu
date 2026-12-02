<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Unit/GiftDestinationPreflightTest.php';

$test = new \Prisma\Sif\Tests\Unit\GiftDestinationPreflightTest();
$failed = 0;
$passed = 0;
foreach (get_class_methods($test) as $method) {
    if (!str_starts_with($method, 'test')) {
        continue;
    }
    try {
        $test->$method();
        echo "[PASS] $method\n";
        $passed++;
    } catch (Throwable $exception) {
        echo "[FAIL] $method: ", $exception->getMessage(), "\n";
        $failed++;
    }
}
echo "UC-018 destination preflight: $passed passed, $failed failed (scripted PDO, not MySQL)\n";
exit($failed > 0 ? 1 : 0);
