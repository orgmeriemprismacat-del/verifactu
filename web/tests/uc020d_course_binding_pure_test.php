<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/CourseRegistrationPromotionGuard.php';

$n = 0;
$assert = static function (bool $ok, string $label) use (&$n): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$n;
};
$check = static function (
    array $promotion, mixed $lockedPrice, mixed $lockedHours, mixed $lockedStatus,
    string $expectedHours, string $expectedStatus
): void {
    CourseRegistrationPromotionGuard::assertCourseBindingFields(
        $promotion, $lockedPrice, $lockedHours, $lockedStatus,
        $expectedHours, $expectedStatus
    );
};
$original = ['base_price_id' => 7];
foreach ([
    'numeric mysqli strings' => [$original, '7', '30', '1', '30', '1'],
    'native mysqli ints' => [$original, 7, 30, 1, '30', '1'],
    'historical nullable fields' => [$original, 7, null, null, '', ''],
    'unchanged T status' => [$original, 7, 30, 'T', '30', 'T'],
    'zero hours unchanged' => [$original, 7, '0', '1', '0', '1'],
] as $label => $values) {
    $check(...$values);
    $assert(true, $label);
}
foreach ([
    'missing price proof' => [[], 7, '30', '1', '30', '1', 'COURSE_PROMOTION_COURSE_PROOF_REQUIRED'],
    'string price proof' => [['base_price_id'=>'7'], 7, '30', '1', '30', '1', 'COURSE_PROMOTION_COURSE_PROOF_REQUIRED'],
    'zero price proof' => [['base_price_id'=>0], 7, '30', '1', '30', '1', 'COURSE_PROMOTION_COURSE_PROOF_REQUIRED'],
    'changed ID_PREU' => [$original, 8, '30', '1', '30', '1', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'changed HORES' => [$original, 7, '40', '1', '30', '1', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'changed ESTAT' => [$original, 7, '30', '0', '30', '1', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'invalid ID array' => [$original, [], '30', '1', '30', '1', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'invalid HORES array' => [$original, 7, [], '1', '30', '1', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'invalid ESTAT object' => [$original, 7, '30', new stdClass(), '30', '1', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'noncanonical ID' => [$original, '07', '30', '1', '30', '1', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
    'deleted course values' => [$original, null, '30', '1', '30', '1', 'COURSE_PROMOTION_COURSE_CHANGED_RECONFIRM'],
] as $label => $values) {
    $message = array_pop($values);
    try {
        $check(...$values);
        throw new LogicException('Invalid course binding accepted: ' . $label);
    } catch (RuntimeException $error) {
        if ($error instanceof LogicException) throw $error;
        $assert($error->getMessage() === $message, $label);
    }
}
echo "UC020dCourseBinding: {$n} PASS\n";
