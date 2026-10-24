<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordLegacyCliWriteGate;

$cases = [
    ['test isolated with explicit opt-in', 'test', '1', true],
    ['local even opted-in', 'local', '1', false],
    ['development even opted-in', 'development', '1', false],
    ['preproduction even opted-in', 'preproduction', '1', false],
    ['production even opted-in', 'production', '1', false],
    ['test without opt-in', 'test', false, false],
    ['test with zero', 'test', '0', false],
    ['test with yes', 'test', 'yes', false],
    ['test with true', 'test', 'true', false],
    ['test with extra spaces', 'test', ' 1 ', false],
    ['missing env', '', '1', false],
];

$pass = 0;
$fail = 0;
$guard = new FiscalRecordLegacyCliWriteGate();
foreach ($cases as [$name, $env, $optIn, $allow]) {
    $accepted = false;
    try {
        $guard->assertAllowed($env, $optIn);
        $accepted = true;
    } catch (SifException $e) {
        if ($e->getCode() !== 403) {
            throw $e;
        }
    }
    if ($accepted === $allow) {
        echo "[PASS] {$name}\n";
        ++$pass;
    } else {
        echo "[FAIL] {$name}\n";
        ++$fail;
    }
}
echo "UC-074 legacy CLI: {$pass} PASS / {$fail} FAIL\n";
exit($fail === 0 && $pass === count($cases) ? 0 : 1);
