<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\EconomicPaymentDistributionPlanner;
use Prisma\Sif\Tests\Support\Assert;

final class EconomicPaymentDistributionPlannerTest
{
    private const INVOICE = '11111111-1111-4111-8111-111111111111';
    private const SECOND_INVOICE = '22222222-2222-4222-8222-222222222222';

    private function planner(): EconomicPaymentDistributionPlanner
    {
        return new EconomicPaymentDistributionPlanner();
    }

    private function payer(): array
    {
        return ['type' => 'PERSON', 'ref' => 'payer-77'];
    }

    private function coverage(int $line, ?int $inscription, string $total, string $paid = '0.00', string $invoice = self::INVOICE, ?string $lineTotal = null): array
    {
        return ['uuid_factura' => $invoice, 'invoice_line_id' => $line,
            'id_insc' => $inscription, 'total' => $total, 'line_total' => $lineTotal ?? $total, 'paid_before' => $paid];
    }

    private function portion(int $line, ?int $inscription, string $amount, string $invoice = self::INVOICE): array
    {
        return ['uuid_factura' => $invoice, 'invoice_line_id' => $line,
            'id_insc' => $inscription, 'amount' => $amount,
            'owner_type' => 'PERSON', 'owner_ref' => 'payer-77',
            'ownership_basis' => 'DIRECT'];
    }

    public function testGroupTwoInstallmentsDoNotDuplicateChargeOrWholeInvoice(): void
    {
        $first = $this->planner()->plan(
            [$this->coverage(10, 801, '100.00'), $this->coverage(11, 802, '100.00')],
            [$this->portion(10, 801, '80.00')],
            '80.00', $this->payer()
        );
        Assert::same('80.00', $first['invoice_allocations'][0]['amount']);
        Assert::same('80.00', $first['attributions'][0]['amount']);
        Assert::same('20.00', $first['pending_after'][0]['pending_after']);

        $second = $this->planner()->plan(
            [$this->coverage(10, 801, '100.00', '80.00'), $this->coverage(11, 802, '100.00')],
            [$this->portion(10, 801, '20.00'), $this->portion(11, 802, '100.00')],
            '120.00', $this->payer()
        );
        Assert::same('120.00', $second['invoice_allocations'][0]['amount']);
        Assert::same(['20.00', '100.00'], array_column($second['attributions'], 'amount'));
        Assert::same(['0.00', '0.00'], array_column($second['pending_after'], 'pending_after'));
    }

    public function testPackWithDistinctInvoiceLinesAndCentPrecision(): void
    {
        $plan = $this->planner()->plan(
            [$this->coverage(5, 10, '19.99'), $this->coverage(6, 11, '10.02')],
            [$this->portion(5, 10, '7.77'), $this->portion(6, 11, '0.01')],
            '7.78', $this->payer()
        );
        Assert::same('7.78', $plan['payment_amount']);
        Assert::same(['12.22', '10.01'], array_column($plan['pending_after'], 'pending_after'));
        Assert::same(2, count($plan['attributions']));
    }

    public function testManualJointPaymentCanCoverMoreThanOneInvoiceWithoutInventingEnrollment(): void
    {
        $plan = $this->planner()->plan(
            [$this->coverage(31, null, '20.00'), $this->coverage(32, 52, '50.00', '10.00', self::SECOND_INVOICE)],
            [$this->portion(31, null, '15.00'), $this->portion(32, 52, '25.00', self::SECOND_INVOICE)],
            '40.00', $this->payer()
        );
        Assert::same(2, count($plan['invoice_allocations']));
        Assert::same(['15.00', '25.00'], array_column($plan['invoice_allocations'], 'amount'));
        Assert::same(null, $plan['attributions'][0]['id_insc']);
        Assert::same('40.00', $plan['payment_amount']);
    }

