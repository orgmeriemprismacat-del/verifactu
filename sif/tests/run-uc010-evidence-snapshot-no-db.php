<?php

declare(strict_types=1);

// Pure PHP test. No connection, MySQL, DDL, SIF writer, or global release flags.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/Uc010EvidenceSnapshotGuardTest.php';

$instance = new \Prisma\Sif\Tests\Unit\Uc010EvidenceSnapshotGuardTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($instance))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($instance);
        echo '[PASS] ', $method->getName(), PHP_EOL;
        $passed++;
    } catch (Throwable $error) {
        echo '[FAIL] ', $method->getName(), ': ', $error->getMessage(), PHP_EOL;
        $failed++;
    }
}

echo "UC-010 evidence snapshot: {$passed} passed, {$failed} failed; no DB/DDL.\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
