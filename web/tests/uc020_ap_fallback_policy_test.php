<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';

// Offline and side-effect free: verify that only a definitive denial may
// activate Alumne PrisMa fallback. Pending/technical failures remain blocked.
$cases = [
    [2, 'COURSE_CARNET_JOVE_NOT_ELIGIBLE', true],
    [3, 'COURSE_DISCOUNT_NOT_ELIGIBLE', true],
    [2, 'COURSE_CARNET_JOVE_NOT_VERIFIED', false],
    [2, 'COURSE_CARNET_JOVE_NOT_CONFIGURED', false],
    [2, 'COURSE_DISCOUNT_OPTION_NOT_SELECTED', false],
    [1, 'COURSE_DISCOUNT_NOT_ELIGIBLE', false],
    [3, 'COURSE_DISCOUNT_HISTORY_QUERY_FAILED', false],
    [4, 'COURSE_DISCOUNT_NOT_ELIGIBLE', false],
    [5, 'COURSE_DISCOUNT_NOT_ELIGIBLE', false],
    [6, 'COURSE_DISCOUNT_NOT_ELIGIBLE', false],
    [7, 'COURSE_DISCOUNT_NOT_ELIGIBLE', false],
    [8, 'COURSE_DISCOUNT_NOT_ELIGIBLE', false],
    [15, 'COURSE_DISCOUNT_NOT_ELIGIBLE', false],
    [2, 'SOAP_TIMEOUT', false],
    [0, 'COURSE_DISCOUNT_NOT_ELIGIBLE', false],
];

foreach ($cases as $index => [$type, $reason, $expected]) {
    $actual = CourseRegistrationPriceGuard::allowsPrismaStudentFallback($type, $reason);
    if ($actual !== $expected) {
        throw new RuntimeException("UC-020 fallback policy assertion failed at case {$index}");
    }
}

echo 'UC-020 fallback policy: ' . count($cases) . " checks PASS (pure; not MySQL/E2E)\n";
