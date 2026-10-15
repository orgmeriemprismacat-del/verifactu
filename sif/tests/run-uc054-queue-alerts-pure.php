<?php

// Offline UC-054 regression: no database, certificate, SOAP or environment access.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\AeatQueueOperationalAlerts;

$policy = new AeatQueueOperationalAlerts();
$healthy = ['counts' => ['DEAD_LETTER' => 0, 'REVIEW' => 0], 'due' => 0, 'stale_locks' => 0];
$cases = [
    ['healthy' => $healthy, 'expected' => []],
    ['healthy' => ['counts' => ['DEAD_LETTER' => 0, 'REVIEW' => 1], 'due' => 0, 'stale_locks' => 0],
        'expected' => ['AEAT_REVIEW_REQUIRED']],
    ['healthy' => ['counts' => ['DEAD_LETTER' => 1, 'REVIEW' => 1], 'due' => 100, 'stale_locks' => 1],
        'expected' => ['DEAD_LETTER_THRESHOLD', 'AEAT_REVIEW_REQUIRED', 'DUE_QUEUE_THRESHOLD', 'STALE_WORKER_LOCK']],
    ['healthy' => ['counts' => ['DEAD_LETTER' => 2, 'REVIEW' => 0], 'due' => 99, 'stale_locks' => 0],
        'expected' => []],
];
$failed = 0;
foreach ($cases as $index => $case) {
    $actual = $policy->evaluate($case['healthy'], $index === 3 ? 3 : 1, 100);
    if ($actual !== $case['expected']) {
        fwrite(STDERR, '[FAIL] UC054 queue alerts case ' . ($index + 1) . PHP_EOL);
        $failed++;
    } else {
        echo '[PASS] UC054 queue alerts case ' . ($index + 1) . PHP_EOL;
    }
}
try {
    $policy->evaluate($healthy, 0);
    fwrite(STDERR, "[FAIL] UC054 invalid threshold accepted\n");
    $failed++;
} catch (InvalidArgumentException) {
    echo "[PASS] UC054 invalid threshold rejected\n";
}
exit($failed === 0 ? 0 : 1);
