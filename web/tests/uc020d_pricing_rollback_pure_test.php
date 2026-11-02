<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationDevActivation.php';

$n = 0;
$check = static function (
    bool $enabled, mixed $unique, mixed $meeting, bool $expected, string $label
) use (&$n): void {
    $actual = CourseRegistrationDevActivation::promoBlockedByPricingRollback(
        $enabled, $unique, $meeting
    );
    if ($actual !== $expected) throw new RuntimeException('FAIL ' . $label);
    ++$n;
};
$check(false, '', '', false, 'ordinary rollback remains a separate course concern');
$check(true, 'CODE', '', false, 'valid personal preview can enter price guard');
$check(true, '', 'MEET', false, 'valid meeting preview can enter price guard');
$check(false, 'CODE', '', true, 'personal promo blocked with pricing disabled');
$check(false, '', 'MEET', true, 'meeting promo blocked with pricing disabled');
$check(false, ' CODE ', '', true, 'whitespace claim still blocked');
$check(false, [], '', true, 'array does not become an empty claim');
$check(false, null, '', true, 'null is rejected on rollback');
$check(false, '', [], true, 'meeting array is rejected on rollback');
$check(true, [], [], false, 'malformed fields separately refused before pricing');
echo "UC020dPricingRollback: {$n} PASS\n";
