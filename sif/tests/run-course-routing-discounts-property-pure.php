<?php
declare(strict_types=1);

/**
 * No-DB conservation properties for the integrated fiscal receipt router
 * and cumulative discount-component algorithm. Deterministic seed.
 *
 * php sif/tests/run-course-routing-discounts-property-pure.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\CourseInstallmentDiscountAllocator;
use Prisma\Sif\Service\CourseInstallmentDiscountComponentsAllocator;

function coursePropertyMoney(int $cents): string
{
    if ($cents < 0) {
        throw new RuntimeException('Negative test fixture');
    }
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function coursePropertyCents(string $amount): int
{
    if (preg_match('/^(?:0|[1-9][0-9]*)(?:\\.[0-9]{1,2})?$/D', $amount) !== 1) {
        throw new RuntimeException('Noncanonical test amount');
    }
    [$whole, $decimal] = array_pad(explode('.', $amount, 2), 2, '');
    return (int) $whole * 100 + (int) str_pad($decimal, 2, '0', STR_PAD_RIGHT);
}

function coursePropertyCheck(bool $condition, string $name): void
{
    if (!$condition) {
        throw new RuntimeException('Course money property violation: ' . $name);
    }
}

$router = new ConfirmedReceiptInvoiceRoutingPolicy();
$allocator = new CourseInstallmentDiscountAllocator();
$components = new CourseInstallmentDiscountComponentsAllocator();
$invoiceUuid = '11111111-1111-4111-8111-111111111111';
$checks = 0;

$mixed = $router->plan('100.00', '20.00', '50.00', [[
    'uuid_factura'=>$invoiceUuid, 'issue_order'=>1,
    'covered_amount'=>'50.00', 'allocated_before'=>'20.00',
]], 700, 'COURSE-EXACT-MIXED-1');
coursePropertyCheck(
    $mixed['invoice_allocations'] === [[
        'uuid_factura'=>$invoiceUuid, 'amount'=>'30.00',
    ]] && $mixed['new_invoice_amount'] === '20.00'
    && $mixed['paid_after'] === '70.00'
    && $mixed['pending_payment_after'] === '30.00',
    'old invoice 30, new invoice 20, paid 70, pending 30'
);
coursePropertyCheck(
    $mixed === $router->plan('100.00', '20.00', '50.00', [[
        'uuid_factura'=>$invoiceUuid, 'issue_order'=>1,
        'covered_amount'=>'50.00', 'allocated_before'=>'20.00',
    ]], 700, 'COURSE-EXACT-MIXED-1'),
    'deterministic fiscal receipt replay'
);
$checks += 2;

mt_srand(20261014);
for ($iteration = 0; $iteration < 5000; ++$iteration) {
    $total = mt_rand(1, 100000);
    $covered = mt_rand(0, $total);
    $paid = mt_rand(0, $covered);
    if ($paid === $total) {
        continue;
    }
    $receipt = mt_rand(1, $total - $paid);
    $prior = $covered > 0 ? [[
        'uuid_factura'=>$invoiceUuid, 'issue_order'=>1,
        'covered_amount'=>coursePropertyMoney($covered),
        'allocated_before'=>coursePropertyMoney($paid),
    ]] : [];
    $plan = $router->plan(
        coursePropertyMoney($total), coursePropertyMoney($paid),
        coursePropertyMoney($receipt), $prior, 700,
        'COURSE-PROPERTY-' . $iteration
    );
    $applied = 0;
    foreach ($plan['invoice_allocations'] as $allocation) {
        $applied += coursePropertyCents($allocation['amount']);
    }
    $newInvoice = $plan['new_invoice_amount'] === null
        ? 0 : coursePropertyCents($plan['new_invoice_amount']);
    coursePropertyCheck($applied + $newInvoice === $receipt, 'fiscal receipt conservation');
    coursePropertyCheck(
        coursePropertyCents($plan['pending_payment_after']) === $total - $paid - $receipt,
        'remaining commercial debt'
    );
    $checks += 2;
}

// Verify a full contract across successive partial receipts: every approved
// discount source is conserved, no source receives more than its contract cap,
// and intermediate zero-discount receipts are legal.
for ($iteration = 0; $iteration < 2000; ++$iteration) {
    $count = mt_rand(2, 10);
    $amounts = [];
    $approved = [];
    for ($i = 0; $i < $count; ++$i) {
        $amounts[] = mt_rand(0, 2000);
    }
    $discount = array_sum($amounts);
    if ($discount === 0) {
        continue;
    }
    $net = mt_rand(1, 100000);
    $gross = $net + $discount;
    foreach ($amounts as $i => $full) {
        $approved[] = [
            'origin'=>'DISCOUNT-' . $i,
            'text'=>'Approved discount ' . $i,
            'amount'=>coursePropertyMoney($full),
        ];
    }
    $spent = array_fill(0, $count, 0);
    $cuts = [0, $net];
    for ($j = 0; $j < 12; ++$j) {
        $cuts[] = mt_rand(0, $net);
    }
    $cuts = array_values(array_unique($cuts));
    sort($cuts, SORT_NUMERIC);

    for ($index = 1, $len = count($cuts); $index < $len; ++$index) {
        $before = $cuts[$index - 1];
        $receipt = $cuts[$index] - $before;
        $overall = $allocator->allocate(
            coursePropertyMoney($gross), coursePropertyMoney($discount),
            coursePropertyMoney($net), coursePropertyMoney($before),
            coursePropertyMoney($receipt)
        );
        $parts = $components->allocate(
            $approved, coursePropertyMoney($net),
            coursePropertyMoney($before), coursePropertyMoney($receipt),
            $overall['discount_amount'], coursePropertyMoney($discount)
        );
        $sum = 0;
        foreach ($parts as $part) {
            $id = $part['origin'];
            $componentIndex = (int) substr($id, strlen('DISCOUNT-'));
            coursePropertyCheck(
                $id === 'DISCOUNT-' . $componentIndex
                && $componentIndex >= 0 && $componentIndex < $count,
                'approved component origin'
            );
            $slice = coursePropertyCents($part['amount']);
            $spent[$componentIndex] += $slice;
            coursePropertyCheck(
                $spent[$componentIndex] <= $amounts[$componentIndex],
                'cumulative component cap'
            );
            $sum += $slice;
            $checks += 2;
        }
        coursePropertyCheck(
            $sum === coursePropertyCents($overall['discount_amount']),
            'component discount exactly matches current receipt'
        );
        ++$checks;
    }
    coursePropertyCheck($spent === $amounts, 'all approved origins exhausted exactly');
    ++$checks;
}

foreach (['0.001', '5e1'] as $bad) {
    try {
        $router->plan('100.00', '20.00', $bad, [], 700, 'BAD-' . $bad);
        throw new RuntimeException('Subcent/scientific amount accepted');
    } catch (SifException $expected) {
        ++$checks;
    }
}

echo "Course routing and discount properties: {$checks} assertions PASS (no DB)" . PHP_EOL;
