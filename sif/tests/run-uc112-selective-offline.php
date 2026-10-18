<?php

declare(strict_types=1);

/**
 * UC-112: local, manually invocable PHP 8.2+ gate; NO GitHub Actions.
 *
 * Reads only the checked-out working tree. Exercises synthetic PDO and
 * source contracts; never runs migrations, calls Redsys, contacts AEAT,
 * changes flags, builds a deployable artifact or alters any database.
 *
 * Usage from repository root:
 *   php sif/tests/run-uc112-selective-offline.php
 *
 * Status is based on real process exit codes. A missing PHP executable,
 * source file or disabled process functions is NOT a PASS.
 */

$repositoryRoot = dirname(__DIR__, 2);
$php = PHP_BINARY;
$checks = [];

$syntaxFiles = [
    'sif/src/Service/RedsysGroupPaymentIntentService.php',
    'sif/src/Service/RedsysPackPaymentIntentService.php',
    'sif/src/Service/RedsysPaymentIntentService.php',
    'sif/src/Service/VerifiedIntentRetirementService.php',
    'sif/src/Service/CourseIntentSnapshotValidator.php',
    'sif/src/Service/CoursePaymentCommercialStager.php',
    'sif/tests/run-uc112-course-frozen-nondiscount-no-db.php',
    'sif/tests/run-uc112-course-staging-balance-no-db.php',
    'sif/tests/run-uc112-course-staging-replay-fakepdo.php',
    'sif/tests/run-uc112-selective-integration-scope-no-db.php',
    'sif/tests/run-uc112-generic-bank-custody-replay-no-db.php',
    'sif/tests/run-uc112-pack-bank-evidence-no-db.php',
    'sif/tests/Unit/Uc112PackIntentReuseExpiryTest.php',
];

foreach ($syntaxFiles as $file) {
    $checks[] = ['lint ' . $file, ['-l', $file], $file];
}

$tests = [
    'sif/tests/run-uc112-selective-integration-scope-no-db.php',
    'sif/tests/run-uc112-main-consolidation-contract.php',
    'sif/tests/run-uc112-grup-release-owner-no-db.php',
    'sif/tests/run-uc112-grup-retirement-locked-scope-no-db.php',
    'sif/tests/run-uc112-pack-retirement-owner-no-db.php',
    'sif/tests/run-uc112-verified-retirement-offline.php',
    'sif/tests/run-uc112-verified-shared-retirement-offline.php',
    'sif/tests/run-uc112-grup-bank-evidence-reuse-no-db.php',
    'sif/tests/run-uc112-pack-bank-evidence-no-db.php',
    'sif/tests/run-uc112-generic-bank-custody-replay-no-db.php',
    'sif/tests/run-uc112-generic-bank-identity-owner-no-db.php',
    'sif/tests/run-uc112-generic-null-expiry-owner-no-db.php',
    'sif/tests/run-uc112-course-frozen-nondiscount-no-db.php',
    'sif/tests/run-uc112-course-staging-balance-no-db.php',
    'sif/tests/run-uc112-course-staging-replay-fakepdo.php',
];
foreach ($tests as $test) {
    $checks[] = ['run ' . $test, [$test], $test];
}
foreach (['UTC', 'Europe/Madrid', 'Asia/Tokyo'] as $timezone) {
    foreach ([
        'sif/tests/run-uc112-pack-intent-reuse-probe.php',
        'sif/tests/run-uc112-group-intent-reuse-probe.php',
    ] as $test) {
        $checks[] = [$timezone . ' ' . $test,
            ['-d', 'date.timezone=' . $timezone, $test], $test];
    }
}

if (!function_exists('proc_open')) {
    fwrite(STDERR, "NOT EXECUTED: proc_open is unavailable.\n");
    exit(2);
}

$passed = 0;
$failed = 0;
$skipped = 0;
foreach ($checks as [$label, $arguments, $requiredFile]) {
    if (!is_file($repositoryRoot . DIRECTORY_SEPARATOR . $requiredFile)) {
        fwrite(STDERR, '[NOT EXECUTED] ' . $label . ' (missing checkout file)' . PHP_EOL);
        ++$skipped;
        continue;
    }

    $command = array_merge([$php], $arguments);
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, $repositoryRoot);
    if (!is_resource($process)) {
        fwrite(STDERR, '[NOT EXECUTED] ' . $label . ' (process cannot start)' . PHP_EOL);
        ++$skipped;
        continue;
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);

    if ($status === 0) {
        ++$passed;
        echo '[PASS] ' . $label . PHP_EOL;
    } else {
        ++$failed;
        echo '[FAIL] ' . $label . ' (exit=' . $status . ')' . PHP_EOL;
        if ($stdout !== '') echo $stdout;
        if ($stderr !== '') fwrite(STDERR, $stderr);
    }
}

echo sprintf(
    "UC-112 local offline processes: %d PASS / %d FAIL / %d NOT EXECUTED; database/bank/E2E NOT TESTED\n",
    $passed,
    $failed,
    $skipped
);
exit($failed === 0 && $skipped === 0 && $passed === count($checks) ? 0 : 1);
