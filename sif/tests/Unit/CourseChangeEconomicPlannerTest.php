<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseChangeEconomicPlanner;
use Prisma\Sif\Tests\Support\Assert;

final class CourseChangeEconomicPlannerTest
{
    public function testPartialPaymentMovesCollectedFundsAndLeavesReceivable(): void
    {
        $plan = (new CourseChangeEconomicPlanner())->plan($this->preview('40.00', '100.00'), [], true);
        Assert::same('REALLOCATE_PARTIAL_AND_COLLECT_DIFFERENCE', $plan['action']);
        Assert::same('40.00', $plan['funds_to_reallocate']);
        Assert::same('60.00', $plan['amount_due']);
        Assert::same('REALLOCATE_COLLECTED_FUNDS', $plan['movements'][0]['type']);
        Assert::same('RECEIVABLE', $plan['movements'][1]['type']);
    }

    public function testHigherPriceCanUseBalanceAndCollectRemainder(): void
    {
        $preview = $this->preview('100.00', '140.00', '25.00');
        $preview['balance']['credits'] = [[
            'UUID_CREDIT' => 'credit-1',
            'IMPORT_DISPONIBLE' => '25.00',
        ]];
        $plan = (new CourseChangeEconomicPlanner())->plan(
            $preview,
            ['compensation_amount' => '20.00', 'uuid_credit' => 'credit-1'],
            true
        );
        Assert::same('REALLOCATE_COMPENSATE_AND_COLLECT_DIFFERENCE', $plan['action']);
        Assert::same('20.00', $plan['compensation_amount']);
        Assert::same('20.00', $plan['amount_due']);
    }

    public function testLowerPriceRequiresExplicitExcessResolutionOnConfirmation(): void
    {
        $planner = new CourseChangeEconomicPlanner();
        $preview = $this->preview('100.00', '80.00');

        $pre = $planner->plan($preview, [], false);
        Assert::same('EXCESS_REQUIRES_DECISION', $pre['action']);

        Assert::throws(SifException::class, static function () use ($planner, $preview): void {
            $planner->plan($preview, [], true);
        }, 422);

        $credit = $planner->plan($preview, ['excess_resolution' => 'CREDIT'], true);
        Assert::same('REALLOCATE_AND_CREATE_CREDIT', $credit['action']);
        Assert::same('20.00', $credit['excess_amount']);
    }

    public function testCreditExcessRejectsMissingAuthoritativeHolder(): void
    {
        $preview = $this->preview('100.00', '80.00', '100.00');
        $preview['invoice_resolution'] = 'NONE';
        $preview['invoice'] = null;
        $preview['holder'] = [
            'name' => 'Client Test',
            'nif_cif' => '',
        ];

        Assert::throws(
            SifException::class,
            static function () use ($preview): void {
                (new CourseChangeEconomicPlanner())->plan(
                    $preview,
                    ['excess_resolution' => 'CREDIT'],
                    true
                );
            },
            409
        );
    }

    public function testRefundExcessRejectsMissingInvoiceContext(): void
    {
        $preview = $this->preview('100.00', '80.00', '100.00');
        $preview['invoice_resolution'] = 'NONE';

        Assert::throws(
            SifException::class,
            static function () use ($preview): void {
                (new CourseChangeEconomicPlanner())->plan(
                    $preview,
                    ['excess_resolution' => 'REFUND'],
                    true
                );
            },
            409
        );
    }

    public function testCompensationRejectsMissingInvoiceContext(): void
    {
        $preview = $this->preview('100.00', '140.00', '25.00');
        $preview['invoice_resolution'] = 'NONE';
        $preview['balance']['credits'] = [[
            'UUID_CREDIT' => 'credit-a',
            'IMPORT_DISPONIBLE' => '25.00',
        ]];

        Assert::throws(SifException::class, static function () use ($preview): void {
            (new CourseChangeEconomicPlanner())->plan(
                $preview,
                ['compensation_amount' => '20.00', 'uuid_credit' => 'credit-a'],
                true
            );
        }, 409);
    }

    public function testCompensationRejectsCreditOutsideCurrentBalance(): void
    {
        $preview = $this->preview('100.00', '140.00', '25.00');
        $preview['balance']['credits'] = [[
            'UUID_CREDIT' => 'credit-a',
            'IMPORT_DISPONIBLE' => '25.00',
        ]];

        Assert::throws(SifException::class, static function () use ($preview): void {
            (new CourseChangeEconomicPlanner())->plan(
                $preview,
                ['compensation_amount' => '20.00', 'uuid_credit' => 'credit-b'],
                true
            );
        }, 409);
    }

    private function preview(string $paid, string $target, string $balance = '0.00'): array
    {
        return [
            'source_enrollment_id' => 10,
            'target_course' => 'CURS-B',
            'invoice_resolution' => 'ONE',
            'holder' => [
                'name' => 'Client Test',
                'nif_cif' => '12345678Z',
            ],
            'balance' => ['available' => $balance],
            'impact' => [
                'paid_amount' => $paid,
                'target_total' => $target,
            ],
        ];
    }
}
