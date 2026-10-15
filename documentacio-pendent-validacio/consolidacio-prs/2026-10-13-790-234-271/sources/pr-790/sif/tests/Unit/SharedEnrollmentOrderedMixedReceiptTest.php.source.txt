<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedEnrollmentOrderedNetSharePlanner;
use Prisma\Sif\Service\SharedInstallmentFiscalLineBuilder;
use Prisma\Sif\Service\SharedOrderedReceiptAttributionGuard;
use Prisma\Sif\Service\SharedOrderedReceiptCommercialGuard;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Regression scenarios prepared for the approved order-by-enrollment policy.
 * Real PHP/MySQL/worker/E2E execution is intentionally deferred.
 */
final class SharedEnrollmentOrderedMixedReceiptTest
{
    private const A = '11111111-1111-4111-8111-111111111111';
    private const B = '22222222-2222-4222-8222-222222222222';
    private const INV_A = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const INV_B = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private function lines(string $previousA = '0.00', string $previousB = '0.00'): array
    {
        return [
            [
                'uuid_line' => self::B, 'ordinal' => 1, 'id_insc' => 502,
                'net_amount' => '100.00', 'covered_before' => $previousB,
            ],
            [
                'uuid_line' => self::A, 'ordinal' => 2, 'id_insc' => 501,
                'net_amount' => '100.00', 'covered_before' => $previousA,
            ],
        ];
    }

    public function testFirstEightyGoesToEarliestEnrollmentNotProportionally(): void
    {
        $plan = (new SharedEnrollmentOrderedNetSharePlanner())->plan($this->lines(), '80.00');
        Assert::same('80.00', $plan[self::A]);
        Assert::same('0.00', $plan[self::B]);
    }

    public function testNextHundredTwentyConservesTwentyAndHundred(): void
    {
        $plan = (new SharedEnrollmentOrderedNetSharePlanner())
            ->plan($this->lines('80.00', '0.00'), '120.00');
        Assert::same('20.00', $plan[self::A]);
        Assert::same('100.00', $plan[self::B]);
    }

    public function testOneCentNumericEnrollmentOrderAndExistingCoverage(): void
    {
        $rows = [
            ['uuid_line' => self::A, 'ordinal' => 1, 'id_insc' => 10,
                'net_amount' => '0.02', 'covered_before' => '0.00'],
            ['uuid_line' => self::B, 'ordinal' => 2, 'id_insc' => 2,
                'net_amount' => '0.01', 'covered_before' => '0.00'],
        ];
        $plan = (new SharedEnrollmentOrderedNetSharePlanner())->plan($rows, '0.02');
        Assert::same('0.01', $plan[self::B]);
        Assert::same('0.01', $plan[self::A]);
    }

    public function testFiscalBuilderKeepsPreviousCommercialDiscountAndIssuedNet(): void
    {
        $commercial = [
            [
                'uuid_line' => self::A, 'ordinal' => 1, 'id_insc' => 501,
                'recipient_key' => 'NIF:TEST', 'description' => 'Curs 501',
                'gross_amount' => '100.00', 'discount_amount' => '0.00',
                'net_amount' => '100.00', 'covered_before' => '0.00',
                'discount_materialized_before' => '0.00',
                'tax_regime' => 'EXEMPT', 'exemption_reason' => 'E1',
            ],
            [
                'uuid_line' => self::B, 'ordinal' => 2, 'id_insc' => 502,
                'recipient_key' => 'NIF:TEST', 'description' => 'Curs 502',
                'gross_amount' => '125.00', 'discount_amount' => '25.00',
                'net_amount' => '100.00', 'covered_before' => '0.00',
                'discount_materialized_before' => '0.00',
                'tax_regime' => 'EXEMPT', 'exemption_reason' => 'E1',
                'discount_origin' => 'BECA', 'discount_text' => 'Descompte aprovat',
            ],
        ];
        $builder = new SharedInstallmentFiscalLineBuilder();
        $first = $builder->buildOrderedFromLockedCoverage($commercial, '80.00', 'NIF:TEST');
        Assert::same('80.00', $first['totals']['total']);
        Assert::same(1, count($first['net_line_links']));
        Assert::same(501, $first['net_line_links'][0]['id_insc']);
        Assert::same('80.00', $first['net_line_links'][0]['net_amount']);
        $commercial[0]['covered_before'] = '80.00';
        $second = $builder->buildOrderedFromLockedCoverage($commercial, '120.00', 'NIF:TEST');
        Assert::same('120.00', $second['totals']['total']);
        Assert::same('25.00', $second['totals']['discount']);
        Assert::same('20.00', $second['net_line_links'][0]['net_amount']);
        Assert::same('100.00', $second['net_line_links'][1]['net_amount']);
        Assert::same($second['net_line_links'], $second['shared_net_line_links']);
    }

