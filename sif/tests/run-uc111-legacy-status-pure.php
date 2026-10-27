<?php

declare(strict_types=1);

/**
 * No DB, HTTP, SMTP, file uploads or background work.
 * Usage: php sif/tests/run-uc111-legacy-status-pure.php
 */
require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\NovicePromotionLegacyStatusTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ', $method->getName(), "\n";
        $passed++;
    } catch (Throwable $error) {
        fwrite(STDERR, '[FAIL] ' . $method->getName() . ': ' . $error->getMessage() . "\n");
        $failed++;
    }
}

echo "UC-111 legacy status (offline): {$passed} PASS / {$failed} FAIL\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
