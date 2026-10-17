<?php

declare(strict_types=1);

/**
 * Pure latest-attempt identity contract; no MySQL/HTTP/AEAT required.
 * Run: php sif/tests/run-uc009-latest-attempt-pure.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatLatestSubmissionAttemptGuard;

$uuid = 'abcdefab-cdef-4abc-8def-abcdefabcdef';
$selected = ['ID' => '0015', 'ATTEMPT_NO' => '02', 'UUID_ATTEMPT' => $uuid];
$latest = ['ID' => 15, 'ATTEMPT_NO' => 2, 'UUID_ATTEMPT' => strtoupper($uuid)];
$passed = 0;
$failed = 0;

$case = static function (string $name, bool $allowed, array $selectedRow, array $latestRow)
    use (&$passed, &$failed): void {
    try {
        AeatLatestSubmissionAttemptGuard::assertIdentity($selectedRow, $latestRow);
        if (!$allowed) {
            throw new RuntimeException('An outdated AEAT attempt was accepted');
        }
        ++$passed;
        echo "[PASS] {$name}\n";
    } catch (Throwable $error) {
        if (!$allowed && $error instanceof SifException && $error->getCode() === 409) {
            ++$passed;
            echo "[PASS] {$name} blocked (409)\n";
            return;
        }
        ++$failed;
        fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
    }
};

$case('latest row normalizes MySQL integers and UUID letter case', true, $selected, $latest);
$case('same attempt number, newer row ID must block older row', false, $selected, array_replace($latest, ['ID' => 16]));
$case('same attempt number, different UUID must block', false, $selected, array_replace($latest, [
    'UUID_ATTEMPT' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'
]));
$case('higher attempt number must block', false, $selected, array_replace($latest, ['ATTEMPT_NO' => 3]));
$case('lower attempt number is not the selected row', false, $selected, array_replace($latest, ['ATTEMPT_NO' => 1]));
$case('no selected ID', false, ['ATTEMPT_NO' => 2, 'UUID_ATTEMPT' => $uuid], $latest);
$case('no latest ID', false, $selected, ['ATTEMPT_NO' => 2, 'UUID_ATTEMPT' => $uuid]);
$case('zero attempt ID', false, $selected, array_replace($latest, ['ID' => 0]));
$case('zero attempt number', false, $selected, array_replace($latest, ['ATTEMPT_NO' => 0]));
$case('malformed nondecimal row ID', false, $selected, array_replace($latest, ['ID' => '1e1']));
$case('float attempt number is forbidden', false, $selected, array_replace($latest, ['ATTEMPT_NO' => 2.0]));
$case('missing latest UUID', false, $selected, array_replace($latest, ['UUID_ATTEMPT' => '']));

echo "UC-009 latest attempt pure: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 12 ? 0 : 1);