    public function testGlobalFundGuardRejectsInvoiceOrderThatSkipsEarlierEnrollment(): void
    {
        $coverage = $this->fundCoverage();
        Assert::throws(SifException::class, fn () =>
            (new SharedOrderedReceiptAttributionGuard())->assertConsistent(
                $coverage, [
                    $this->attribution(self::INV_B, 102, 502, '80.00')
                ], '80.00'
            ), 409);
    }

    public function testGlobalFundGuardAcceptsExactMixedAttribution(): void
    {
        $coverage = $this->fundCoverage();
        // A has already received 20: only 80 remain before allocating to B.
        $coverage[1]['paid_before'] = '20.00';
        (new SharedOrderedReceiptAttributionGuard())->assertConsistent(
            $coverage, [
                $this->attribution(self::INV_B, 102, 502, '20.00'),
                $this->attribution(self::INV_A, 101, 501, '80.00'),
            ], '100.00'
        );
    }

    public function testMixedRouteCannotPayLaterIssuedInvoiceBeforeEarlierUnbilledEnrollment(): void
    {
        $commercial = $this->commercialCapacity();
        // Only B/502 has an issued fiscal invoice. A/501 is fully unbilled.
        $fiscal = [[
            'uuid_factura' => self::INV_B, 'invoice_line_id' => 102,
            'id_insc' => 502, 'total' => '100.00', 'paid_before' => '0.00',
        ]];
        Assert::throws(SifException::class, fn () =>
            (new SharedOrderedReceiptCommercialGuard())->assertConsistent(
                $commercial, $fiscal,
                [$this->attribution(self::INV_B, 102, 502, '80.00')],
                '80.00'
            ), 409);
    }

    public function testMixedCommercialGuardAcceptsFirstEightyThenTwentyAndHundred(): void
    {
        $commercial = $this->commercialCapacity();
        $first = [
            ['uuid_factura' => self::INV_A, 'invoice_line_id' => 101,
                'id_insc' => 501, 'total' => '80.00', 'paid_before' => '0.00'],
            ['uuid_factura' => self::INV_B, 'invoice_line_id' => 102,
                'id_insc' => 502, 'total' => '100.00', 'paid_before' => '0.00'],
        ];
        $guard = new SharedOrderedReceiptCommercialGuard();
        $guard->assertConsistent($commercial, $first, [
            $this->attribution(self::INV_A, 101, 501, '80.00'),
        ], '80.00');
        $next = [
            ['uuid_factura' => self::INV_A, 'invoice_line_id' => 101,
                'id_insc' => 501, 'total' => '80.00', 'paid_before' => '80.00'],
            ['uuid_factura' => self::INV_A, 'invoice_line_id' => 103,
                'id_insc' => 501, 'total' => '20.00', 'paid_before' => '0.00'],
            ['uuid_factura' => self::INV_B, 'invoice_line_id' => 102,
                'id_insc' => 502, 'total' => '100.00', 'paid_before' => '0.00'],
        ];
        $guard->assertConsistent($commercial, $next, [
            $this->attribution(self::INV_A, 103, 501, '20.00'),
            $this->attribution(self::INV_B, 102, 502, '100.00'),
        ], '120.00');
    }

