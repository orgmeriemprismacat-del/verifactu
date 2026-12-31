<?php

declare(strict_types=1);

// Internal suite worker. Isolation prevents globals or fatal class collisions
// in one file from stopping every other test file in the suite.
require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
try {
    $file = realpath($argv[1] ?? '');
    $parent = $argv[2] ?? '';
    $allowedDirectories = array_map('realpath', [__DIR__.'/Database', __DIR__.'/Integration', __DIR__.'/Unit']);
    if (!is_string($file) || !in_array(dirname($file), $allowedDirectories, true)
        || !str_ends_with($file, 'Test.php') || preg_match('/^[1-9][0-9]*$/D', $parent) !== 1) {
        throw new RuntimeException('Invalid test-file worker invocation');
    }
    $db = \Prisma\Sif\Tests\Support\TestDatabase::connect();
    $lockName = 'sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn();
    $owner = $db->prepare('SELECT IS_USED_LOCK(?)');
    $owner->execute([$lockName]);
    if ((string) $owner->fetchColumn() !== $parent) {
        throw new RuntimeException('Test-file worker requires the parent suite lock');
    }
    // UC013 checkout and validation rebuild WEB tables in a separate sif_test_*
    // schema. Scope this override to the worker and the CLIs it launches.
    if (dirname($file) === __DIR__.'/Integration' && in_array(basename($file), [
        'RedsysUsocInvoiceServiceTest.php', 'RedsysUsocWorkerEndToEndTest.php',
        'UsocCourseChangeLegacyHandoffServiceTest.php', 'UsocCourseChangeNoticeTest.php',
        'UsocEndToEndFlowTest.php', 'UsocEntityInvoiceServiceTest.php', 'UsocValidationDecisionServiceTest.php',
    ], true)) {
        $legacy = (string) getenv('SIF_LEGACY_DB_DSN');
        $dsn = preg_replace('/;dbname=sif_legacy_test(?=;|$)/', ';dbname=sif_test_uc013_legacy_validation', $legacy);
        if ($dsn !== $legacy) {
            \Prisma\Sif\Tests\Support\TestDatabase::assertSafeTestConfig(['env' => getenv('SIF_ENV'), 'db' => ['dsn' => $dsn]]);
            if ($db->query('SELECT DATABASE()')->fetchColumn() === 'sif_test_uc013_legacy_validation') {
                throw new RuntimeException('UC013 requires separate WEB and SIF databases');
            }
            putenv('SIF_LEGACY_DB_DSN='.$dsn);
        }
    }
    require_once $file;
} catch (Throwable $exception) {
    $name = is_string($file ?? null) ? basename(dirname($file)).'/'.basename($file) : 'invalid-file';
    echo "[FAIL] LOAD {$name}: {$exception->getMessage()}\n";
    $failed++;
}

if ($failed === 0) {
    $classes = array_filter(get_declared_classes(), static fn (string $class): bool =>
        str_starts_with($class, 'Prisma\\Sif\\Tests\\') && str_ends_with($class, 'Test')
        && (new ReflectionClass($class))->getFileName() === $file);
    foreach ($classes as $class) {
        $reflection = new ReflectionClass($class);
        if ($reflection->isAbstract()) continue;
        try {
            $instance = $reflection->newInstance();
        } catch (Throwable $exception) {
            echo "[FAIL] {$class}::__construct: {$exception->getMessage()}\n";
            $failed++;
            continue;
        }
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getName(), 'test')) continue;
            $name = $class . '::' . $method->getName();
            try {
                $method->invoke($instance);
                echo "[PASS] {$name}\n";
                $passed++;
            } catch (Throwable $exception) {
                echo "[FAIL] {$name}: {$exception->getMessage()}\n";
                $failed++;
            }
        }
    }
}

// A missing trailer is an abnormal process exit, counted as a failure by the
// parent. Do not derive totals from arbitrary output emitted by a test method.
echo "\nSIF_TEST_FILE_RESULT:";
echo json_encode(['passed'=>$passed,'failed'=>$failed], JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed > 0 ? 1 : 0);
