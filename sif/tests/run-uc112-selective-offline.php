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
 *   php sif/tests/run-uc112-selective-offline.php --self-test-status
 *   php sif/tests/run-uc112-selective-offline.php --course-only
 *
 * --course-only runs 16 CURS/USOC/AP and shared-repository lint/test subprocesses.
 * The default runs 41 cross-channel subprocesses including bank-custody replay.
 *
 * Status is based on real process exit codes. A missing PHP executable,
 * source file or disabled process functions is NOT a PASS.
 */

/**
 * Tri-state result: 0=all executable checks PASS, 1=at least one executed
 * check FAIL, 2=only missing/non-executed checks or incomplete accounting.
 * A checkout prerequisite must never look like a PHP regression failure.
 */
/**
 * A child returning 2 signals an explicitly unavailable prerequisite. A PHP
 * fatal/parse error (usually 255), failed assertion (1) or any other code
 * is a true FAIL, never silently treated as an unavailable test.
 */
function uc112OfflineChildStatus(int $exitCode): string
{
    return match ($exitCode) {
        0 => 'PASS',
        2 => 'NOT_EXECUTED',
        default => 'FAIL',
    };
}

function uc112OfflineExitStatus(int $passed, int $failed, int $skipped, int $expected): int
{
    if ($failed > 0) {
        return 1;
    }
    if ($skipped > 0 || $expected <= 0 || $passed !== $expected) {
        return 2;
    }
    return 0;
}

// Works with the single runner file; no checkout, PDO or external service.
if (in_array('--self-test-status', $argv, true)) {
    $examples = [
        ['all passed', 41, 0, 0, 41, 0],
        ['one failed', 40, 1, 0, 41, 1],
        ['one unavailable', 40, 0, 1, 41, 2],
        ['failure and unavailable', 39, 1, 1, 41, 1],
        ['incomplete accounting', 40, 0, 0, 41, 2],
        ['no checks configured', 0, 0, 0, 0, 2],
        ['course-only all passed', 16, 0, 0, 16, 0],
        ['course-only one unavailable', 15, 0, 1, 16, 2],
    ];
    $errors = 0;
    foreach ($examples as [$label, $passed, $failed, $skipped, $total, $expected]) {
        $actual = uc112OfflineExitStatus($passed, $failed, $skipped, $total);
        if ($actual !== $expected) {
            ++$errors;
            fwrite(STDERR, '[FAIL] ' . $label . ' expected ' . $expected
                . ' got ' . $actual . PHP_EOL);
        } else {
            echo '[PASS] ' . $label . PHP_EOL;
        }
    }
    foreach ([
        ['successful child', 0, 'PASS'],
        ['explicitly unavailable child', 2, 'NOT_EXECUTED'],
        ['assertion failure', 1, 'FAIL'],
        ['PHP fatal or parse error', 255, 'FAIL'],
        ['unknown abnormal exit', -1, 'FAIL'],
    ] as [$label, $childExit, $expectedStatus]) {
        $actualStatus = uc112OfflineChildStatus($childExit);
        if ($actualStatus !== $expectedStatus) {
            ++$errors;
            fwrite(STDERR, '[FAIL] ' . $label . ' expected ' . $expectedStatus
                . ' got ' . $actualStatus . PHP_EOL);
        } else {
            echo '[PASS] ' . $label . PHP_EOL;
        }
    }
    exit($errors === 0 ? 0 : 1);
}

$repositoryRoot = dirname(__DIR__, 2);
$courseOnly = in_array('--course-only', $argv, true);
$php = PHP_BINARY;
$checks = [];

$syntaxFiles = [
    'sif/src/Service/RedsysGroupPaymentIntentService.php',
    'sif/src/Service/RedsysPackPaymentIntentService.php',
    'sif/src/Service/RedsysPaymentIntentService.php',
    'sif/src/Service/RedsysCoursePaymentIntentService.php',
    'sif/src/Service/PrismaStudentCourseCheckoutService.php',
    'sif/src/Repository/RedsysPaymentIntentRepository.php',
    'sif/src/Service/VerifiedIntentRetirementService.php',
    'sif/src/Service/CourseIntentSnapshotValidator.php',
    'sif/src/Service/CoursePaymentCommercialStager.php',
    'sif/tests/run-uc112-course-frozen-nondiscount-no-db.php',
    'sif/tests/run-uc112-course-staging-balance-no-db.php',
    'sif/tests/run-uc112-course-staging-replay-fakepdo.php',
    'sif/tests/run-uc112-specialized-bank-reuse-no-db.php',
    'sif/tests/run-uc020-redsys-intent-repository-pdo-offline.php',
    'sif/tests/run-uc112-selective-integration-scope-no-db.php',
    'sif/tests/run-uc112-generic-bank-custody-replay-no-db.php',
    'sif/tests/run-uc112-pack-bank-evidence-no-db.php',
    'sif/tests/Unit/Uc112PackIntentReuseExpiryTest.php',
];

