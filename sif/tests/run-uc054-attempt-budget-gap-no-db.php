<?php

declare(strict_types=1);

// Regression for the former attempt-budget gap. Read-only; no DB, SOAP, HTTP.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\AeatQueueOperationalAlerts;

$policy = new AeatQueueOperationalAlerts();
$healthy = [
    'counts' => ['PENDING' => 0, 'PROCESSING' => 0, 'RETRY' => 0,
        'REVIEW' => 0, 'SENT' => 0, 'DEAD_LETTER' => 0],
    'due' => 1,
    'stale_locks' => 0,
    'head' => null,
    'flow_control_hold' => false,
];
$cases = [
    ['PENDING', 3, 3, ['AEAT_HEAD_ATTEMPTS_EXHAUSTED']],
    ['RETRY', 3, 3, ['AEAT_HEAD_ATTEMPTS_EXHAUSTED']],
    ['PENDING', 2, 3, []],
    ['RETRY', 2, 3, []],
    ['PENDING', 1, 1, ['AEAT_HEAD_ATTEMPTS_EXHAUSTED']],
    ['RETRY', 4, 4, ['AEAT_HEAD_ATTEMPTS_EXHAUSTED']],
    ['RETRY', 3, 4, []],
    ['REVIEW', 3, 3, ['AEAT_REVIEW_REQUIRED']],
    ['PROCESSING', 3, 3, []],
];
$failed = 0;
foreach ($cases as [$status, $attempts, $maxAttempts, $expected]) {
    $metrics = $healthy;
    $metrics['counts'][$status] = 1;
    $metrics['head'] = ['queue_id' => 42, 'status' => $status, 'attempts' => $attempts,
        'next_retry_at' => null, 'locked_at' => null];
    try {
        $actual = $policy->evaluate($metrics, 1, 100, $maxAttempts);
        if ($actual !== $expected) {
            throw new \RuntimeException('expected ' . json_encode($expected) . ', got ' . json_encode($actual));
        }
        echo '[PASS] UC054 attempt budget: ' . $status . ' ' . $attempts . '/' . $maxAttempts . PHP_EOL;
    } catch (\Throwable $error) {
        $failed++;
        fwrite(STDERR, '[FAIL] UC054 attempt budget: ' . $status . ' ' . $error->getMessage() . PHP_EOL);
    }
}
exit($failed === 0 ? 0 : 1);
