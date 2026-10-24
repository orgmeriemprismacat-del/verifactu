<?php
declare(strict_types=1);
require_once __DIR__ . '/../Uc130FiscalCoverageScope.php';

$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    ++$checks;
    if (!$condition) throw new RuntimeException('FAIL ' . $message);
};
$reject = static function (callable $fn, string $expected, int $http) use ($check): void {
    try {
        $fn();
        $check(false, 'expected rejection ' . $expected);
    } catch (RuntimeException|InvalidArgumentException $e) {
        $check($e->getMessage() === $expected && $e->getCode() === $http,
            'rejected ' . $expected);
    }
};

// A removed student with an old receipt must remain in coverage.
$ids = Uc130FiscalCoverageScope::build([7, 3], [3, 8], [2, 7], true);
$check($ids === [2, 3, 7, 8], 'union includes proposed and removed');
$check(Uc130FiscalCoverageScope::build([], [10], [], true) === [10], 'new group of one');
$check(Uc130FiscalCoverageScope::build([9], [], [9, 9], true) === [9], 'historic repetitions deduplicated');
$check(Uc130FiscalCoverageScope::build([2147483647], [], [], true) === [2147483647], 'max valid ID');
$reject(fn() => Uc130FiscalCoverageScope::build([1], [], [], false),
    'UC130_COVERAGE_HISTORY_INCOMPLETE', 503);
$reject(fn() => Uc130FiscalCoverageScope::build([], [], [], true),
    'UC130_COVERAGE_SCOPE_INVALID', 422);
$reject(fn() => Uc130FiscalCoverageScope::build([1, '2'], [], [], true),
    'UC130_COVERAGE_ID_INVALID', 422);
$reject(fn() => Uc130FiscalCoverageScope::build([0], [], [], true),
    'UC130_COVERAGE_ID_INVALID', 422);
$reject(fn() => Uc130FiscalCoverageScope::build([2147483648], [], [], true),
    'UC130_COVERAGE_ID_INVALID', 422);
$reject(fn() => Uc130FiscalCoverageScope::build([1=>9], [], [], true),
    'UC130_COVERAGE_SCOPE_INVALID', 422);
$reject(fn() => Uc130FiscalCoverageScope::build([1], [1], array_fill(0, 5001, 2), true),
    'UC130_COVERAGE_SCOPE_INVALID', 422);
$reject(fn() => Uc130FiscalCoverageScope::build(range(1, 5000), [5001], [], true),
    'UC130_COVERAGE_SCOPE_INVALID', 422);
echo "UC130 fiscal coverage scope: {$checks} PASS, 0 FAIL (pure PHP)\n";
