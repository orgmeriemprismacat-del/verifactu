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
    'head' => null,
    'flow_control_hold' => false,
];
$reviewHead = [
    'queue_id' => 7, 'status' => 'REVIEW', 'attempts' => 2,
    'next_retry_at' => null, 'locked_at' => null,
];
$deadHead = array_replace($reviewHead, ['status' => 'DEAD_LETTER']);
$processingHead = array_replace($reviewHead, ['status' => 'PROCESSING', 'locked_at' => '2026-10-18 00:00:00']);
$cases = [
    ['name' => 'historical_rejections_with_verified_corrections', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 2], 'resolved_terminal' => 2, 'unresolved_dead_letter' => 0,
    ]), 'dead' => 1, 'due' => 100, 'expected' => []],
    ['name' => 'one_unresolved_rejection_still_alerts', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 2], 'resolved_terminal' => 1, 'unresolved_dead_letter' => 1,
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['DEAD_LETTER_THRESHOLD']],
    ['name' => 'resolution_decimal_strings', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => '0002'], 'resolved_terminal' => '0002', 'unresolved_dead_letter' => '0000',
    ]), 'dead' => 1, 'due' => 100, 'expected' => []],
    ['name' => 'changed_head_overrides_resolved_aggregate', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 1], 'resolved_terminal' => 1, 'unresolved_dead_letter' => 0, 'head' => $deadHead,
    ]), 'dead' => 3, 'due' => 100, 'expected' => ['AEAT_DEAD_LETTER_HEAD_BLOCKED']],
    ['name' => 'correction_resolution_does_not_clear_hold', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 1], 'resolved_terminal' => 1, 'unresolved_dead_letter' => 0, 'flow_control_hold' => true,
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['AEAT_FLOW_CONTROL_HOLD']],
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
    ['name' => 'review_head_after_counts_read', 'metrics' => array_replace($healthy, [
        'head' => $reviewHead,
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['AEAT_REVIEW_REQUIRED']],
    ['name' => 'dead_letter_head_default_threshold', 'metrics' => array_replace($healthy, [
        'head' => $deadHead,
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['DEAD_LETTER_THRESHOLD']],
    ['name' => 'dead_letter_head_blocks_even_below_threshold', 'metrics' => array_replace($healthy, [
        'head' => $deadHead,
    ]), 'dead' => 3, 'due' => 100, 'expected' => ['AEAT_DEAD_LETTER_HEAD_BLOCKED']],
    ['name' => 'dead_letter_head_and_count_below_threshold', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 2], 'head' => $deadHead,
    ]), 'dead' => 3, 'due' => 100, 'expected' => ['AEAT_DEAD_LETTER_HEAD_BLOCKED']],
    ['name' => 'dead_letter_head_at_threshold_uses_existing_alert', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 3], 'head' => $deadHead,
    ]), 'dead' => 3, 'due' => 100, 'expected' => ['DEAD_LETTER_THRESHOLD']],
    ['name' => 'processing_head_without_stale_lock', 'metrics' => array_replace($healthy, [
        'head' => $processingHead,
    ]), 'dead' => 1, 'due' => 100, 'expected' => []],
    ['name' => 'pending_head_exhausted_even_without_due', 'metrics' => array_replace($healthy, [
        'head' => ['queue_id' => 21, 'status' => 'PENDING', 'attempts' => 3,
            'next_retry_at' => null, 'locked_at' => null],
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['AEAT_HEAD_ATTEMPTS_EXHAUSTED']],
    ['name' => 'retry_head_exhausted', 'metrics' => array_replace($healthy, [
        'head' => ['queue_id' => 22, 'status' => 'RETRY', 'attempts' => 4,
            'next_retry_at' => '2026-10-20 12:00:00', 'locked_at' => null],
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['AEAT_HEAD_ATTEMPTS_EXHAUSTED']],
    ['name' => 'pending_head_below_budget', 'metrics' => array_replace($healthy, [
        'head' => ['queue_id' => 23, 'status' => 'PENDING', 'attempts' => 2,
            'next_retry_at' => null, 'locked_at' => null],
    ]), 'dead' => 1, 'due' => 100, 'expected' => []],
    ['name' => 'retry_head_below_custom_budget', 'metrics' => array_replace($healthy, [
        'head' => ['queue_id' => 24, 'status' => 'RETRY', 'attempts' => 3,
            'next_retry_at' => null, 'locked_at' => null],
    ]), 'dead' => 1, 'due' => 100, 'max_attempts' => 4, 'expected' => []],
    ['name' => 'retry_head_at_custom_budget', 'metrics' => array_replace($healthy, [
        'head' => ['queue_id' => 24, 'status' => 'RETRY', 'attempts' => 4,
            'next_retry_at' => null, 'locked_at' => null],
    ]), 'dead' => 1, 'due' => 100, 'max_attempts' => 4, 'expected' => ['AEAT_HEAD_ATTEMPTS_EXHAUSTED']],
    ['name' => 'pending_head_at_one_attempt_budget', 'metrics' => array_replace($healthy, [
        'head' => ['queue_id' => 24, 'status' => 'PENDING', 'attempts' => '1',
            'next_retry_at' => null, 'locked_at' => null],
    ]), 'dead' => 1, 'due' => 100, 'max_attempts' => 1, 'expected' => ['AEAT_HEAD_ATTEMPTS_EXHAUSTED']],
    ['name' => 'processing_head_at_budget_not_exhaustion_alert', 'metrics' => array_replace($healthy, [
        'head' => ['queue_id' => 25, 'status' => 'PROCESSING', 'attempts' => 3,
            'next_retry_at' => null, 'locked_at' => '2026-10-20 12:00:00'],
    ]), 'dead' => 1, 'due' => 100, 'expected' => []],
    ['name' => 'durable_flow_control_hold', 'metrics' => array_replace($healthy, [
        'flow_control_hold' => true,
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['AEAT_FLOW_CONTROL_HOLD']],
    ['name' => 'flow_hold_with_review', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['REVIEW' => 1], 'flow_control_hold' => true,
    ]), 'dead' => 1, 'due' => 100, 'expected' => ['AEAT_REVIEW_REQUIRED', 'AEAT_FLOW_CONTROL_HOLD']],
];

$staleLockCases = [
    ['name' => 'stale_default_unset', 'raw' => false, 'expected' => 900],
    ['name' => 'stale_minimum_60', 'raw' => '60', 'expected' => 60],
    ['name' => 'stale_explicit_900', 'raw' => '900', 'expected' => 900],
    ['name' => 'stale_padded_60', 'raw' => '00060', 'expected' => 60],
];
$invalidStaleLockCases = [
    ['name' => 'stale_1_rejected', 'raw' => '1'],
    ['name' => 'stale_59_rejected', 'raw' => '59'],
    ['name' => 'stale_0_rejected', 'raw' => '0'],
    ['name' => 'stale_empty_rejected', 'raw' => ''],
    ['name' => 'stale_bad_rejected', 'raw' => 'text'],
    ['name' => 'stale_overflow_rejected', 'raw' => ((string) PHP_INT_MAX) . '0'],
];

$thresholdCases = [
    ['name' => 'threshold_default_unset', 'raw' => false, 'default' => 100, 'expected' => 100],
    ['name' => 'threshold_explicit', 'raw' => '3', 'default' => 1, 'expected' => 3],
    ['name' => 'threshold_zero_padded', 'raw' => '0003', 'default' => 1, 'expected' => 3],
];
$invalidThresholds = [
    ['name' => 'threshold_explicit_zero', 'raw' => '0'],
    ['name' => 'threshold_negative', 'raw' => '-1'],
    ['name' => 'threshold_empty', 'raw' => ''],
    ['name' => 'threshold_decimal', 'raw' => '1.5'],
    ['name' => 'threshold_overflow', 'raw' => ((string) PHP_INT_MAX) . '0'],
    ['name' => 'threshold_non_numeric', 'raw' => 'abc'],
];

$failed = 0;
foreach ($staleLockCases as $case) {
    try {
        $actual = AeatQueueOperationalAlerts::staleLockSeconds($case['raw']);
        if ($actual !== $case['expected']) {
            throw new \RuntimeException('Invalid stale-lock threshold result.');
        }
        echo '[PASS] UC054 ' . $case['name'] . PHP_EOL;
    } catch (\Throwable $error) {
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . PHP_EOL);
        $failed++;
    }
}
foreach ($invalidStaleLockCases as $case) {
    try {
        AeatQueueOperationalAlerts::staleLockSeconds($case['raw']);
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ' accepted' . PHP_EOL);
        $failed++;
    } catch (\InvalidArgumentException) {
        echo '[PASS] UC054 ' . $case['name'] . PHP_EOL;
    }
}
foreach ($thresholdCases as $case) {
    try {
        $actual = AeatQueueOperationalAlerts::positiveThreshold($case['raw'], $case['default']);
        if ($actual !== $case['expected']) {
            throw new \RuntimeException('Invalid threshold result');
        }
        echo '[PASS] UC054 ' . $case['name'] . PHP_EOL;
    } catch (\Throwable $error) {
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ': ' . $error->getMessage() . PHP_EOL);
        $failed++;
    }
}
foreach ($invalidThresholds as $case) {
    try {
        AeatQueueOperationalAlerts::positiveThreshold($case['raw'], 1);
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ' accepted' . PHP_EOL);
        $failed++;
    } catch (InvalidArgumentException) {
        echo '[PASS] UC054 ' . $case['name'] . ' rejected' . PHP_EOL;
    }
}
foreach ($cases as $case) {
    $actual = $policy->evaluate($case['metrics'], $case['dead'], $case['due'], $case['max_attempts'] ?? 3);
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
$withoutHead = $healthy;
unset($withoutHead['head']);
$withoutFlowControl = $healthy;
unset($withoutFlowControl['flow_control_hold']);
$invalidHead = array_replace($reviewHead, ['status' => 'SENT']);
$invalidAttempt = array_replace($reviewHead, ['attempts' => -1]);
$invalidLockedAt = array_replace($reviewHead, ['locked_at' => 123]);
$missingId = $reviewHead;
unset($missingId['queue_id']);

$invalid = [
    ['name' => 'partial_resolution_projection', 'metrics' => $healthy + ['resolved_terminal' => 0], 'dead' => 1, 'due' => 100],
    ['name' => 'partial_unresolved_projection', 'metrics' => $healthy + ['unresolved_dead_letter' => 0], 'dead' => 1, 'due' => 100],
    ['name' => 'negative_resolution_counter', 'metrics' => $healthy + ['resolved_terminal' => -1, 'unresolved_dead_letter' => 1], 'dead' => 1, 'due' => 100],
    ['name' => 'boolean_resolution_counter', 'metrics' => $healthy + ['resolved_terminal' => false, 'unresolved_dead_letter' => 0], 'dead' => 1, 'due' => 100],
    ['name' => 'overflow_resolution_counter', 'metrics' => $healthy + ['resolved_terminal' => (string) PHP_INT_MAX . '0', 'unresolved_dead_letter' => 0], 'dead' => 1, 'due' => 100],
    ['name' => 'more_resolved_than_history', 'metrics' => $healthy + ['resolved_terminal' => 1, 'unresolved_dead_letter' => 0], 'dead' => 1, 'due' => 100],
    ['name' => 'resolution_sum_mismatch', 'metrics' => array_replace_recursive($healthy, [
        'counts' => ['DEAD_LETTER' => 2], 'resolved_terminal' => 1, 'unresolved_dead_letter' => 0,
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'counts_not_array', 'metrics' => array_replace($healthy, ['counts' => 'invalid']), 'dead' => 1, 'due' => 100],
    ['name' => 'invalid_due_threshold', 'metrics' => $healthy, 'dead' => 1, 'due' => 0],
    ['name' => 'invalid_zero_attempt_budget', 'metrics' => $healthy, 'dead' => 1, 'due' => 100, 'max_attempts' => 0],
    ['name' => 'invalid_negative_attempt_budget', 'metrics' => $healthy, 'dead' => 1, 'due' => 100, 'max_attempts' => -1],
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
    ['name' => 'missing_head', 'metrics' => $withoutHead, 'dead' => 1, 'due' => 100],
    ['name' => 'head_not_array', 'metrics' => array_replace($healthy, [
        'head' => 'invalid',
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'sent_cannot_be_queue_head', 'metrics' => array_replace($healthy, [
        'head' => $invalidHead,
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'negative_head_attempts', 'metrics' => array_replace($healthy, [
        'head' => $invalidAttempt,
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'invalid_head_locked_at', 'metrics' => array_replace($healthy, [
        'head' => $invalidLockedAt,
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'head_missing_queue_id', 'metrics' => array_replace($healthy, [
        'head' => $missingId,
    ]), 'dead' => 1, 'due' => 100],
    ['name' => 'missing_flow_control', 'metrics' => $withoutFlowControl, 'dead' => 1, 'due' => 100],
    ['name' => 'flow_control_not_boolean', 'metrics' => array_replace($healthy, [
        'flow_control_hold' => '0',
    ]), 'dead' => 1, 'due' => 100],
];
foreach ($invalid as $case) {
    try {
        $policy->evaluate($case['metrics'], $case['dead'], $case['due'], $case['max_attempts'] ?? 3);
        fwrite(STDERR, '[FAIL] UC054 ' . $case['name'] . ' accepted' . PHP_EOL);
        $failed++;
    } catch (InvalidArgumentException) {
        echo '[PASS] UC054 ' . $case['name'] . ' rejected' . PHP_EOL;
    }
}

// Pause is not a global alert mute. Legacy/active behavior stays unchanged.
$paused = array_replace_recursive($healthy, [
    'counts' => ['PENDING' => 1000],
    'due' => 1000,
    'previously_attempted_pending' => 0,
    'unreconciled_attempts' => 0,
]);
$pauseCases = [
    ['ordinary_backlog_paused', $paused, false, []],
    ['ordinary_backlog_resumed', $paused, true, ['DUE_QUEUE_THRESHOLD']],
    ['previous_attempt_below_threshold', array_replace($paused, [
        'due' => 0, 'previously_attempted_pending' => 1,
    ]), false, ['AEAT_PREVIOUS_ATTEMPT_PENDING']],
    ['open_attempt', array_replace($paused, ['unreconciled_attempts' => '1']),
        false, ['AEAT_ATTEMPT_RECONCILIATION_REQUIRED']],
    ['processing_while_paused', array_replace($paused, ['head' => $processingHead]),
        false, ['AEAT_PROCESSING_DURING_PAUSE']],
    ['all_real_holds', array_replace_recursive($paused, [
        'counts' => ['REVIEW' => 1, 'DEAD_LETTER' => 1, 'RETRY' => 1],
        'head' => array_replace($reviewHead, ['status' => 'RETRY', 'attempts' => 3]),
        'unreconciled_attempts' => 1, 'stale_locks' => 1, 'flow_control_hold' => true,
    ]), false, ['DEAD_LETTER_THRESHOLD', 'AEAT_REVIEW_REQUIRED', 'AEAT_HEAD_ATTEMPTS_EXHAUSTED',
        'AEAT_PREVIOUS_ATTEMPT_PENDING', 'AEAT_ATTEMPT_RECONCILIATION_REQUIRED',
        'STALE_WORKER_LOCK', 'AEAT_FLOW_CONTROL_HOLD']],
];
foreach ($pauseCases as [$name, $metrics, $enabled, $expected]) {
    if ($policy->evaluate($metrics, 1, 100, 3, $enabled) !== $expected) {
        fwrite(STDERR, '[FAIL] UC054 pause ' . $name . PHP_EOL);
        $failed++;
    } else {
        echo '[PASS] UC054 pause ' . $name . PHP_EOL;
    }
}
foreach ([$healthy, array_replace($paused, ['unreconciled_attempts' => false]),
    array_replace($paused, ['previously_attempted_pending' => -1])] as $badPaused) {
    try {
        $policy->evaluate($badPaused, 1, 100, 3, false);
        fwrite(STDERR, '[FAIL] UC054 invalid paused snapshot accepted' . PHP_EOL);
        $failed++;
    } catch (InvalidArgumentException) {
        echo '[PASS] UC054 invalid paused snapshot rejected' . PHP_EOL;
    }
}

exit($failed === 0 ? 0 : 1);
