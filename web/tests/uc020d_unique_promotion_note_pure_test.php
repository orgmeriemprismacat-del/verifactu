<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';

$n = 0;
$assert = static function (bool $ok, string $label) use (&$n): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$n;
};
$format = static fn(array $promo, string $base, string $net): string =>
    CourseRegistrationPriceGuard::uniquePromotionNote($promo, $base, $net);
$promo = static fn(string $mode, int $net, ?int $pct = null): array => [
    'kind' => 'UNIQUE', 'code' => 'CODE_2026', 'mode' => $mode,
    'net_cents' => $net, 'pct' => $pct,
];
foreach ([
    'percentage 10' => [$promo('PERCENT', 9000, 10), '100.00', '90.00', 'Promoció CODE_2026 del 10%'],
    'rounded percentage 15' => [$promo('PERCENT', 8499, 15), '99.99', '84.99', 'Promoció CODE_2026 del 15%'],
    'fully discounted percent' => [$promo('PERCENT', 0, 100), '50.00', '0.00', 'Promoció CODE_2026 del 100%'],
    'amount 20 euros' => [$promo('AMOUNT', 8000), '100.00', '80.00', 'Promoció CODE_2026 de 20.00€'],
    'amount one cent' => [$promo('AMOUNT', 9999), '100.00', '99.99', 'Promoció CODE_2026 de 0.01€'],
    'fixed final price' => [$promo('FIXED', 3000), '100.00', '30.00', 'Promoció CODE_2026 amb preu final de 30.00€'],
    'fixed free final price' => [$promo('FIXED', 0), '100.00', '0.00', 'Promoció CODE_2026 amb preu final de 0.00€'],
    'server canonical code' => [array_replace($promo('AMOUNT', 8000), ['code'=>'ABC-24']),
        '100.00', '80.00', 'Promoció ABC-24 de 20.00€'],
] as $name => [$p, $base, $net, $expected]) {
    $assert($format($p, $base, $net) === $expected, $name);
}
foreach ([
    'not a personal coupon' => [array_replace($promo('AMOUNT', 8000), ['kind'=>'MEETING']), '100.00', '80.00'],
    'bad mode' => [$promo('OTHER', 8000), '100.00', '80.00'],
    'forged net' => [$promo('AMOUNT', 9000), '100.00', '80.00'],
    'net exceeds base' => [$promo('AMOUNT', 11000), '100.00', '110.00'],
    'equal base and net' => [$promo('FIXED', 10000), '100.00', '100.00'],
    'no canonical code' => [array_replace($promo('AMOUNT', 8000), ['code'=>'']), '100.00', '80.00'],
    'unsafe code' => [array_replace($promo('AMOUNT', 8000), ['code'=>'<script>']), '100.00', '80.00'],
    'legacy hash not approved' => [array_replace($promo('AMOUNT', 8000), ['code'=>'ABC#1']), '100.00', '80.00'],
    'wrong percentage' => [$promo('PERCENT', 7000, 10), '100.00', '70.00'],
    'non-integer percentage' => [array_replace($promo('PERCENT', 9000, 10), ['pct'=>'10']), '100.00', '90.00'],
    'missing amount proof' => [array_replace($promo('AMOUNT', 8000), ['net_cents'=>null]), '100.00', '80.00'],
    'numeric string net proof' => [array_replace($promo('AMOUNT', 8000), ['net_cents'=>'8000']), '100.00', '80.00'],
    'malformed base money' => [$promo('AMOUNT', 8000), '100.000', '80.00'],
] as $name => [$p, $base, $net]) {
    try {
        $format($p, $base, $net);
        throw new LogicException('Invalid note accepted: ' . $name);
    } catch (RuntimeException $error) {
        if ($error instanceof LogicException) throw $error;
        $assert(in_array($error->getMessage(), [
            'COURSE_PROMOTION_NOTE_INVALID', 'COURSE_PRICE_INVALID_MONEY'
        ], true), $name);
    }
}
echo "UC020dUniquePromotionNote: {$n} PASS\n";