    public function testThirdPartyPaymentRequiresEvidenceAndKeepsOwnerSeparateFromPayer(): void
    {
        $portion = $this->portion(12, 1001, '10.00');
        $portion['owner_type'] = 'ENTITY';
        $portion['owner_ref'] = 'usoc-entity';
        $portion['ownership_basis'] = 'THIRD_PARTY';

        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(12, 1001, '10.00')], [$portion], '10.00', $this->payer()
        ), 409);

        $portion['evidence_ref'] = 'approved-evidence:UC-074-999';
        $plan = $this->planner()->plan(
            [$this->coverage(12, 1001, '10.00')], [$portion], '10.00', $this->payer()
        );
        Assert::same('payer-77', $plan['attributions'][0]['payer_ref']);
        Assert::same('usoc-entity', $plan['attributions'][0]['fund_owner_ref']);
        Assert::same('approved-evidence:UC-074-999', $plan['attributions'][0]['ownership_evidence_ref']);
    }

    public function testRejectsOverpaymentAndMismatchWithRealPayment(): void
    {
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(1, 8, '100.00', '90.00')],
            [$this->portion(1, 8, '10.01')], '10.01', $this->payer()
        ), 409);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(1, 8, '100.00')],
            [$this->portion(1, 8, '20.00')], '21.00', $this->payer()
        ), 409);
    }

    public function testRejectsUnknownOrRepeatedCoverage(): void
    {
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(1, 8, '100.00')],
            [$this->portion(2, 8, '10.00')], '10.00', $this->payer()
        ), 409);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(1, 8, '100.00'), $this->coverage(1, 8, '100.00')],
            [$this->portion(1, 8, '10.00')], '10.00', $this->payer()
        ), 409);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(1, 8, '100.00')],
            [$this->portion(1, 8, '5.00'), $this->portion(1, 8, '5.00')],
            '10.00', $this->payer()
        ), 409);
    }

    public function testRejectsFloatCurrencyAndUnverifiedPayer(): void
    {
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(1, 8, '100.00')],
            [$this->portion(1, 8, '5.00')], '5.000', $this->payer()
        ), 422);
        $row = $this->portion(1, 8, '5.00');
        $row['amount'] = 5.00;
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(1, 8, '100.00')], [$row], '5.00', $this->payer()
        ), 422);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(1, 8, '100.00')],
            [$this->portion(1, 8, '5.00')], '5.00', ['type' => 'PERSON', 'ref' => '']
        ), 422);
    }


    public function testSharedFiscalLineAcrossTwoEnrollmentsMustBalance(): void
    {
        $coverage = [
            $this->coverage(15, 1, '70.00', '10.00', self::INVOICE, '100.00'),
            $this->coverage(15, 2, '30.00', '0.00', self::INVOICE, '100.00'),
        ];
        $plan = $this->planner()->plan(
            $coverage,
            [$this->portion(15, 1, '40.00'), $this->portion(15, 2, '10.00')],
            '50.00',
            $this->payer()
        );
        Assert::same('50.00', $plan['payment_amount']);
        Assert::same(['20.00', '20.00'], array_column($plan['pending_after'], 'pending_after'));
        Assert::same('50.00', $plan['invoice_allocations'][0]['amount']);
    }

    public function testRejectsTruncatedOrDuplicatedFiscalLineShares(): void
    {
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [$this->coverage(15, 1, '70.00', '0.00', self::INVOICE, '100.00')],
            [$this->portion(15, 1, '20.00')], '20.00', $this->payer()
        ), 409);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [
                $this->coverage(15, 1, '70.00', '0.00', self::INVOICE, '100.00'),
                $this->coverage(15, 2, '40.00', '0.00', self::INVOICE, '100.00'),
            ],
            [$this->portion(15, 1, '20.00')], '20.00', $this->payer()
        ), 409);
        Assert::throws(SifException::class, fn () => $this->planner()->plan(
            [
                $this->coverage(15, 1, '70.00', '0.00', self::INVOICE, '100.00'),
                $this->coverage(15, 2, '30.00', '0.00', self::INVOICE, '99.00'),
            ],
            [$this->portion(15, 1, '20.00')], '20.00', $this->payer()
        ), 409);
    }

    public function testReplayAndUnorderedInputGiveIdenticalPlan(): void
    {
        $coverage = [$this->coverage(3, 19, '3.00'), $this->coverage(2, 18, '2.00')];
        $portions = [$this->portion(3, 19, '1.00'), $this->portion(2, 18, '1.00')];
        Assert::same(
            $this->planner()->plan($coverage, $portions, '2.00', $this->payer()),
            $this->planner()->plan(array_reverse($coverage), array_reverse($portions), '2.00', $this->payer())
        );
    }
}
