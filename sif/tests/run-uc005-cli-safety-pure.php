<?php

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RectificationCliExecutionPolicy;

$policy = new RectificationCliExecutionPolicy();
$valid = [
    'type' => 'R4',
    'mode' => 'DIFERENCIES',
    'reason' => 'ERROR_IMPORT',
    'amount' => '-20.00',
    'reference' => 'UC005-DEV-ONLY-01',
];

$cases = [
    ['local preview with explicit type', 'development', $valid, false, false, null],
    ['local opt-in issue', 'test', $valid, true, true, null],
    ['issue without opt-in', 'development', $valid, true, false, 403],
    ['production issue even with opt-in', 'production', $valid, true, true, 403],
    ['production alias PROD', 'prod', $valid, true, true, 403],
    ['preproduction issue', 'preproduction', $valid, true, true, 403],
    ['preview disabled in PRE', 'pre', $valid, false, false, 403],
    ['missing explicit type', 'development', array_diff_key($valid, ['type' => 1]), true, true, 422],
    ['R2 excluded', 'development', array_replace($valid, ['type' => 'R2']), true, true, 422],
    ['R5 excluded', 'development', array_replace($valid, ['type' => 'R5']), true, true, 422],
    ['no unique reference', 'development', array_diff_key($valid, ['reference' => 1]), true, true, 422],
    ['negative substitution final', 'development', array_replace($valid, ['mode' => 'SUBSTITUCIO']), true, true, 422],
    ['zero substitution final', 'development', array_replace($valid, ['mode' => 'SUBSTITUCIO', 'amount' => '0.00']), true, true, 422],
    ['positive substitution final', 'development', array_replace($valid, ['mode' => 'SUBSTITUCIO', 'amount' => '80.00']), true, true, null],
    ['unapproved direct AEAT tree', 'development', array_replace($valid, ['aeat_fields' => []]), true, true, 422],
];

$passed = 0;
$failed = 0;
foreach ($cases as [$label, $env, $input, $issue, $optIn, $expectedError]) {
    try {
        $policy->assertAllowed($env, $input, $issue, $optIn);
        if ($expectedError !== null) {
            throw new RuntimeException("Expected HTTP {$expectedError} rejection");
        }
        echo "[PASS] {$label}\n";
        ++$passed;
    } catch (Throwable $e) {
        if ($expectedError !== null &&
            $e instanceof SifException &&
            $e->getCode() === $expectedError
        ) {
            echo "[PASS] {$label} (rejected as expected)\n";
            ++$passed;
        } else {
            echo "[FAIL] {$label}: {$e->getMessage()}\n";
            ++$failed;
        }
    }
}

foreach (['preview', 'process'] as $name) {
    $file = dirname(__DIR__) . '/scripts/' . $name . '-manual-rectification.php';
    $body = file_get_contents($file);
    $ok = is_string($body)
        && str_contains($body, 'RectificationCliExecutionPolicy')
        && str_contains($body, 'SIF_UNCLASSIFIED_RECTIFICATION_CLI_ENABLED')
        && strpos($body, 'assertAllowed(') < strpos($body, 'ConnectionFactory::make(');
    if ($ok) {
        echo "[PASS] {$name} script enforces policy before connecting to SIF\n";
        ++$passed;
    } else {
        echo "[FAIL] {$name} script is missing pre-connection safety gate\n";
        ++$failed;
    }
}

echo "UC-005 legacy CLI safety: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
