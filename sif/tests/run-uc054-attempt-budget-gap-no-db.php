<?php

declare(strict_types=1);

// Characterization of a known preflight/worker mismatch, NOT a green readiness test.
// No database, transport, SOAP, credentials, or mutations. Not wired into CI.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\AeatQueueOperationalAlerts;

$policy = new AeatQueueOperationalAlerts();
$metrics = [
    'counts' => ['PENDING' => 0, 'PROCESSING' => 0, 'RETRY' => 0,
        'REVIEW' => 0, 'SENT' => 0, 'DEAD_LETTER' => 0],
    'due' => 1,
    'stale_locks' => 0,
    'head' => null,
    'flow_control_hold' => false,
];

foreach (['PENDING', 'RETRY'] as $status) {
    $case = $metrics;
    $case['counts'][$status] = 1;
    $case['head'] = ['queue_id' => 42, 'status' => $status, 'attempts' => 3,
        'next_retry_at' => null, 'locked_at' => null];
    $alerts = $policy->evaluate($case, 1, 100);
    if ($alerts !== []) {
        fwrite(STDERR, '[CHANGED] The ' . $status . ' head no longer yields empty queue alerts; re-audit the worker and this test.' . PHP_EOL);
        exit(2);
    }
    echo '[KNOWN_GAP] ' . $status . ' head with attempts=3, due=1: policy alerts=[]' . PHP_EOL;
}

// Control: REVIEW still produces a blocking alert for the same snapshot shape.
$metrics['counts']['REVIEW'] = 1;
$metrics['head'] = ['queue_id' => 42, 'status' => 'REVIEW', 'attempts' => 3,
    'next_retry_at' => null, 'locked_at' => null];
if ($policy->evaluate($metrics, 1, 100) !== ['AEAT_REVIEW_REQUIRED']) {
    fwrite(STDERR, '[FAIL] REVIEW must remain blocked.' . PHP_EOL);
    exit(1);
}
echo '[PASS] REVIEW remains blocked.' . PHP_EOL;
