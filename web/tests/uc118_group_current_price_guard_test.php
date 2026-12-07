<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/inc/Uc118GroupCurrentPriceGuard.php';

$pass = 0;
$fail = 0;
function checkUc118(bool $ok, string $label): void
{
    global $pass, $fail;
    if ($ok) { ++$pass; } else { ++$fail; fwrite(STDERR, "FAIL: $label\n"); }
}
function throwsUc118(callable $test, string $expected): bool
{
    try { $test(); return false; }
    catch (Throwable $error) { return $error->getMessage() === $expected; }
}
$old = ['min'=>3, 'max'=>5, 'price'=>'80.00', 'base'=>'100'];
$new = ['min'=>3, 'max'=>5, 'price'=>'80', 'base'=>'100.00'];
Uc118GroupCurrentPriceGuard::assertSameOffer($old, $new, 4);
checkUc118(true, 'equal offers');
checkUc118(Uc118GroupCurrentPriceGuard::cents('100.02') === 10002, 'exact cents');
checkUc118(Uc118GroupCurrentPriceGuard::cents('0.1') === 10, 'one decimal');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer($old, [...$new, 'price'=>'79.99'], 4), 'UC118_GROUP_OFFER_STALE'), 'price changed');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer($old, [...$new, 'base'=>'110'], 4), 'UC118_GROUP_OFFER_STALE'), 'base changed');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer($old, [...$new, 'max'=>6], 4), 'UC118_GROUP_OFFER_STALE'), 'tier range changed');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer($old, $new, 6), 'UC118_GROUP_TIER_INVALID'), 'tier out of range');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer($old, $new, 2), 'UC118_GROUP_TIER_INVALID'), 'less than three');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::cents('12.345'), 'UC118_GROUP_MONEY_INVALID'), 'more than 2 decimals');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::cents('1e3'), 'UC118_GROUP_MONEY_INVALID'), 'scientific notation');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::cents('-1'), 'UC118_GROUP_MONEY_INVALID'), 'negative');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::cents('10,50'), 'UC118_GROUP_MONEY_INVALID'), 'locale comma');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer([...$old, 'min'=>'abc'], $new, 4), 'UC118_GROUP_TIER_BOUND_INVALID'), 'invalid bound');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer($old, [...$new, 'price'=>[]], 4), 'UC118_GROUP_MONEY_INVALID'), 'invalid money type');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer($old, [...$new, 'max'=>null], 4), 'UC118_GROUP_OFFER_STALE'), 'open ended range differs');
checkUc118(throwsUc118(fn()=>Uc118GroupCurrentPriceGuard::assertSameOffer($old, [...$new, 'price'=>'80.01'], 4), 'UC118_GROUP_OFFER_STALE'), 'cent change');
checkUc118((function () use ($old) { Uc118GroupCurrentPriceGuard::assertSameOffer([...$old, 'max'=>0], [...$old, 'max'=>null], 4); return true; })(), 'legacy open upper bound zero');
$amount = Uc118GroupCurrentPriceGuard::cents('79.99');
checkUc118($amount*4 === 31996, 'multiply exact integer cents');
$scopedTiers = Uc118GroupCurrentPriceGuard::normalizeActiveTiers([
    ['3', '5', '80.00'],
    ['6', '0', '70.00'],
]);
checkUc118($scopedTiers === [[3, 5, '80.00'], [6, null, '70.00']], 'selected tariff exact tiers and open max');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::normalizeActiveTiers([]),
    'UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS'
), 'no active tier');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::normalizeActiveTiers([['3','5','80.00'], ['5','8','70.00']]),
    'UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS'
), 'overlap at inclusive boundary');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::normalizeActiveTiers([['3','0','80.00'], ['6','8','70.00']]),
    'UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS'
), 'overlap with open-ended tier');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::normalizeActiveTiers([['5','3','80.00']]),
    'UC118_GROUP_TIER_INVALID'
), 'reversed tier bounds');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::normalizeActiveTiers([['3','5','80.001']]),
    'UC118_GROUP_MONEY_INVALID'
), 'invalid tier price precision');
checkUc118(
    Uc118GroupCurrentPriceGuard::normalizeActiveTiers([['3', null, '79.99']]) === [[3, null, '79.99']],
    'NULL open upper bound'
);
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::normalizeActiveTiers([['three', '5', '80.00']]),
    'UC118_GROUP_TIER_BOUND_INVALID'
), 'reject invalid numeric tier bounds');
Uc118GroupCurrentPriceGuard::assertSelectedEdition('CURS-A', 'CURS-A', '2026', '10');
checkUc118(true, 'matching course and edition accepted');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSelectedEdition('CURS-A', 'CURS-B', '2026', '10'),
    'UC118_GROUP_EDITION_SELECTION_INVALID'
), 'different course rejected');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSelectedEdition('CURS-A', 'CURS-A', '2026bad', '10'),
    'UC118_GROUP_EDITION_SELECTION_INVALID'
), 'malformed year rejected');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSelectedEdition('CURS-A', 'CURS-A', '2026', ''),
    'UC118_GROUP_EDITION_SELECTION_INVALID'
), 'missing edition rejected');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSelectedEdition('CURS-A', 'CURS-A', '2026', '999'),
    'UC118_GROUP_EDITION_SELECTION_INVALID'
), 'edition longer than database field rejected');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSelectedEdition('CURS-A', [], '2026', '10'),
    'UC118_GROUP_EDITION_SELECTION_INVALID'
), 'array injection for course rejected');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSelectedEdition('CURS-A', 'CURS-A', '2026', '10 OR 1'),
    'UC118_GROUP_EDITION_SELECTION_INVALID'
), 'malformed edition rejected');
checkUc118(
    Uc118GroupCurrentPriceGuard::formatGroupTotal('79.99', 4) === '319,96',
    'exact 79.99 x4 total'
);
checkUc118(
    Uc118GroupCurrentPriceGuard::formatGroupTotal('0.01', 3) === '0,03',
    'exact small-cent total'
);
checkUc118(
    Uc118GroupCurrentPriceGuard::formatGroupTotal('25.00', 4) === '100',
    'integer euro total omits zero decimals'
);
checkUc118(
    Uc118GroupCurrentPriceGuard::formatGroupTotal('1234.56', 3) === '3.703,68',
    'thousands and decimal total format'
);
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::formatGroupTotal('12.345', 3),
    'UC118_GROUP_MONEY_INVALID'
), 'reject malformed group unit price');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::formatGroupTotal('1', 0),
    'UC118_GROUP_MEMBER_COUNT_INVALID'
), 'reject invalid group count');
Uc118GroupCurrentPriceGuard::assertSamePriceId(15, 15);
checkUc118(true, 'exact edition tariff identifier accepted');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSamePriceId(15, 16),
    'UC118_GROUP_OFFER_STALE'
), 'different tariff category blocked even with identical amounts');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSamePriceId(null, 15),
    'UC118_GROUP_OFFER_STALE'
), 'legacy group preview without quoted price ID requires fresh acceptance');
checkUc118(throwsUc118(
    fn()=>Uc118GroupCurrentPriceGuard::assertSamePriceId('15', 15),
    'UC118_GROUP_OFFER_STALE'
), 'quoted price identifier cannot be coerced from untrusted string');
echo "UC-118 price guard: $pass PASS, $fail FAIL (pure, no MySQL)\n";
exit($fail ? 1 : 0);
