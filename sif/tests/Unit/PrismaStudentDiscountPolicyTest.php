<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\PrismaStudentDiscountPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class PrismaStudentDiscountPolicyTest
{
    public function testEmptyHistoryIsNotEligible(): void
    {
        $result = (new PrismaStudentDiscountPolicy())->evaluate([]);

        Assert::same(false, $result['eligible']);
        Assert::same('NO_ELIGIBLE_HISTORY', $result['reason']);
        Assert::same(PrismaStudentDiscountPolicy::RULE_VERSION, $result['rule_version']);
    }

    public function testEligibleNormalHistoryStillWinsWhenExcludedRowsArePresent(): void
    {
        $result = (new PrismaStudentDiscountPolicy())->evaluate([
            [
                'ID' => 40,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '120.00',
                'GENERAT' => 0,
                'INSC_CURS' => 'D',
            ],
            [
                'ID' => 41,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '40.00',
                'GENERAT' => 0,
                'INSC_CURS' => '1',
            ],
            [
                'ID' => 42,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '120.00',
                'GENERAT' => 0,
                'INSC_CURS' => 'M',
            ],
        ]);

        Assert::same(true, $result['eligible']);
        Assert::same('POSITIVE_PAYMENT', $result['reason']);
        Assert::same(41, $result['evidence']['source_id']);
    }

    public function testPaidHistoryIsEligibleAndPreservesEvidence(): void
    {
        $result = (new PrismaStudentDiscountPolicy())->evaluate([[
            'ID' => 41,
            'A_PAGAR' => '120.00',
            'PAGAMENT' => '40.00',
            'GENERAT' => 0,
            'IDPAG' => 700,
            'FACTURA_RELACIONADA' => null,
            'INSC_CURS' => '1',
        ]]);

        Assert::same(true, $result['eligible']);
        Assert::same('POSITIVE_PAYMENT', $result['reason']);
        Assert::same(41, $result['evidence']['source_id']);
        Assert::same(PrismaStudentDiscountPolicy::RULE_VERSION, $result['rule_version']);
    }

    public function testGiftCourseIsEligible(): void
    {
        $result = (new PrismaStudentDiscountPolicy())->evaluate([[
            'ID' => 42,
            'A_PAGAR' => '0.00',
            'PAGAMENT' => '0.00',
            'OBSERVACIONS' => 'CURS REGAL',
            'GIFT_RECONCILED' => 1,
            'GENERAT' => 0,
            'INSC_CURS' => '1',
        ]]);

        Assert::same(true, $result['eligible']);
        Assert::same('GIFT_COURSE', $result['reason']);
    }

    public function testUnreconciledGiftCannotUseGeneratedOrPaidBranches(): void
    {
        $policy = new PrismaStudentDiscountPolicy();
        foreach ([
            ['INSC_CURS' => 'R'],
            ['INSC_CURS' => '1', 'TIPUS_INSC' => 'R'],
            ['INSC_CURS' => '1', 'OBSERVACIONS' => 'CURS REGAL'],
        ] as $marker) {
            $row = $marker + ['ID' => 99, 'A_PAGAR' => '0.00', 'GENERAT' => 1];
            Assert::same(false, $policy->evaluate([$row])['eligible']);
            Assert::same(false, $policy->evaluate([array_replace($row, ['A_PAGAR' => 120, 'PAGAMENT' => 120])])['eligible']);
            Assert::same(true, $policy->evaluate([array_replace($row, ['GIFT_RECONCILED' => '1'])])['eligible']);
        }
    }

    public function testGeneratedHistoryIsEligibleUnderLegacyVersion(): void
    {
        $result = (new PrismaStudentDiscountPolicy())->evaluate([[
            'ID' => 43,
            'A_PAGAR' => '120.00',
            'PAGAMENT' => '0.00',
            'GENERAT' => 1,
            'INSC_CURS' => '1',
        ]]);

        Assert::same(true, $result['eligible']);
        Assert::same('GENERATED', $result['reason']);
    }

    public function testInvoiceBeforePaymentDoesNotGrantEligibilityUnderExecutableLegacyRule(): void
    {
        $result = (new PrismaStudentDiscountPolicy())->evaluate([[
            'ID' => 44,
            'A_PAGAR' => '120.00',
            'PAGAMENT' => '0.00',
            'GENERAT' => 0,
            'IDPAG' => 0,
            'FACTURA_RELACIONADA' => 901,
            'INSC_CURS' => '1',
        ]]);

        Assert::same(false, $result['eligible']);
        Assert::same('NO_ELIGIBLE_HISTORY', $result['reason']);
    }

    public function testExcludedStatusesDoNotGrantEligibility(): void
    {
        $result = (new PrismaStudentDiscountPolicy())->evaluate([
            [
                'ID' => 45,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '120.00',
                'GENERAT' => 0,
                'INSC_CURS' => 'D',
            ],
            [
                'ID' => 46,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '120.00',
                'GENERAT' => 0,
                'INSC_CURS' => 'M',
            ],
        ]);

        Assert::same(false, $result['eligible']);
        Assert::same('NO_ELIGIBLE_HISTORY', $result['reason']);
    }

    public function testGeneratedFlagMatchesLegacyWebSqlEqualsOne(): void
    {
        $base = [
            'ID' => 61,
            'A_PAGAR' => '120.00',
            'PAGAMENT' => '0.00',
            'GENERAT' => 0,
            'INSC_CURS' => '1',
        ];
        $policy = new PrismaStudentDiscountPolicy();
        foreach ([2, -1, 'no', 'false', '1abc'] as $value) {
            $result = $policy->evaluate([array_replace($base, ['GENERAT' => $value])]);
            Assert::same(false, $result['eligible']);
            Assert::same('NO_ELIGIBLE_HISTORY', $result['reason']);
        }
        foreach ([1, '1', '1.0', true] as $value) {
            $result = $policy->evaluate([array_replace($base, ['GENERAT' => $value])]);
            Assert::same(true, $result['eligible']);
            Assert::same('GENERATED', $result['reason']);
        }
    }

    public function testNullSqlStatusDoesNotAccreditPrismaStudentHistory(): void
    {
        $row = [
            'ID' => 62,
            'A_PAGAR' => '120.00',
            'PAGAMENT' => '50.00',
            'GENERAT' => 0,
            'INSC_CURS' => null,
        ];
        $policy = new PrismaStudentDiscountPolicy();
        $result = $policy->evaluate([$row]);
        Assert::same(false, $result['eligible']);
        unset($row['INSC_CURS']);
        $result = $policy->evaluate([$row]);
        Assert::same(false, $result['eligible']);

        // A non-NULL empty status is not excluded by the original SQL.
        $row['INSC_CURS'] = '';
        $result = $policy->evaluate([$row]);
        Assert::same(true, $result['eligible']);
        Assert::same('POSITIVE_PAYMENT', $result['reason']);
    }
}
