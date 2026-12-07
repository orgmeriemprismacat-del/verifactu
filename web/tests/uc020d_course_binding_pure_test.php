<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

$n = 0;
$assert = static function (bool $ok, string $label) use (&$n): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$n;
};
$check = static function (array $promotion, mixed $price, mixed $hours, mixed $status,
    string $expectedHours, string $expectedStatus, mixed $courseId, string $expectedId): void {
    CourseRegistrationPromotionGuard::assertCourseBindingFields(
        $promotion, $price, $hours, $status,
        $expectedHours, $expectedStatus, $courseId, $expectedId
    );
};
$original = ['base_price_id' => 7];
foreach ([
    'numeric mysqli strings' => [$original, '7', '30', '1', '30', '1', '2026CURS10', '2026CURS10'],
    'native mysqli ints' => [$original, 7, 30, 1, '30', '1', '2026CURS10', '2026CURS10'],
    'historical nullable fields' => [$original, 7, null, null, '', '', '2026CURS10', '2026CURS10'],
    'unchanged T status' => [$original, 7, 30, 'T', '30', 'T', '2026CURS10', '2026CURS10'],
    'zero hours unchanged' => [$original, 7, '0', '1', '0', '1', '2026CURS10', '2026CURS10'],
] as $label => $values) {
    $check(...$values);
    $assert(true, $label);
}
foreach ([
    'missing price proof' => [[], 7, '30', '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_PROOF_REQUIRED'],
    'string price proof' => [['base_price_id'=>'7'], 7, '30', '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_PROOF_REQUIRED'],
    'zero price proof' => [['base_price_id'=>0], 7, '30', '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_PROOF_REQUIRED'],
    'changed ID_PREU' => [$original, 8, '30', '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'changed HORES' => [$original, 7, '40', '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'changed ESTAT' => [$original, 7, '30', '0', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'invalid price array' => [$original, [], '30', '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'invalid hours array' => [$original, 7, [], '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'invalid status object' => [$original, 7, '30', new stdClass(), '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'noncanonical price ID' => [$original, '07', '30', '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'deleted course values' => [$original, null, '30', '1', '30', '1', '2026CURS10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'replaced academic row' => [$original, 7, '30', '1', '30', '1', 'REPLACED', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'case alias row replacement' => [$original, 7, '30', '1', '30', '1', '2026curs10', '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'missing expected course identity' => [$original, 7, '30', '1', '30', '1', '2026CURS10', '', 'COURSE_PROMOTION_COURSE_PROOF_REQUIRED'],
    'malformed locked course ID' => [$original, 7, '30', '1', '30', '1', [], '2026CURS10', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
] as $label => $values) {
    $expected = array_pop($values);
    try {
        $check(...$values);
        throw new LogicException('Invalid binding accepted: ' . $label);
    } catch (RuntimeException $error) {
        if ($error instanceof LogicException) throw $error;
        $assert($error->getMessage() === $expected, $label);
    }
}
echo "UC020dCourseBinding: {$n} PASS\n";