    public function testMixedCommercialGuardRejectsIncompleteOrForeignFundOrigin(): void
    {
        $commercial = $this->commercialCapacity();
        Assert::throws(SifException::class, fn () =>
            (new SharedOrderedReceiptCommercialGuard())->assertConsistent(
                $commercial,
                [['id_insc' => 999, 'paid_before' => '0.00']],
                [$this->attribution(self::INV_B, 102, 502, '1.00')],
                '1.00'
            ), 409);
    }

    public function testOverpaymentOrDuplicatedFrozenLineFailsClosed(): void
    {
        $planner = new SharedEnrollmentOrderedNetSharePlanner();
        Assert::throws(SifException::class, fn () =>
            $planner->plan($this->lines(), '200.01'), 409);
        $broken = $this->lines();
        $broken[1]['uuid_line'] = self::B;
        Assert::throws(SifException::class, fn () =>
            $planner->plan($broken, '1.00'), 409);
    }

    public function testThreeInstallmentsEightySixtySixtyPreserveEnrollmentOrder(): void
    {
        $planner = new SharedEnrollmentOrderedNetSharePlanner();
        Assert::same([self::A => '80.00', self::B => '0.00'], $planner->plan($this->lines(), '80.00'));
        Assert::same([self::A => '20.00', self::B => '40.00'],
            $planner->plan($this->lines('80.00', '0.00'), '60.00'));
        Assert::same([self::A => '0.00', self::B => '60.00'],
            $planner->plan($this->lines('100.00', '40.00'), '60.00'));
    }

    public function testPreissuedTwoHundredReceivesFirstEightyOnExistingCoverage(): void
    {
        (new SharedOrderedReceiptAttributionGuard())->assertConsistent(
            $this->fundCoverage(), [$this->attribution(self::INV_A, 101, 501, '80.00')], '80.00'
        );
    }

    public function testMixedThirtyExistingAndTwentyNewCoverageOfSameEnrollment(): void
    {
        $coverage = [
            ['uuid_factura' => self::INV_A, 'invoice_line_id' => 101,
                'id_insc' => 501, 'total' => '30.00', 'paid_before' => '0.00'],
            ['uuid_factura' => self::INV_B, 'invoice_line_id' => 103,
                'id_insc' => 501, 'total' => '20.00', 'paid_before' => '0.00'],
        ];
        (new SharedOrderedReceiptAttributionGuard())->assertConsistent($coverage, [
            $this->attribution(self::INV_A, 101, 501, '30.00'),
            $this->attribution(self::INV_B, 103, 501, '20.00'),
        ], '50.00');
    }

    private function commercialCapacity(): array
    {
        return [
            [
                'uuid_line' => self::A, 'ordinal' => 1,
                'id_insc' => 501, 'net_amount' => '100.00',
            ],
            [
                'uuid_line' => self::B, 'ordinal' => 2,
                'id_insc' => 502, 'net_amount' => '100.00',
            ],
        ];
    }

    private function fundCoverage(): array
    {
        return [
            [
                'uuid_factura' => self::INV_B, 'invoice_line_id' => 102, 'id_insc' => 502,
                'total' => '100.00', 'paid_before' => '0.00',
            ],
            [
                'uuid_factura' => self::INV_A, 'invoice_line_id' => 101, 'id_insc' => 501,
                'total' => '100.00', 'paid_before' => '0.00',
            ],
        ];
    }

    private function attribution(string $uuid, int $line, int $insc, string $amount): array
    {
        return [
            'uuid_factura' => $uuid, 'invoice_line_id' => $line,
            'id_insc' => $insc, 'amount' => $amount,
        ];
    }
}
