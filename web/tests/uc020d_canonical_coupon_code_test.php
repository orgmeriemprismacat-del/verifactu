<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

$count = 0;
$assert = static function (bool $condition, string $label) use (&$count): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$count;
};
$canonical = static fn (string $request, mixed $row): string =>
    CourseRegistrationPromotionGuard::canonicalUniqueCode($request, $row);

$assert($canonical('PROMO10', 'PROMO10') === 'PROMO10', 'exact database code');
$assert($canonical('promo10', 'PROMO10') === 'PROMO10', 'ASCII case alias keeps database spelling');
$assert($canonical('PROMO10', 'promo10') === 'promo10', 'lower-case database spelling preserved');
$assert($canonical('CODE_24', 'CODE_24') === 'CODE_24', 'underscore');
$assert($canonical('CODE-24', 'CODE-24') === 'CODE-24', 'hyphen');
$assert($canonical(str_repeat('A', 25), str_repeat('A', 25)) === str_repeat('A', 25),
    '25 character boundary');

$invalid = [
    ['PROMO10', 'OTHER', 'unrelated code'],
    ['PROMO10', 'PROMO10 ', 'trailing space alias'],
    ['PROMO10', ' PROMO10', 'leading space alias'],
    ['PROMO10', "PROMO10\n", 'newline alias'],
    ['PROMO10', 'PROMO10#X', 'unapproved legacy hash format'],
    ['CODE', "CÓDE", 'accent collation alias'],
    ['CODE', '', 'empty database value'],
    ['CODE', str_repeat('B', 26), 'stored code too long'],
    [str_repeat('B', 26), 'CODE', 'request too long'],
    ['CODE', null, 'null stored code'],
    ['CODE', false, 'boolean stored code'],
    ['CODE', 123, 'integer stored code'],
    ['CODE', ['CODE'], 'array stored code'],
];
foreach ($invalid as [$request, $stored, $label]) {
    try {
        $canonical($request, $stored);
        throw new LogicException('Accepted ambiguous promotion: ' . $label);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) {
            throw $e;
        }
        $assert($e->getMessage() === 'COURSE_UNIQUE_PROMOTION_CODE_NONCANONICAL', $label);
    }
}
echo "UC020dCanonicalCode: {$count} PASS\n";
