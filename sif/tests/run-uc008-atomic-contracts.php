<?php

declare(strict_types=1);

/**
 * Non-database regression gate for the isolated UC-008 atomic journal patch.
 * These are source contract tests; MySQL rollback/race behavior is covered
 * by the separate integration tests and must run on a dedicated test DB.
 */
$root = dirname(__DIR__);
$sources = [
    'repo' => $root . '/src/Repository/IncidentRepository.php',
    'actions' => $root . '/src/Repository/IncidentActionRepository.php',
    'service' => $root . '/src/Service/IncidentLifecycleService.php',
    'worker' => __DIR__ . '/Support/ConcurrentIncidentWorker.php',
    'concurrency' => __DIR__ . '/Integration/IncidentConcurrencyTest.php',
    'journal_tests' => __DIR__ . '/Integration/IncidentOpenJournalAtomicTest.php',
];

foreach ($sources as $key => $path) {
    $data = file_get_contents($path);
    if (!is_string($data)) {
        fwrite(STDERR, 'Missing UC-008 source file: ' . $path . PHP_EOL);
        exit(1);
    }
    $sources[$key] = $data;
}

$pass = 0;
$fail = [];
$check = static function (string $name, bool $value) use (&$pass, &$fail): void {
    if ($value) {
        ++$pass;
        echo '[PASS] ' . $name . PHP_EOL;
    } else {
        $fail[] = $name;
        fwrite(STDERR, '[FAIL] ' . $name . PHP_EOL);
    }
};

$repo = $sources['repo'];
$actions = $sources['actions'];
$service = $sources['service'];
$worker = $sources['worker'];
$concurrency = $sources['concurrency'];
$tests = $sources['journal_tests'];
$journalStart = strpos($repo, 'public function openDetailedWithJournal(');
$journalEnd = $journalStart === false ? false : strpos($repo, 'public function findById(', $journalStart);
$journal = ($journalStart !== false && $journalEnd !== false)
    ? substr($repo, $journalStart, $journalEnd - $journalStart)
    : '';
$openStart = strpos($service, 'public function open(');
$openEnd = $openStart === false ? false : strpos($service, 'public function assign(', $openStart);
$serviceOpen = ($openStart !== false && $openEnd !== false)
    ? substr($service, $openStart, $openEnd - $openStart)
    : '';

$check('Repository routes legacy open through journal', str_contains($repo, '$result = $this->openDetailedWithJournal($db, ['));
$check('Repository atomic OPEN uses existing detailed validation', str_contains($journal, '$this->openDetailed($db, $payload)'));
$check('Repository owns transaction only when not already active', str_contains($journal, '!$db->inTransaction()') && str_contains($journal, '$db->beginTransaction()'));
$check('Repository commits owned transaction', str_contains($journal, 'if ($ownsTransaction)') && str_contains($journal, '$db->commit()'));
$check('Repository rolls back owned transaction on error', str_contains($journal, '$db->rollBack()') && str_contains($journal, 'catch (\\Throwable $exception)'));
$check('Repository appends one OPEN action to journal', str_contains($journal, "(new IncidentActionRepository())->append(") && str_contains($journal, "'action_type' => 'OPEN'"));
$check('Repository uses stable action idempotency key', str_contains($journal, "'INCIDENT|OPEN|' . hash('sha256', \$seed)"));
$check('Repository persists no extra OPEN on reuse', str_contains($journal, "if (!(\$result['reused'] ?? false))"));
$check('Service opens incident and OPEN journal inside one transaction', str_contains($serviceOpen, '->openDetailed(') && str_contains($serviceOpen, '->actions->append(') && str_contains($serviceOpen, '$this->transactions->run($operation)'));
$check('Service keeps privacy projections outside OPEN mutation', str_contains($service, 'private function publicIncident(') && str_contains($service, 'private function publicAction('));
$check('Service retains transaction runner and duplicate retry', str_contains($serviceOpen, '$this->transactions->run($operation)'));
$check('Action lookup offers current read', str_contains($actions, 'bool $currentRead = false') && str_contains($actions, 'FOR UPDATE'));
$check('Action duplicate-key recovery takes current read', str_contains($actions, '$this->findByIdempotencyKey($db, $idempotencyKey, true)'));
$check('Concurrent worker has same-key mode', str_contains($worker, "'assign-idempotent'") && str_contains($worker, "'TEST|UC08|CONCURRENT|ASSIGN|SHARED'"));
$check('Concurrency suite asserts one shared journal action', str_contains($concurrency, 'testConcurrentSameAssignmentIdempotencyKeyCreatesOneActionAndReusesIt'));
foreach ([
    'testLegacyOpenWritesExactlyOneOpenJournalInSameOperation',
    'testJournalValidationFailureRollsBackIncidentAndAction',
    'testCallerTransactionOwnsCommitAndRollback',
    'testSameIdempotencyKeyReusesIncidentWithoutDuplicateOpenJournal',
    'testManagedOpenPersistsEffectiveActorAndOneOpenJournal',
] as $testName) {
    $check('Database test provided: ' . $testName, str_contains($tests, 'function ' . $testName . '('));
}

echo $pass . ' static contract checks passed; ' . count($fail) . ' failed' . PHP_EOL;
exit($fail === [] ? 0 : 1);
