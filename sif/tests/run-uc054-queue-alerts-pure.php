<?php

// Offline UC-054 regression: no DB, certificate, HTTP, SOAP or environment access.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\AeatQueueOperationalAlerts;

$policy = new AeatQueueOperationalAlerts();
$healthy = [
    'counts' => [
        'PENDING' => 0, 'PROCESSING' => 0, 'RETRY' => 0,
        'REVIEW' => 0, 'SENT' => 0, 'DEAD_LETTER' => 0,
    ],
    'due' => 0,
    'stale_locks' => 0,
];
$cases = [
    ['name' => 'empty', 'metrics' => $healthy, 'dead' => 1, 'due' => 100, 'expected' => []],
    ['name' => 'review_even_without_due', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['REVIEW' => 1],
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['AEAT_REVIEW_REQUIRED']],
    ['name' => 'all_alerts', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 1, 'REVIEW' => 1], 'due' => 100, 'stale_locks' => 1,
    ]), 'dead' => 1, 'due' => 100,
        'expected' => ['DEAD_LETTER_THRESHOLD', 'AEAT_REVIEW_REQUIRED', 'DUE_QUEUE_THRESHOLD', 'STALE_WORKER_LOCK']],
    ['name' => 'configurable_threshold', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 2], 'due' => 99,
    ]), 'dead' => 3, 'due' => 100, 'expected' => []],
    ['name' => 'pdo_decimal_strings', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['PENDING' => '12', 'PROCESSING' => '0', 'RETRY' => '2', 'REVIEW' => '0',
            'SENT' => '43', 'DEAD_LETTER' => '0'], 'due' => '2', 'stale_locks' => '0',
    ]), 'dead' => 1, 'due' => 100, 'expected' => []],
    ['name' => 'padded_decimal_strings', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['PENDING' => '0004', 'REVIEW' => '0000'], 'due' => '0000',
    ]), 'dead' => 1, 'due' => 100, 'expected' => []],
];

$failed = 0;
foreach ($cases as $case) {
    $actual = $policy->evaluate($case['metrics'], $case['dead'], $case['due']);
    if ($actual !== $case['expected']) {
        fwrite(STDERR, '[FAIL] UC054 queue alerts ' . $case['name'] . PHP_EOL);
        $failed++;
    } else {
        echo '[PASS] UC054 queue alerts ' . $case['name'] . PHP_EOL;
    }
}

$withoutStatus = $healthy;
unset($withoutStatus['counts']['PENDING']);
$withoutReview = $healthy;
unset($withoutReview['counts']['REVIEW']);
$withoutDue = $healthy;
unset($withoutDue['due']);
$unknownStatus = $healthy;
$unknownStatus['counts']['UNKNOWN'] = 1;

$invalid = [
    ['name' => 'counts_not_array', 'metrics' => array_replace($healthy, ['counts' => 'invalid']), 'dead' => 1, 'due' => 100],
    ['name' => 'invalid_due_threshold', 'metrics' => $healthy, 'dead' => 1, 'due' => 0],
    ['name' => 'invalid_negative_dead_letter_threshold', 'metrics' => $healthy, 'dead' => -1, 'due' => 100],
    ['name' => 'missing_pending_count', 'metrics' => $withoutStatus, 'dead' => 1, 'due' => 100],
    ['name' => 'missing_review_count', 'metrics' => $withoutReview, 'dead' => 1, 'due' => 100],
    ['name' => 'unknown_queue_status', 'metrics' => $unknownStatus, 'dead' => 1, 'due' => 100],
    ['name' => 'negative_review_count', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['REVIEW' => -1],
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'invalid_processing_count', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['PROCESSING' => '1.5'],
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'boolean_sent_count', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['SENT' => true],
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'overflow_pending_count', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['PENDING' => ((string) PHP_INT_MAX) . '0'],
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'missing_due', 'metrics' => $withoutDue, 'dead' => 1, 'due' => 100],
    ['name' => 'negative_stale_locks', 'metrics' => array_replace($healthy, [
        'stale_locks' => -1,
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'boolean_due', 'metrics' => array_replace($healthy, [
        'due' => true,
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'overflow_due', 'metrics' => array_replace($healthy, [
        'due' => ((string) PHP_INT_MAX) . '0',
    ]), 'dead' => 1, 'due' => 100],
];
foreach ($invalid as $case) {
    try {
        $policy->evaluate($case['metrics'], $case['dead'], $case['due']);
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ' accepted' . PHP_EOL);
        $failed++;
    } catch (InvalidArgumentException) {
        echo '[PASS] UC054 ' . $case['name'] . ' rejected' . PHP_EOL;
    }
}

exit($failed === 0 ? 0 : 1);