// The CURS subset remains deterministic without the unrelated GRUP/PACK
// fixtures. Keep the default exhaustive gate unchanged, including its NO
// EXECUTAT accounting when a repository checkout is incomplete.
$courseTests = [
    'sif/tests/run-uc112-course-frozen-nondiscount-no-db.php',
    'sif/tests/run-uc112-course-staging-balance-no-db.php',
    'sif/tests/run-uc112-course-staging-replay-fakepdo.php',
    'sif/tests/run-uc112-specialized-bank-reuse-no-db.php',
    'sif/tests/run-uc020-redsys-intent-repository-pdo-offline.php',
];
if ($courseOnly) {
    $courseSources = [
        'sif/src/Service/CourseIntentSnapshotValidator.php',
        'sif/src/Service/CoursePaymentCommercialStager.php',
        'sif/src/Service/RedsysPaymentIntentService.php',
        'sif/src/Service/RedsysCoursePaymentIntentService.php',
        'sif/src/Service/PrismaStudentCourseCheckoutService.php',
        'sif/src/Repository/RedsysPaymentIntentRepository.php',
    ];
    $syntaxFiles = array_values(array_intersect($syntaxFiles, array_merge($courseSources, $courseTests)));
}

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
    'sif/tests/run-uc112-specialized-bank-reuse-no-db.php',
    'sif/tests/run-uc020-redsys-intent-repository-pdo-offline.php',
];
if ($courseOnly) {
    $tests = array_values(array_intersect($tests, $courseTests));
}
foreach ($tests as $test) {
    $checks[] = ['run ' . $test, [$test], $test];
}
foreach ($courseOnly ? [] : ['UTC', 'Europe/Madrid', 'Asia/Tokyo'] as $timezone) {
    foreach ([
        'sif/tests/run-uc112-pack-intent-reuse-probe.php',
        'sif/tests/run-uc112-group-intent-reuse-probe.php',
    ] as $test) {
        $checks[] = [$timezone . ' ' . $test,
            ['-d', 'date.timezone=' . $timezone, $test], $test];
    }
}

// A silently shortened all-green subset must never look like the promised
// executable gate. Updating a curated scope requires reviewing its contract.
$expectedProcesses = $courseOnly ? 16 : 41;
if (count($checks) !== $expectedProcesses) {
    fwrite(STDERR, sprintf(
        "[NOT EXECUTED] UC-112 %s expected %d processes; got %d. Review the test scope.\n",
        $courseOnly ? 'CURS-only' : 'all-channels', $expectedProcesses, count($checks)
    ));
    exit(2);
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

    $childResult = uc112OfflineChildStatus($status);
    if ($childResult === 'PASS') {
        ++$passed;
        echo '[PASS] ' . $label . PHP_EOL;
    } elseif ($childResult === 'NOT_EXECUTED') {
        ++$skipped;
        fwrite(STDERR, '[NOT EXECUTED] ' . $label
            . ' (child explicitly unavailable; exit=' . $status . ')' . PHP_EOL);
        if ($stdout !== '') echo $stdout;
        if ($stderr !== '') fwrite(STDERR, $stderr);
    } else {
        ++$failed;
        echo '[FAIL] ' . $label . ' (exit=' . $status . ')' . PHP_EOL;
        if ($stdout !== '') echo $stdout;
        if ($stderr !== '') fwrite(STDERR, $stderr);
    }
}

echo sprintf(
    "UC-112 %s local offline processes: %d PASS / %d FAIL / %d NOT EXECUTED; database/bank/E2E NOT TESTED\n",
    $courseOnly ? 'CURS-only (GRUP/PACK not run)' : 'all-channels',
    $passed,
    $failed,
    $skipped
);
exit(uc112OfflineExitStatus($passed, $failed, $skipped, count($checks)));
