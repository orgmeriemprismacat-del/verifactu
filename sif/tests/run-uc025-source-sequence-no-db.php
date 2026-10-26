<?php

declare(strict_types=1);

// Single method regression on exact source code; does not open a DB.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TpvReconciliationService;

$service = (new ReflectionClass(TpvReconciliationService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(TpvReconciliationService::class, 'assertSourceLineSequence');
$passed = 0;
$verify = static function (array $rows, bool $ok) use (&$passed, $service, $method): void {
    try {
        $method->invoke($service, $rows);
        if (!$ok) throw new RuntimeException('[FAIL] invalid sequence accepted');
    } catch (SifException $error) {
        if ($ok || $error->getCode() !== 422) throw $error;
    }
    ++$passed;
    echo "[PASS] TPV source sequence boundary\n";
};
foreach ([[], [['source_line'=>1]], [['source_line'=>2],['source_line'=>5001]],
    [['source_line'=>1],['source_line'=>3],['source_line'=>5]]] as $ok) $verify($ok, true);
foreach ([[['source_line'=>0]], [['source_line'=>5002]], [['source_line'=>2],['source_line'=>2]],
    [['source_line'=>3],['source_line'=>2]], [['source_line'=>'2']],
    [['source_line'=>1],['source_line'=>5002]]] as $bad) $verify($bad, false);
echo "UC025 source line: {$passed} PASS / 0 FAIL (no DB)\n";
