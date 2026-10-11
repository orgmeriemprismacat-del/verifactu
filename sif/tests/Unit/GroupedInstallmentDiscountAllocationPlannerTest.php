<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupedInstallmentDiscountAllocationPlanner;
use Prisma\Sif\Tests\Support\Assert;

final class GroupedInstallmentDiscountAllocationPlannerTest
{
    private function planner(): GroupedInstallmentDiscountAllocationPlanner
    {
        return new GroupedInstallmentDiscountAllocationPlanner();
    }

    private function participant(int $id, string $before, string $new): array
    {
        return [
            'id_insc' => $id,
            'gross_total' => '120.00',
            'discount_total' => '20.00',
            'net_total' => '100.00',
            'invoiced_before' => $before,
            'new_invoice_amount' => $new,
        ];
    }

    public function testPackAndGroupTwoInvoicesRecoverFullOriginalPriceAndDiscount(): void
    {
        $first = $this->planner()->plan([
            $this->participant(802, '0.00', '30.00'),
            $this->participant(801, '0.00', '50.00'),
        ], '200.00', '80.00');
        Assert::same('96.00', $first['invoice_gross']);
        Assert::same('16.00', $first['invoice_discount']);
        Assert::same('80.00', $first['invoice_net']);
        Assert::same([801, 802], array_column($first['participants'], 'id_insc'));

        $second = $this->planner()->plan([
            $this->participant(801, '50.00', '50.00'),
            $this->participant(802, '30.00', '70.00'),
        ], '200.00', '120.00');
        Assert::same('144.00', $second['invoice_gross']);
        Assert::same('24.00', $second['invoice_discount']);
        Assert::same('120.00', $second['invoice_net']);
        Assert::same('100.00', $second['participants'][0]['invoiced_after']);
        Assert::same('100.00', $second['participants'][1]['invoiced_after']);
    }

    public function testAlreadyInvoicedParticipantDoesNotCreateAnotherFiscalLine(): void
    {
        $plan = $this->planner()->plan([
            $this->participant(801, '100.00', '0.00'),
            $this->participant(802, '0.00', '20.00'),
        ], '200.00', '20.00');

        Assert::same(1, count($plan['participants']));
        Assert::same(802, $plan['participants'][0]['id_insc']);
        Assert::same('24.00', $plan['participants'][0]['import_base']);
        Assert::same('4.00', $plan['participants'][0]['discount_amount']);
    }

    public function testNewFiscalCoverageNotConfusedWithActualReceipt(): void
    {
        // The earlier 50 € invoice may still have 30 € outstanding.
        // A later receipt of 50 € can mean 30 € cash to the existing invoice
        // and only 20 € of NEW invoice coverage for participant 801.
        $plan = $this->planner()->plan([
            $this->participant(801, '50.00', '20.00'),
            $this->participant(802, '0.00', '0.00'),
        ], '200.00', '20.00');
        Assert::same('20.00', $plan['invoice_net']);
        Assert::same('24.00', $plan['invoice_gross']);
        Assert::same('4.00', $plan['invoice_discount']);
    }

    public function testRejectsDuplicateIncompleteOrOverbilledParticipants(): void
    {
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->participant(1, '0.00', '10.00'), $this->participant(1, '0.00', '10.00')],
            '200.00', '20.00'
        ), 409);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->participant(1, '0.00', '10.00')],
            '200.00', '10.00'
        ), 409);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->participant(1, '90.00', '20.00'), $this->participant(2, '0.00', '0.00')],
            '200.00', '20.00'
        ), 409);
    }

    public function testRejectsUnapprovedDiscountAndUnbalancedInvoiceNet(): void
    {
        $bad = $this->participant(1, '0.00', '20.00');
        $bad['discount_total'] = '21.00';
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$bad, $this->participant(2, '0.00', '0.00')], '200.00', '20.00'
        ), 409);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->participant(1, '0.00', '20.00'), $this->participant(2, '0.00', '10.00')],
            '200.00', '40.00'
        ), 409);
    }

    public function testRejectsSubcentsFloatingAmountsAndZeroInvoice(): void
    {
        $bad = $this->participant(1, '0.00', '30.00');
        $bad['new_invoice_amount'] = '30.001';
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$bad, $this->participant(2, '0.00', '0.00')], '200.00', '30.00'
        ), 422);
        $bad = $this->participant(1, '0.00', '30.00');
        $bad['new_invoice_amount'] = 30.0;
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$bad, $this->participant(2, '0.00', '0.00')], '200.00', '30.00'
        ), 422);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->participant(1, '0.00', '0.00'), $this->participant(2, '0.00', '0.00')],
            '200.00', '0.00'
        ), 409);
    }
}
