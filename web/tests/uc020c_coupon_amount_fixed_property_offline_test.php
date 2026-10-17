<?php
declare(strict_types=1);

// UC-020c: exhaustive deterministic exact-cent properties for the two
// nonpercentage UNIQUE coupon modes, ACUM 0 and 1. Real production pricing
// class, synthetic server-row inputs. No MySQL, checkout, claim or invoice.
require_once dirname(__DIR__) . '/inc/CoursePromotionSequentialQuote.php';

$count = 0;
$check = static function (bool $yes, string $label) use (&$count): void {
    if (!$yes) {
        throw new LogicException('UC020c amount/fixed property: '.$label);
    }
    ++$count;
};
$money = static fn(int $cents): string =>
    intdiv($cents, 100).'.'.str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);

$row = [
    'ID'=>'42', 'CODI_DESCOMPTE'=>'AUTUMN',
    'ACUM'=>'1', 'TIPUS_CALC'=>'1', 'PERCENTATGE'=>'0',
    'PREU'=>'1.00', 'PREU_FIX'=>'0.00', 'USED'=>'0', 'VALID_NOW'=>'1',
];
$bases = array_merge(range(101, 6001, 137), [
    9999,10000,10001,19999,20000,50001,999999,10000000,99999999999
]);
$successfulPairs = 0;
foreach ($bases as $base) {
    $previousNets = array_values(array_unique([
        $base, intdiv($base * 4, 5), max(1, $base - 1),
        max(1, intdiv($base, 3))
    ]));
    foreach ($previousNets as $previous) {
        foreach ([0, 1] as $acum) {
            $basis = $acum === 1 ? $previous : $base;
            if ($basis <= 1) continue;
            $cuts = array_values(array_unique([
                1, 2, max(1, intdiv($basis, 100)),
                intdiv($basis, 2), $basis - 1,
            ]));
            foreach ($cuts as $cut) {
                if ($cut <= 0 || $cut >= $basis) continue;
                $final = $basis - $cut;
                $byAmount = CoursePromotionSequentialQuote::calculate(
                    $base, $previous, array_replace($row, [
                        'ACUM'=>(string)$acum,
                        'TIPUS_CALC'=>'1', 'PREU'=>$money($cut),
                    ])
                );
                $byFixed = CoursePromotionSequentialQuote::calculate(
                    $base, $previous, array_replace($row, [
                        'ACUM'=>(string)$acum,
                        'TIPUS_CALC'=>'2', 'PREU_FIX'=>$money($final),
                    ])
                );
                foreach ([1=>$byAmount,2=>$byFixed] as $mode=>$quote) {
                    $first = $acum === 1 ? $base-$previous : 0;
                    $check($quote['tipus_calc'] === $mode
                        && $quote['acum'] === $acum
                        && $quote['promotion_basis_cents'] === $basis,
                        'server-selected basis and mode');
                    $check($quote['final_net_cents'] === $final
                        && $quote['promotion_reduction_cents'] === $cut
                        && $quote['existing_reduction_cents'] === $first,
                        'exact reductions and net');
                    $check($quote['total_reduction_cents'] === $base-$final
                        && $quote['components_cents'] === [
                            'existing'=>$first,'promotion'=>$cut,
                        ], 'separate components reconcile');
                    $check($quote['replaces_existing_discount']
                        === ($acum === 0 && $previous < $base)
                        && $quote['raises_price_against_current']
                        === ($acum === 0 && $final > $previous),
                        'explicit reconfirmation is marked when needed');
                    $check(is_string($quote['quote_fingerprint'])
                        && preg_match('/^[a-f0-9]{64}$/D', $quote['quote_fingerprint']) === 1,
                        'comparison digest present');
                }
                $check($byAmount['quote_fingerprint'] !== $byFixed['quote_fingerprint'],
                    'distinct commercial modes have distinct comparison digests');
                ++$successfulPairs;
            }
        }
    }
}
// Fixed final price can never increase an already discounted ACUM1 net,
// even if it would remain below the original base. ACUM0 replacement is a
// separate contract requiring explicit reconfirmation.
foreach ([
    ['TIPUS_CALC'=>'2','ACUM'=>'1','PREU_FIX'=>'90.00'],
    ['TIPUS_CALC'=>'1','ACUM'=>'1','PREU'=>'0.00'],
    ['TIPUS_CALC'=>'1','ACUM'=>'1','PREU'=>'80.00'],
] as $invalid) {
    try {
        CoursePromotionSequentialQuote::calculate(
            10000, 8000, array_replace($row, $invalid)
        );
    } catch (RuntimeException $e) {
        $check($e->getMessage()==='COURSE_PROMOTION_NET_NOT_PAYABLE',
            'zero, excessive or price-raising promotion rejected');
        continue;
    }
    throw new LogicException('UC020c invalid nonpercentage coupon accepted');
}
if ($successfulPairs < 1200) {
    throw new LogicException('UC020c property coverage unexpectedly small');
}
echo "UC020c amount/fixed ACUM0/1 property: {$count} PASS "
    ."({$successfulPairs} paired server quotes; synthetic, no DB)\n";
