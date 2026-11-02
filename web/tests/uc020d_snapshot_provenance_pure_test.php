<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

$count = 0;
$assert = static function (bool $ok, string $name) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    $count++;
};
$base = ['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => 9000];
$check = static fn(array $promotion, int $id, int $idpag, string $gross, string $net): array =>
    CourseRegistrationPromotionGuard::validatedSnapshotAmounts($promotion, $id, $idpag, $gross, $net);

$assert($check($base, 1, 101, '100.00', '90.00') === [10000, 9000],
    'verified unique discount');
$assert($check($base, 1, 101, '100', '90.0') === [10000, 9000],
    'equivalent canonical monetary representation');
$meeting = $base;
$meeting['kind'] = 'MEETING';
$assert($check($meeting, 9, 202, '100.00', '90.00') === [10000, 9000],
    'reusable meeting must preserve frozen original tariff');

foreach ([
    'wrong original base' => [$base, 1, 101, '110.00', '90.00'],
    'wrong discounted net' => [$base, 1, 101, '100.00', '89.99'],
    'same base and net' => [$base, 1, 101, '100.00', '100.00'],
    'net exceeds base' => [$base, 1, 101, '100.00', '110.00'],
    'missing ID' => [$base, 0, 101, '100.00', '90.00'],
    'negative enrollment ID' => [$base, -1, 101, '100.00', '90.00'],
    'missing IDPAG' => [$base, 1, 0, '100.00', '90.00'],
    'negative IDPAG' => [$base, 1, -1, '100.00', '90.00'],
    'missing proof field' => [['kind'=>'UNIQUE', 'net_cents'=>9000], 1, 101, '100.00', '90.00'],
    'missing net proof' => [['kind'=>'UNIQUE', 'base_price_cents'=>10000], 1, 101, '100.00', '90.00'],
    'client type coercion on base cents' => [['kind'=>'UNIQUE', 'base_price_cents'=>'10000', 'net_cents'=>9000], 1, 101, '100.00', '90.00'],
    'client type coercion on net cents' => [['kind'=>'UNIQUE', 'base_price_cents'=>10000, 'net_cents'=>'9000'], 1, 101, '100.00', '90.00'],
    'unknown promotion kind' => [['kind'=>'OTHER', 'base_price_cents'=>10000, 'net_cents'=>9000], 1, 101, '100.00', '90.00'],
    'subcent gross' => [$base, 1, 101, '100.001', '90.00'],
    'malformed net' => [$base, 1, 101, '100.00', '90e0'],
] as $name => [$promotion, $id, $idpag, $gross, $net]) {
    try {
        $check($promotion, $id, $idpag, $gross, $net);
        throw new LogicException('Accepted incoherent snapshot: ' . $name);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $assert(in_array($e->getMessage(), [
            'COURSE_PRICING_SNAPSHOT_INVALID', 'COURSE_PRICE_INVALID_MONEY'
        ], true), $name);
    }
}
echo "UC020dSnapshotProvenance: {$count} PASS\n";
