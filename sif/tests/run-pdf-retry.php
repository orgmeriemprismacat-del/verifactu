<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require __DIR__ . '/bootstrap.php';

// Destructive integration tests: TestDatabase restricts this to localhost sif_test*.
$db = \Prisma\Sif\Tests\Support\TestDatabase::connect();
$lockName = 'sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn();
$lock = $db->prepare('SELECT GET_LOCK(?, 0)');
$lock->execute([$lockName]);
if ((int) $lock->fetchColumn() !== 1) {
    throw new RuntimeException('Another suite is using this test database');
}
$passed = $failed = 0;
try {
    foreach ([
        \Prisma\Sif\Tests\Unit\TfpdfPdfEngineTest::class,
        \Prisma\Sif\Tests\Unit\VerifactuFiscalPdfRendererTest::class,
        \Prisma\Sif\Tests\Integration\PrivateDocumentWriterTest::class,
        \Prisma\Sif\Tests\Integration\FiscalDocumentJobProcessorTest::class,
    ] as $class) {
        $test = new $class();
        foreach (get_class_methods($test) as $method) {
            if (!str_starts_with($method, 'test')) {
                continue;
            }
            try {
                $test->$method();
                ++$passed;
                echo "PASS $class::$method\n";
            } catch (Throwable $exception) {
                ++$failed;
                echo "FAIL $class::$method: {$exception->getMessage()}\n";
            }
        }
    }
} finally {
    $release = $db->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
}
echo "$passed passed, $failed failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
