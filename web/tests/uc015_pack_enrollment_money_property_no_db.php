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
    // Independent small-integer oracle: sort by the exact fractional
    // remainder, then by the original ordinal. These fixture products fit
    // within 64 bits, unlike the maximum-value runtime path.
    $expectedByLine = [];
    $rank = array_keys($bases);
    $remaining = $target;
    foreach ($bases as $i => $base) {
        $expectedByLine[$i] = $sum === 0 ? 0 : intdiv($target * $base, $sum);
        $remaining -= $expectedByLine[$i];
    }
    usort($rank, static fn (int $a, int $b): int =>
        ($sum === 0 ? 0 : (($target * $bases[$b]) % $sum <=> ($target * $bases[$a]) % $sum))
        ?: ($a <=> $b)
    );
    for ($i = 0; $i < $remaining; ++$i) {
        ++$expectedByLine[$rank[$i]];
    }
    $paid = 0;
    $discount = 0;
    foreach ($out['lines'] as $i => $line) {
        $expected = $expectedByLine[$i];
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
