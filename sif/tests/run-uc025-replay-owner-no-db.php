<?php

declare(strict_types=1);

// UC-025 pure actor-isolation regression; no SQL, credentials or network.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TpvReconciliationService;

$service = (new ReflectionClass(TpvReconciliationService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(TpvReconciliationService::class, 'assertReplayOwner');
$passes = 0;
$method->invoke($service, ['STARTED_BY' => 'operator-A'], 'operator-A');
++$passes;
echo "[PASS] original actor recovers review\n";

foreach ([
    [['STARTED_BY' => 'operator-A'], 'operator-B'],
    [['STARTED_BY' => 'operator-A'], 'operator-A2'],
    [['STARTED_BY' => 'operator-A'], 'Operator-A'],
    [[], 'operator-A'],
    [['STARTED_BY' => ''], 'operator-A'],
    [['STARTED_BY' => null], 'operator-A'],
    [['STARTED_BY' => 123], 'operator-A'],
] as [$run, $actor]) {
    try {
        $method->invoke($service, $run, $actor);
        throw new RuntimeException('[FAIL] foreign or unknown replay actor accepted');
    } catch (SifException $error) {
        if ($error->getCode() !== 409) throw $error;
        ++$passes;
        echo "[PASS] foreign or unknown actor rejected\n";
    }
}
echo "UC-025 actor replay isolation: {$passes} PASS / 0 FAIL (no DB)\n";
