<?php

declare(strict_types=1);

/** php web/tests/uc015_pack_enrollment_money_no_db.php (offline, no side effects) */
require dirname(__DIR__) . '/app/inc/PackEnrollmentMoneyAllocator.php';

$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$passed;
};
$deny = static function (callable $fn, string $expected) use ($check): void {
    try {
        $fn();
    } catch (RuntimeException $error) {
        $check($error->getMessage() === $expected, 'denial ' . $expected);
        return;
    }
    $check(false, 'missing denial ' . $expected);
};

$normal = PackEnrollmentMoneyAllocator::allocate('60.00', ['50.00', '40.00']);
$check($normal['pack_cents'] === 6000, 'pack amount in cents');
$check($normal['original_cents'] === 9000, 'original sum in cents');
$check($normal['discount_cents'] === 3000, 'discount sum in cents');
$check($normal['pack_amount'] === '60.00', 'canonical amount');
$check($normal['original_amount'] === '90.00', 'canonical original');
$check($normal['lines'][0]['payable'] === '33.33', 'first proportional quota');
$check($normal['lines'][0]['discount'] === '16.67', 'first component proportional discount');
$check($normal['lines'][1]['payable'] === '26.67', 'second proportional quota');
$check($normal['lines'][1]['discount'] === '13.33', 'second discount exact');
$check($normal['lines'][1]['discount_percent'] === '33.33', 'percentage exact');

$cent = PackEnrollmentMoneyAllocator::allocate('0.02', ['0.01', '0.02', '0.03']);
$check(array_column($cent['lines'], 'payable') === ['0.00', '0.01', '0.01'], 'largest fractional remainder receives cent');
$check(array_column($cent['lines'], 'discount') === ['0.01', '0.01', '0.02'], 'cent discount conservation');
$check(array_column($cent['lines'], 'discount_percent') === ['100.00', '50.00', '66.67'], 'percentages per line');
$check(array_sum(array_column($cent['lines'], 'payable_cents')) === 2, 'exact total cents');
$check(array_sum(array_column($cent['lines'], 'discount_cents')) === $cent['discount_cents'], 'exact discount cents');

$zero = PackEnrollmentMoneyAllocator::allocate('0', ['0', '0.00']);
$check($zero['pack_amount'] === '0.00', 'free pack is represented exactly');
$check($zero['lines'][0]['discount_percent'] === '0.00', 'no divide by zero');
$check($zero['lines'][1]['payable_cents'] === 0, 'no fabricated amount');

$repeated = PackEnrollmentMoneyAllocator::allocate('0.02', ['0.03', '0.01']);
$check($repeated['lines'][0]['discount_percent'] === '33.33', 'repeating percentage rounded in integer arithmetic');
$check($repeated['lines'][1]['discount_percent'] === '100.00', 'full discount remainder');

// A two-decimal percentage is lossy: it must NOT be converted back into money.
$precision = PackEnrollmentMoneyAllocator::allocate('1999.98', ['1000.00', '1000.00']);
$check($precision['lines'][1]['original'] === '1000.00', 'large base exact');
$check($precision['lines'][1]['discount'] === '0.01', 'one-cent real discount exact');
$check($precision['lines'][1]['payable'] === '999.99', 'large net amount exact');
$check($precision['lines'][1]['discount_percent'] === '0.00', 'descriptive percentage rounds to zero without losing cents');

$large = PackEnrollmentMoneyAllocator::allocate('9999999999.99', ['9999999999.99', '0.00']);
$check($large['pack_cents'] === 999999999999, 'high-value cents never converted to floating point');
$check($large['lines'][0]['payable'] === '9999999999.99', 'high-value formatted exactly');

foreach (['-1', '1e2', '0.001', '1,50', ' 1.00', '1.00 ', '', '1.2.3', '10000000000.00'] as $bad) {
    $deny(static fn () => PackEnrollmentMoneyAllocator::allocate($bad, ['2.00','3.00']), 'PACK_PRICE_INVALID');
}
$deny(static fn () => PackEnrollmentMoneyAllocator::allocate('2.00', ['0.20','0.30']), 'PACK_PRICE_EXCEEDS_COMPONENTS');
$deny(static fn () => PackEnrollmentMoneyAllocator::allocate('1.00', ['1.00']), 'PACK_PRICE_SCOPE_INVALID');
$deny(static fn () => PackEnrollmentMoneyAllocator::allocate('1.00', array_fill(0, 2001, '1.00')), 'PACK_PRICE_SCOPE_INVALID');
$deny(static fn () => PackEnrollmentMoneyAllocator::allocate('1.00', [1 => '1.00', 2 => '1.00']), 'PACK_PRICE_SCOPE_INVALID');
$deny(static fn () => PackEnrollmentMoneyAllocator::allocate('1.00', ['1.00', 1]), 'PACK_PRICE_INVALID');
$deny(static fn () => PackEnrollmentMoneyAllocator::allocate('1.00', ['1.00', '0.001']), 'PACK_PRICE_INVALID');

// Cumulative sum of up to 2,000 lawful components stays in signed 64-bit range.
$many = PackEnrollmentMoneyAllocator::allocate('0.01', array_fill(0, 2000, '9999999999.99'));
$check(count($many['lines']) === 2000, '2,000 components permitted');
$check($many['original_cents'] === 2000 * 999999999999, 'large aggregate exact');
$check(array_sum(array_column($many['lines'], 'payable_cents')) === 1, 'large set conserves one cent');

// Approved examples from the historical normalization.
foreach ([
    ['120.00', ['90.00', '70.00'], ['67.50', '52.50']],
    ['160.00', ['90.00', '70.00', '70.00'], ['62.61', '48.70', '48.69']],
    ['250.00', ['135.00', '200.00'], ['100.75', '149.25']],
    ['135.00', ['90.00', '90.00'], ['67.50', '67.50']],
    ['220.00', ['90.00', '200.00'], ['68.28', '151.72']],
    ['0.01', ['0.00', '0.01', '0.01'], ['0.00', '0.01', '0.00']],
    ['9999999999.99', ['9999999999.99', '9999999999.99'], ['5000000000.00', '4999999999.99']],
    ['0.00', ['90.00', '70.00'], ['0.00', '0.00']],
    ['160.00', ['90.00', '70.00'], ['90.00', '70.00']],
] as [$amount, $bases, $expected]) {
    $out = PackEnrollmentMoneyAllocator::allocate($amount, $bases);
    $check(array_column($out['lines'], 'payable') === $expected, 'proportional fixture ' . $amount);
    $check(array_sum(array_column($out['lines'], 'discount_cents')) === $out['discount_cents'], 'discount conservation ' . $amount);
}

// This intentionally does not assert HTTP, SQL or worker settlement.
echo "UC015 PACK enrollment integer-money: {$passed} PASS / 0 FAIL (no DB)\n";
