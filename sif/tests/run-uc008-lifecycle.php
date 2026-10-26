<?php
// Isolated MySQL test database required; each database test uses TestDatabase::fresh().
require __DIR__ . '/bootstrap.php';
$names = ['IncidentLifecycleTest', 'IncidentConcurrencyTest', 'IncidentOpenJournalAtomicTest', 'IncidentPanelUiContractTest', 'IncidentReadProjectionTest', 'IncidentPanelLaunchAuthenticatorTest', 'PanelLaunchSecurityTest', 'IncidentInternalApiSecurityTest', 'IncidentLifecycleRecoveryTest', 'IncidentLifecycleKeyCollationTest', 'AeatReviewReconciliationServiceTest', 'AeatEvidenceReconciliationServiceTest', 'FiscalQueueIncidentJournalTest', 'FiscalQueueProcessorTest', 'FiscalLifecycleCoverageTest', 'RedsysCallbackWorkerTest', 'DocumentsAndIncidentsTest'];
// Share the global runner lock so this subset cannot race another test suite.
$db = \Prisma\Sif\Tests\Support\TestDatabase::connect();
$lock = $db->prepare('SELECT GET_LOCK(?, 0)');
$lock->execute(['sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn()]);
if ((int) $lock->fetchColumn() !== 1) {
    throw new RuntimeException('Another test suite is using this database.');
}
$pass = $fail = 0;
foreach ($names as $name) {
    $class = 'Prisma\\Sif\\Tests\\Integration\\' . $name;
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->name, 'test')) continue;
        try {$method->invoke($test); ++$pass; echo "PASS $name::{$method->name}\n";}
        catch (Throwable $e) {++$fail; echo "FAIL $name::{$method->name}: {$e->getMessage()}\n";}
    }
}
echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
