<?php
declare(strict_types=1);

// Executes the exact production final invoice snapshot guard without DB,
// legacy repositories, a payment processor or fiscal invoice creation.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseInvoiceSnapshotGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TemporalCourseInvoiceSnapshotGuard;

$checks = 0;
$allow = static function (array $snapshot, string $case) use (&$checks): void {
    TemporalCourseInvoiceSnapshotGuard::assertReady($snapshot);
    ++$checks;
};
$reject = static function (array $snapshot, string $case) use (&$checks): void {
    try {
        TemporalCourseInvoiceSnapshotGuard::assertReady($snapshot);
    } catch (SifException $error) {
        if ($error->getCode() !== 409) throw new LogicException('UC020c wrong status: ' . $case);
        ++$checks;
        return;
    }
    throw new LogicException('UC020c fiscal builder accepted ' . $case);
};

$valid = [
    'inscription' => ['TIPUS_DESC' => 20, 'A_PAGAR' => '80.00'],
    'discount' => [
        'origin' => 'PROMOCIO_TEMPORAL', 'mode' => 'PERCENT',
        'code' => null, 'id' => 33, 'pct' => 20,
        'base' => '100.00', 'amount' => '20.00',
    ],
    'payment' => [
        'amount' => '80.00', 'contract_total' => '80.00', 'paid_before' => '0.00',
    ],
];
$allow($valid, 'intact percentage contract');
$first = $valid;
$first['payment'] = ['amount' => '40.00', 'contract_total' => '80.00', 'paid_before' => '0.00'];
$allow($first, 'first installment from frozen contract');
$last = $first;
$last['payment']['paid_before'] = '40.00';
$allow($last, 'later installment');
$full = $valid;
$full['payment'] = ['amount' => '80.00'];
$allow($full, 'one full receipt without installment metadata');
$amount = $valid;
$amount['discount']['mode'] = 'AMOUNT';
$amount['discount']['pct'] = null;
$reject($amount, 'fixed amount mode is not a temporal percentage discount');
foreach ([11, 15, 99] as $type) {
    $snapshot = $valid;
    $snapshot['inscription']['TIPUS_DESC'] = $type;
    $allow($snapshot, 'temporal family type ' . $type);
}
foreach ([0, 1, 2, 4, 10, 100] as $type) {
    $snapshot = ['inscription' => ['TIPUS_DESC' => $type]];
    $allow($snapshot, 'unrelated course type unchanged');
}
foreach ([
    'missing discount' => ['discount' => null],
    'wrong origin' => ['discount.origin' => 'CODI_PROMO'],
    'wrong mode' => ['discount.mode' => 'FIXED'],
    'stacking unapproved' => ['discount.components' => []],
    'unexpected coupon' => ['discount.code' => 'PRISMATEST'],
    'missing identity' => ['discount.id' => null],
    'invalid identity' => ['discount.id' => 0],
    'fake price' => ['discount.base' => '99.00'],
    'fake reduction' => ['discount.amount' => '19.00'],
    'negative reduction' => ['discount.amount' => '-20.00'],
    'sub-cent' => ['discount.amount' => '20.001'],
    'exponent' => ['discount.base' => '1e2'],
    'zero net' => ['inscription.A_PAGAR' => '0.00'],
    'missing enrollment net' => ['inscription.A_PAGAR' => null],
    'percent missing' => ['discount.pct' => null],
    'percent zero is not a fixed reduction' => ['discount.pct' => 0],
    'percent forged' => ['discount.pct' => 30],
    'percent outside bounds' => ['discount.pct' => 101],
    'percentage string' => ['discount.pct' => '20'],
    'missing payment' => ['payment' => null],
    'different contract' => ['payment.contract_total' => '81.00'],
    'noncanonical contract' => ['payment.contract_total' => '80.001'],
    'paid before without contract' => ['payment.contract_total' => null,
        'payment.paid_before' => '40.00'],
    'covered before without contract' => ['payment.contract_total' => null,
        'payment.covered_before' => '40.00'],
] as $case => $changes) {
    $snapshot = $valid;
    foreach ($changes as $key => $value) {
        if (str_contains($key, '.')) {
            [$section, $field] = explode('.', $key, 2);
            $snapshot[$section][$field] = $value;
        } else {
            $snapshot[$key] = $value;
        }
    }
    $reject($snapshot, $case);
}
$badMode = $amount;
$badMode['discount']['pct'] = 20;
$reject($badMode, 'fixed mode may not carry a percentage');
$wrongType = $valid;
$wrongType['inscription']['TIPUS_DESC'] = 0;
$reject($wrongType, 'temporal origin with non-temporal enrollment');
echo "UC-020c final invoice temporal guard: {$checks} PASS (offline, no invoice)\n";
