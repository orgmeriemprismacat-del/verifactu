<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\TestRunnerFailureIsolationTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try {
        $method->invoke($test);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        $passed++;
    } catch (Throwable $exception) {
        echo '[FAIL] ' . $method->getName() . ': ' . $exception->getMessage() . PHP_EOL;
        $failed++;
    }
}
echo json_encode(['suite'=>'SIF_TEST_RUNNER_FAILURE_ISOLATION','passed'=>$passed,'failed'=>$failed,
    'mysql_executed'=>false,'test_database_bootstrap'=>'synthetic child fixture'], JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed > 0 || $passed === 0 ? 1 : 0);
