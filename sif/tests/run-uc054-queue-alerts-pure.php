<?php

declare(strict_types=1);

// No DB, certificate, SOAP or environment access. Exercise the exact policy
// with the same six status categories supplied by FiscalQueueMetricsRepository.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\AeatQueueOperationalAlerts;

$policy = new AeatQueueOperationalAlerts();
$healthy = [
    'counts' => [
        'PENDING' => 0,
        'PROCESSING' => 0,
        'RETRY' => 0,
        'REVIEW' => 0,
        'SENT' => 0,
        'DEAD_LETTER' => 0,
    ],
    'due' => 0,
    'stale_locks' => 0,
];

$cases = [
    ['name' => 'healthy', 'metrics' => $healthy, 'dead' => 1, 'due' => 100, 'expected' => []],
    [
        'name' => 'REVIEW blocks even with zero due',
        'metrics' => array_replace_recursive($healthy, ['counts' => ['REVIEW' => 1]]),
        'dead' => 1, 'due' => 100,
        'expected' => ['AEAT_REVIEW_REQUIRED'],
    ],
    [
        'name' => 'simultaneous dead/review/due/stale alerts',
        'metrics' => array_replace_recursive($healthy, [
            'counts' => ['DEAD_LETTER' => 1, 'REVIEW' => 1],
            'due' => 100,
            'stale_locks' => 1,
        ]),
        'dead' => 1, 'due' => 100,
        'expected' => ['DEAD_LETTER_THRESHOLD', 'AEAT_REVIEW_REQUIRED', 'DUE_QUEUE_THRESHOLD', 'STALE_WORKER_LOCK'],
    ],
    [
        'name' => 'dead letters below configured threshold',
        'metrics' => array_replace_recursive($healthy, ['counts' => ['DEAD_LETTER' => 2], 'due' => 99]),
        'dead' => 3, 'due' => 100,
        'expected' => [],
    ],
    [
        'name' => 'PDO decimal-string counters',
        'metrics' => array_replace_recursive($healthy, ['counts' => ['REVIEW' => '1'], 'due' => '0']),
        'dead' => 1, 'due' => 100,
        'expected' => ['AEAT_REVIEW_REQUIRED'],
    ],
];

$passed = 0;
$failed = 0;
foreach ($cases as $case) {
    try {
        $actual = $policy->evaluate($case['metrics'], $case['dead'], $case['due']);
        if ($actual !== $case['expected']) {
            throw new RuntimeException('Unexpected alert set');
        }
        echo '[PASS] UC054 ' . $case['name'] . PHP_EOL;
        ++$passed;
    } catch (Throwable $error) {
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ': ' . $error->getMessage() . PHP_EOL);
        ++$failed;
    }
}

// Isolate each negative case to the broken dimension, instead of allowing
// a missing unrelated status to cause a misleading false-positive test.
$withoutReview = $healthy;
unset($withoutReview['counts']['REVIEW']);
$withoutPending = $healthy;
unset($withoutPending['counts']['PENDING']);
$withoutDue = $healthy;
unset($withoutDue['due']);

$invalidCases = [
    ['name' => 'counts_not_array', 'metrics' => array_replace($healthy, ['counts' => 'invalid']), 'dead' => 1, 'due' => 100],
    ['name' => 'invalid_due_threshold', 'metrics' => $healthy, 'dead' => 1, 'due' => 0],
    ['name' => 'invalid_negative_dead_letter_threshold', 'metrics' => $healthy, 'dead' => -1, 'due' => 100],
    ['name' => 'missing_review_count', 'metrics' => $withoutReview, 'dead' => 1, 'due' => 100],
    ['name' => 'missing_pending_count', 'metrics' => $withoutPending, 'dead' => 1, 'due' => 100],
    ['name' => 'negative_review_count', 'metrics' => array_replace_recursive($healthy, ['counts' => ['REVIEW' => -1]]), 'dead' => 1, 'due' => 100],
    ['name' => 'unknown_queue_status', 'metrics' => array_replace_recursive($healthy, ['counts' => ['UNKNOWN' => 1]]), 'dead' => 1, 'due' => 100],
    ['name' => 'missing_due', 'metrics' => $withoutDue, 'dead' => 1, 'due' => 100],
    ['name' => 'negative_stale_locks', 'metrics' => array_replace($healthy, ['stale_locks' => -1]), 'dead' => 1, 'due' => 100],
    ['name' => 'overflow_due', 'metrics' => array_replace($healthy, ['due' => '9999999999999999999999999999']), 'dead' => 1, 'due' => 100],
];

foreach ($invalidCases as $case) {
    try {
        $policy->evaluate($case['metrics'], $case['dead'], $case['due']);
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ' accepted' . PHP_EOL);
        ++$failed;
    } catch (InvalidArgumentException) {
        echo '[PASS] UC054 ' . $case['name'] . ' rejected' . PHP_EOL;
        ++$passed;
    } catch (Throwable $error) {
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ': wrong exception ' . get_class($error) . PHP_EOL);
        ++$failed;
    }
}

echo "UC054 queue alerts (pure): {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 && $passed === 15 ? 0 : 1);
