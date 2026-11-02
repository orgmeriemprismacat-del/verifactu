<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';

$count = 0;
$assert = static function (bool $ok, string $label) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    $count++;
};
$claims = static fn(array $post): array => CourseRegistrationPriceGuard::promotionClaims($post);
$assert($claims([]) === ['', ''], 'missing fields are empty');
$assert($claims(['promocioAplicada' => ' CODE_1 ']) === ['CODE_1', ''], 'trim personal code');
$assert($claims(['promocioATrobadaplicada' => ' TROB-2 ']) === ['', 'TROB-2'],
    'trim meeting code');
$assert($claims(['promocioAplicada' => 'A', 'promocioATrobadaplicada' => 'B']) === ['A', 'B'],
    'both passed to downstream combination guard');
$assert($claims(['promocioAplicada' => ' ']) === ['', ''], 'whitespace is empty');
$assert($claims(['promocioAplicada' => null]) === ['', ''], 'null optional input is absent');
foreach ([
    'personal array' => ['promocioAplicada' => ['CODE']],
    'meeting array' => ['promocioATrobadaplicada' => ['TROB']],
    'numeric literal' => ['promocioAplicada' => 123],
    'boolean literal' => ['promocioAplicada' => true],
    'object value' => ['promocioATrobadaplicada' => new stdClass()],
] as $label => $post) {
    try {
        $claims($post);
        throw new LogicException('Unsafe coupon coercion accepted: ' . $label);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $assert($e->getMessage() === 'COURSE_PROMOTION_INPUT_INVALID', $label);
    }
}
echo "UC020dPromotionInput: {$count} PASS\n";
