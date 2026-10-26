<?php

declare(strict_types=1);

/**
 * Pure UC-074 policy-version boundary; no DB, flags, payment or AEAT calls.
 * Usage: php sif/tests/run-uc074-policy-version-no-db.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalCorrectionPolicyVersionGuard;

$guard = new FiscalCorrectionPolicyVersionGuard();
$cases = [
    'valid policy' => [['policy_version' => 'DEC-AEAT-CORR-2026-10-04'], 'DEC-AEAT-CORR-2026-10-04', null],
    'whitespace normalized' => [['policy_version' => ' DEC-AEAT-CORR-2026-10-04 '], ' DEC-AEAT-CORR-2026-10-04 ', null],
    'older policy denied' => [['policy_version' => 'old'], 'DEC-AEAT-CORR-2026-10-04', 409],
    'unconfigured server denied' => [['policy_version' => 'v1'], ' ', 503],
    'missing client version denied' => [[], 'v1', 409],
    'empty client version denied' => [['policy_version' => ' '], 'v1', 409],
    'non-string version denied' => [['policy_version' => ['v1']], 'v1', 409],
];

$pass = 0;
$fail = 0;
foreach ($cases as $name => [$classification, $configured, $expectedCode]) {
    try {
        $guard->assertCurrent($classification, $configured);
        if ($expectedCode !== null) {
            throw new \RuntimeException('Expected rejection HTTP ' . $expectedCode);
        }
        ++$pass;
        echo "[PASS] {$name}\n";
    } catch (\Throwable $e) {
        if ($expectedCode !== null && $e instanceof SifException && $e->getCode() === $expectedCode) {
            ++$pass;
            echo "[PASS] {$name}\n";
        } else {
            ++$fail;
            echo "[FAIL] {$name}: {$e->getMessage()}\n";
        }
    }
}

echo "UC-074 policy boundary: {$pass} PASS / {$fail} FAIL\n";
exit($pass === count($cases) && $fail === 0 ? 0 : 1);
