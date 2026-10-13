<?php

declare(strict_types=1);

// Pure artifact/config/evidence tests. No DB, network or version activation.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';

$passed = 0;
$failed = 0;
foreach (['ReleaseManifestBuilderTest', 'ReleaseManifestVerifierTest',
    'RuntimeConfigFingerprintTest', 'BackupRestoreEvidenceRepositoryTest'] as $name) {
    require __DIR__ . '/Unit/' . $name . '.php';
    $class = 'Prisma\\Sif\\Tests\\Unit\\' . $name;
    $instance = new $class();
    foreach ((new ReflectionClass($instance))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($instance);
            echo '[PASS] ', $name, '::', $method->getName(), PHP_EOL;
            $passed++;
        } catch (Throwable $error) {
            echo '[FAIL] ', $name, '::', $method->getName(), ': ', $error->getMessage(), PHP_EOL;
            $failed++;
        }
    }
}
echo "UC-010 artifact/config/evidence: {$passed} passed, {$failed} failed", PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
