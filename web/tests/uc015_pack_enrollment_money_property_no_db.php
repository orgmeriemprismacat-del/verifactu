<?php

declare(strict_types=1);

/** Deterministic 10,000-case property test. No DB, PHP extensions or services. */
require dirname(__DIR__) . '/app/inc/PackEnrollmentMoneyAllocator.php';

$seed = 20261018;
$next = static function (int $max) use (&$seed): int {
    $seed = ($seed * 48271) % 2147483647;
    return $seed % ($max + 1);
};
$money = static fn(int $cents): string => intdiv($cents, 100) . '.'
    . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
$iterations = 10000;
for ($case = 0; $case < $iterations; ++$case) {
    $count = 2 + $next(14);
    $bases = [];
    $values = [];
    for ($i = 0; $i < $count; ++$i) {
        $base = $next(200000);
        $bases[] = $base;
        $values[] = $money($base);
    }
    $sum = array_sum($bases);
    $target = $next($sum);
    $out = PackEnrollmentMoneyAllocator::allocate($money($target), $values);
    if ($out['pack_cents'] !== $target || $out['original_cents'] !== $sum) {
        throw new RuntimeException('HEADER_NOT_CONSERVED case=' . $case);
    }
    $expectedShares = $remainders = [];
    foreach ($bases as $base) {
        $product = $target * $base;
        $expectedShares[] = $sum ? intdiv($product, $sum) : 0;
        $remainders[] = $sum ? $product % $sum : 0;
    }
    $rank = array_keys($bases);
    usort($rank, static fn($a,$b) => ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b));
    $left = $target - array_sum($expectedShares);
    for ($i=0; $i<$left; $i++) ++$expectedShares[$rank[$i]];
    $paid = 0;
    $discount = 0;
    foreach ($out['lines'] as $i => $line) {
        $expected = $expectedShares[$i];
        $paid += $line['payable_cents'];
        $discount += $line['discount_cents'];
        if ($line['payable_cents'] !== $expected
            || $line['discount_cents'] !== $bases[$i] - $expected
            || $line['original_cents'] !== $bases[$i]) {
            throw new RuntimeException('LINE_NOT_CONSERVED case=' . $case);
        }
    }
    if ($paid !== $target || $discount !== $sum - $target) {
        throw new RuntimeException('TOTAL_NOT_CONSERVED case=' . $case);
    }
}
echo "UC015 PACK deterministic money properties: {$iterations} PASS / 0 FAIL (no DB)\n";
