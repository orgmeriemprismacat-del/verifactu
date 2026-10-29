<?php

declare(strict_types=1);

require __DIR__ . '/../src/Service/UsocFundedCourseAmounts.php';

use Prisma\Sif\Service\UsocFundedCourseAmounts;

$passed = 0;
$expect = static function (bool $value, string $message) use (&$passed): void {
    if (!$value) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
};

$split = UsocFundedCourseAmounts::split('100.00', '20.00');
$expect($split['base_amount'] === '100.00', 'base');
$expect($split['discount_amount'] === '20.00', 'discount');
$expect($split['contract_amount'] === '80.00', 'net contractual');
$expect($split['student_amount'] === '10.00', 'student');
$expect($split['entity_amount'] === '70.00', 'entity');

foreach ([['100.00', '0.00', '10.00'], ['100.00', '91.00', '10.00'], ['100.00', '20.00', '11.00'], ['1e2', '20.00', '10.00'], ['100.001', '20.00', '10.00'], ['100.00', '-1.00', '10.00']] as $case) {
    try {
        UsocFundedCourseAmounts::split(...$case);
        throw new RuntimeException('FAIL: invalid values accepted');
    } catch (InvalidArgumentException $e) {
        $passed++;
    }
}
$big = UsocFundedCourseAmounts::split('12345678.91', '123.45');
$expect($big['entity_amount'] === '12345545.46', 'exact large cents');
echo "PASS: {$passed} assertions\n";
