<?php

declare(strict_types=1);

/**
 * Non-DB source guard for UC-008 AEAT worker callers.
 * Execution: php sif/tests/run-uc008-aeat-worker-journal-contract.php
 * Does NOT prove transactional behavior or MySQL race handling.
 */
$root = dirname(__DIR__);
$worker = file_get_contents($root . '/src/Service/FiscalQueueProcessor.php');
$repository = file_get_contents($root . '/src/Repository/IncidentRepository.php');
if (!is_string($worker) || !is_string($repository)) {
    fwrite(STDERR, "[FAIL] Missing worker or repository source\n");
    exit(1);
}

$checks = [
    'atomic API available in repository' =>
        str_contains($repository, 'public function openDetailedWithJournal('),
    'four AEAT incident producers call atomic API' =>
        substr_count($worker, '->openDetailedWithJournal(') === 4,
    'no AEAT producer bypasses OPEN journal' =>
        substr_count($worker, '->openDetailed(') === 0,
    'all four journal writes attribute system actor' =>
        substr_count($worker, "'actor_id' => 'sif-aeat-worker'") === 4
        && substr_count($worker, "'actor_role' => 'SYSTEM'") === 4,
];

$regions = [
    'stale processing' => ['function recoverStaleLocks(', 'function integrityFailure('],
    'integrity failure' => ['function integrityFailure(', 'function failure('],
    'dead letter' => ['function failure(', 'function reviewHold('],
    'review hold' => ['function reviewHold(', null],
];
foreach ($regions as $label => [$startMarker, $endMarker]) {
    $start = strpos($worker, $startMarker);
    $end = $endMarker === null ? strlen($worker) : strpos($worker, $endMarker);
    $section = $start === false || $end === false || $end <= $start
        ? ''
        : substr($worker, $start, $end - $start);
    $checks[$label . ' uses transaction and OPEN journal'] =
        str_contains($section, '$this->transactions->run(')
        && substr_count($section, '->openDetailedWithJournal(') === 1
        && str_contains($section, "'actor_id' => 'sif-aeat-worker'");
}

$passed = 0;
foreach ($checks as $label => $ok) {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $passed += $ok ? 1 : 0;
}

echo $passed . '/' . count($checks) . ' source checks passed' . PHP_EOL;
exit($passed === count($checks) ? 0 : 1);
