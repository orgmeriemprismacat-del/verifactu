<?php
declare(strict_types=1);

// Offline regression for the pure UC-091 member mismatch classifier.
// No MySQL, SMTP, PAY, fiscal records or session are accessed.
require_once __DIR__ . '/../app/inc/Uc091GroupTierQuoteJournal.php';

$method = new ReflectionMethod(Uc091GroupTierQuoteJournal::class, 'memberMismatchReason');
$base = [
    29, 'TEST1', '2027', '05', 'G', '0', '12.00',
    ['course_code' => 'TEST1', 'year' => 2027, 'month' => '05'],
    ['participant' => ['TOTAL' => '12.00']],
    [],
];

$cases = [
    'valid' => [null, []],
    'bad ID' => ['ID_INVALID', [0 => '29x']],
    'course' => ['COURSE_MISMATCH', [1 => 'OTHER']],
    'year' => ['YEAR_MISMATCH', [2 => '2028']],
    'edition' => ['EDITION_MISMATCH', [3 => '06']],
    'type' => ['TYPE_MISMATCH', [4 => 'I']],
    'status' => ['STATUS_MISMATCH', [5 => '2']],
    'amount' => ['AMOUNT_MISMATCH', [6 => '13.00']],
    'duplicate ID' => ['DUPLICATE_ID', [9 => [29 => true]]],
    'limit' => ['MEMBER_LIMIT', [9 => array_fill_keys(range(1000, 1499), true)]],
];

foreach ($cases as $label => [$expected, $overrides]) {
    $args = $base;
    foreach ($overrides as $position => $value) {
        $args[$position] = $value;
    }
    $actual = $method->invokeArgs(null, $args);
    if ($actual !== $expected) {
        fwrite(STDERR, "$label: expected " . var_export($expected, true)
            . ", got " . var_export($actual, true) . "\n");
        exit(1);
    }
}
echo "UC091 member mismatch: " . count($cases) . " cases PASS\n";
