<?php

declare(strict_types=1);

// Destructive synthetic tests: only an explicitly named sif_test* on localhost.
// Does not send SOAP/SMTP or contact hosting. Child workers use fake transport.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

if (PHP_SAPI !== 'cli') { exit(1); }
try {
    foreach (['pdo_mysql', 'mbstring', 'ctype', 'dom'] as $extension) {
        if (!extension_loaded($extension)) { throw new RuntimeException('Missing PHP extension: ' . $extension); }
    }
    $db = TestDatabase::connect();
    $lockName = 'sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn();
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) { throw new RuntimeException('Another suite is using this test database'); }
} catch (Throwable $error) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
$passed = 0; $failed = 0;
try {
    foreach ([
        'FiscalQueueProcessorTest', 'FiscalQueueIncidentJournalTest', 'AeatWorkflowTest',
        'AeatReviewReconciliationServiceTest', 'AeatEvidenceReconciliationServiceTest', 'AeatOperationsReadRepositoryTest',
        'AeatOperationalAlertPublisherTest', 'Uc077WorkerConcurrencyTest',
        'FiscalQueueMetricsRepositoryTest', 'AeatWorkerPreflightScriptTest',
        'AeatOperationsPreflightContractTest', 'Uc077QueuePreflightTest',
    ] as $name) {
        $class = 'Prisma\\Sif\\Tests\\Integration\\' . $name;
        $test = new $class();
        foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->name, 'test')) { continue; }
            try {
                $method->invoke($test);
                ++$passed;
                echo '[PASS] ' . $name . '::' . $method->name . PHP_EOL;
            } catch (Throwable $error) {
                ++$failed;
                echo '[FAIL] ' . $name . '::' . $method->name . ': ' . $error->getMessage() . PHP_EOL;
            }
        }
    }
} finally {
    $release = $db->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
}
echo "UC-077 MySQL: $passed passed, $failed failed; synthetic transport only\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
