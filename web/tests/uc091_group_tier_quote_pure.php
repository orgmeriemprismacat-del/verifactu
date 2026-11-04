<?php
declare(strict_types=1);

// Real pure PHP regression, no database, payment, SMTP or fiscal writers.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app/inc/Uc091GroupTierQuotePolicy.php';

$tiers = [
    ['ID_PREU' => '33', 'NUM_ALUMN_MIN' => '1', 'NUM_ALUMN_MAX' => '2',
        'PREU' => '110.00', 'DATAI' => '2026-01-01', 'DATAF' => null],
    ['ID_PREU' => '33', 'NUM_ALUMN_MIN' => '3', 'NUM_ALUMN_MAX' => '4',
        'PREU' => '100.00', 'DATAI' => '2026-01-01', 'DATAF' => null],
    ['ID_PREU' => '33', 'NUM_ALUMN_MIN' => '5', 'NUM_ALUMN_MAX' => null,
        'PREU' => '90.00', 'DATAI' => '2026-01-01', 'DATAF' => null],
];
$resolve = static fn (int $n, ?array $rows = null, string $base = '120.00',
    string $date = '2026-10-24 12:00:00', string $baseFrom = '2026-01-01')
    => Uc091GroupTierQuotePolicy::resolve(33, $n, $base, $baseFrom, null, $rows ?? $tiers, $date);

$passed = 0;
$failed = [];
$test = static function (string $name, callable $body) use (&$passed, &$failed): void {
    try {
        $body();
        ++$passed;
    } catch (Throwable $error) {
        $failed[] = $name . ': ' . get_class($error) . ' ' . $error->getMessage();
    }
};
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$reject = static function (callable $operation): void {
    try {
        $operation();
    } catch (InvalidArgumentException|DomainException|TypeError $expected) {
        return;
    }
    throw new RuntimeException('Expected fail-closed pricing rejection');
};

foreach ([
    1 => ['110.00', '110.00', '10.00'],
    2 => ['220.00', '110.00', '10.00'],
    3 => ['300.00', '100.00', '20.00'],
    4 => ['400.00', '100.00', '20.00'],
    5 => ['450.00', '90.00', '30.00'],
    6 => ['540.00', '90.00', '30.00'],
] as $n => [$total, $unit, $discount]) {
    $test('approved-tier-' . $n, static function () use ($resolve, $n, $total, $unit, $discount, $check): void {
        $result = $resolve($n);
        $check($result['group_total'] === $total, 'Wrong total');
        $check($result['participant']['TOTAL'] === $unit, 'Wrong unit price');
        $check($result['participant']['DESC_IMPORT'] === $discount, 'Wrong unit discount');
        $check($result['participant']['IMPORT_BASE'] === '120.00', 'Original base lost');
        $check($result['pricing']['participant_count'] === $n, 'Missing member count');
        $pricing = $result['pricing'];
        $hash = $pricing['rule_hash'];
        unset($pricing['rule_hash']);
        ksort($pricing, SORT_STRING);
        $check(hash_equals($hash, hash('sha256', json_encode($pricing,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))), 'Rule hash drift');
    });
}
$cases = [
    'empty' => static fn () => $resolve(3, []),
    'no-applicable-count' => static fn () => $resolve(3, [$tiers[0]]),
    'ambiguous-overlap' => static fn () => $resolve(3, array_merge($tiers, [$tiers[1]])),
    'wrong-pricing-id' => static fn () => $resolve(3, [array_replace($tiers[1], ['ID_PREU' => '34'])]),
    'discount-exceeds-base' => static fn () => $resolve(3, [array_replace($tiers[1], ['PREU' => '120.01'])]),
    'discount-negative' => static fn () => $resolve(3, [array_replace($tiers[1], ['PREU' => '-1.00'])]),
    'sub-cent' => static fn () => $resolve(3, [array_replace($tiers[1], ['PREU' => '100.005'])]),
    'scientific' => static fn () => $resolve(3, [array_replace($tiers[1], ['PREU' => '1e2'])]),
    'float' => static fn () => $resolve(3, [array_replace($tiers[1], ['PREU' => 100.0])]),
    'zero' => static fn () => $resolve(3, [array_replace($tiers[1], ['PREU' => '0'])]),
    'expired' => static fn () => $resolve(3, [array_replace($tiers[1], ['DATAF' => '2026-01-01'])]),
    'future-base' => static fn () => $resolve(3, $tiers, '120.00', '2026-10-24 12:00:00', '2026-11-01'),
    'bad-calendar-date' => static fn () => $resolve(3, [array_replace($tiers[1], ['DATAI' => '2026-02-30'])]),
    'reversed-bound' => static fn () => $resolve(3, [array_replace($tiers[1], ['NUM_ALUMN_MAX' => '2'])]),
    'null-min' => static fn () => $resolve(3, [array_replace($tiers[1], ['NUM_ALUMN_MIN' => null])]),
    'base-float' => static fn () => Uc091GroupTierQuotePolicy::resolve(33,3,120.0,'2026-01-01',null,$tiers,'2026-10-24 12:00:00'),
    'base-subcent' => static fn () => $resolve(3, $tiers, '120.001'),
    'zero-participants' => static fn () => $resolve(0),
    'over-limit-participants' => static fn () => $resolve(2001),
];
foreach ($cases as $name => $operation) {
    $test('reject-' . $name, static fn () => $reject($operation));
}
$test('quote-time-may-advance-without-tariff-drift', static function () use ($resolve, $check): void {
    $earlier = $resolve(3, null, '120.00', '2026-10-24 12:00:00');
    $later = $resolve(3, null, '120.00', '2026-10-24 13:00:00');
    $check($earlier['quoted_at'] !== $later['quoted_at'], 'Quote timestamps not recorded');
    $check($earlier['pricing']['rule_hash'] === $later['pricing']['rule_hash'],
        'Unchanged tariff must keep stable rule fingerprint across time');
});
$test('quote-deterministic', static function () use ($resolve, $check): void {
    $check($resolve(3) === $resolve(3), 'Exact same quote must replay identically');
});
$test('price-changed-new-hash', static function () use ($resolve, $tiers, $check): void {
    $changed = $tiers;
    $changed[1]['PREU'] = '99.00';
    $check($resolve(3)['pricing']['rule_hash'] !== $resolve(3, $changed)['pricing']['rule_hash'],
        'Changing tariff must change fingerprint');
});
echo json_encode(['scope' => 'UC091_GROUP_TIER_QUOTE_PURE','php' => PHP_VERSION,
    'passed' => $passed,'failed' => count($failed),'failures' => $failed,
    'database' => 'NOT_EXECUTED','payment' => 'NOT_EXECUTED',
    'production_wiring' => 'NOT_IMPLEMENTED'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
