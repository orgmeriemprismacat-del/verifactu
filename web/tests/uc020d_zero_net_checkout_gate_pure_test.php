<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';

$count = 0;
$accept = static function (array $promotion, string $label) use (&$count): void {
    CourseRegistrationPriceGuard::assertPayablePromotionalEnrollment($promotion);
    ++$count;
};
$reject = static function (
    array $promotion, string $expected, string $label
) use (&$count): void {
    try {
        CourseRegistrationPriceGuard::assertPayablePromotionalEnrollment($promotion);
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== $expected) {
            throw new RuntimeException('Wrong failure for ' . $label, 0, $e);
        }
        ++$count;
        return;
    }
    throw new RuntimeException('FAIL unsafe promotion accepted: ' . $label);
};

// Positive, server-validated prices retain the ordinary Redsys path.
$accept(['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => 9000], 'percentage');
$accept(['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => 8000], 'amount');
$accept(['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => 3000], 'fixed final price');
$accept(['kind' => 'MEETING', 'base_price_cents' => 10000, 'net_cents' => 7500], 'reusable meeting');
$accept(['kind' => 'MEETING', 'base_price_cents' => 10000, 'net_cents' => 1], 'positive one cent');

// A zero-net promotion may be commercially meaningful, but it cannot enter
// PAY/Redsys's positive payment flow or create an unusable durable IDPAG.
foreach ([
    'unique 100 percent' => ['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => 0, 'mode' => 'PERCENT'],
    'unique amount equals base' => ['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => 0, 'mode' => 'AMOUNT'],
    'fixed zero price' => ['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => 0, 'mode' => 'FIXED'],
    'meeting 100 percent' => ['kind' => 'MEETING', 'base_price_cents' => 10000, 'net_cents' => 0, 'mode' => 'PERCENT'],
] as $label => $promotion) {
    $reject($promotion, 'COURSE_PROMOTION_ZERO_NET_FLOW_UNQUALIFIED', $label);
}
foreach ([
    'missing proof' => ['kind' => 'UNIQUE', 'base_price_cents' => 10000],
    'missing kind' => ['base_price_cents' => 10000, 'net_cents' => 100],
    'forged kind' => ['kind' => 'CREDIT', 'base_price_cents' => 10000, 'net_cents' => 100],
    'negative net' => ['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => -1],
    'string net' => ['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => '100'],
    'null net' => ['kind' => 'MEETING', 'base_price_cents' => 10000, 'net_cents' => null],
    'object net' => ['kind' => 'UNIQUE', 'base_price_cents' => 10000, 'net_cents' => new stdClass()],
    'missing base proof' => ['kind' => 'UNIQUE', 'net_cents' => 100],
    'text base proof' => ['kind' => 'UNIQUE', 'base_price_cents' => '10000', 'net_cents' => 100],
    'zero base proof' => ['kind' => 'MEETING', 'base_price_cents' => 0, 'net_cents' => 0],
    'net above base' => ['kind' => 'MEETING', 'base_price_cents' => 100, 'net_cents' => 200],
] as $label => $promotion) {
    $reject($promotion, 'COURSE_PROMOTION_NET_PROOF_INVALID', $label);
}
// For tiny tariffs the percentage rounds to a zero-cent reduction. This
// would only be rejected at snapshot INSERT after SMTP without this gate.
foreach ([
    'personal zero-cent saving' => ['kind' => 'UNIQUE', 'base_price_cents' => 1, 'net_cents' => 1],
    'meeting zero-cent saving' => ['kind' => 'MEETING', 'base_price_cents' => 1, 'net_cents' => 1],
] as $label => $promotion) {
    $reject($promotion, 'COURSE_PROMOTION_NO_EFFECTIVE_DISCOUNT', $label);
}
echo "UC020dZeroNetCheckoutGate: {$count} PASS\n";
