<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

// DEC-UC020C-2026-10-17-02: an ACUM=1 coupon is legitimate on its own.
// Composing with ANY existing discount is a different, still-blocked path.
$checks = 0;
foreach ([0 => 0, 1 => 1] as $value => $expected) {
    if (CourseRegistrationPromotionGuard::singleCodeAccumulation($value) !== $expected) {
        throw new RuntimeException('FAIL integer ACUM = ' . $value);
    }
    ++$checks;
    if (CourseRegistrationPromotionGuard::singleCodeAccumulation((string) $value) !== $expected) {
        throw new RuntimeException('FAIL MySQL string ACUM = ' . $value);
    }
    ++$checks;
}
foreach ([null, false, true, 2, '2', -1, '-1', '01', '1.0', 1.0, [], new stdClass()] as $value) {
    try {
        CourseRegistrationPromotionGuard::singleCodeAccumulation($value);
        throw new LogicException('FAIL rejected malformed ACUM value');
    } catch (RuntimeException $error) {
        if ($error instanceof LogicException) {
            throw $error;
        }
        if ($error->getMessage() !== 'COURSE_UNIQUE_PROMOTION_UNAVAILABLE') {
            throw new RuntimeException('FAIL wrong ACUM refusal');
        }
        ++$checks;
    }
}
echo "UC020dSingleCouponAccumulation: {$checks} PASS; no stacked payment or database\n";
