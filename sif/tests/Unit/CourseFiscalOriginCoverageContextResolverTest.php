<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseFiscalOriginCoverageContextResolver;
use Prisma\Sif\Tests\Support\Assert;

final class CourseFiscalOriginCoverageContextResolverTest
{
    public function testFullPaymentProducesExclusiveContext(): void
    {
        $result = (new CourseFiscalOriginCoverageContextResolver())->resolve(
            'ORDER-FULL-1',
            [
                'inscription' => [
                    'ID' => 11,
                    'IDPAG' => 400,
                    'A_PAGAR' => '120.00',
                    'FRACCIONAT' => 0,
                    'FRACCIO' => '',
                ],
                'payment' => [
                    'idpag' => 400,
                    'amount' => '120.00',
                ],
            ]
        );

        Assert::same('COURSE_ORIGIN_COVERAGE_V1', $result['version']);
        Assert::same('OBSERVABILITY_ONLY', $result['enforcement']);
        Assert::same('EXCLUSIVE', $result['mode']);
        Assert::same('120.00', $result['requested_covered_amount']);
        Assert::same('120.00', $result['legacy_a_pagar_upper_bound']);
        Assert::same('EXACT_CANDIDATE', $result['capacity_status']);
        Assert::same(true, $result['safe_for_shared_claim']);
    }

    public function testExplicitFractionProducesAllocatedUpperBoundContext(): void
    {
        $result = (new CourseFiscalOriginCoverageContextResolver())->resolve(
            'ORDER-FRACTION-1',
            [
                'inscription' => [
                    'ID' => 11,
                    'IDPAG' => 400,
                    'A_PAGAR' => '120.00',
                    'FRACCIONAT' => 1,
                    'FRACCIO' => '1/2',
                ],
                'payment' => [
                    'idpag' => 400,
                    'amount' => '40.00',
                ],
            ]
        );

        Assert::same('ALLOCATED', $result['mode']);
        Assert::same('LEGACY_FRACTION_SIGNAL', $result['reason_code']);
        Assert::same('UPPER_BOUND_ONLY', $result['capacity_status']);
        Assert::same(false, $result['safe_for_shared_claim']);
        Assert::same(true, $result['legacy_fractional_flag']);
        Assert::same(true, $result['legacy_fraction_history_present']);
    }

    public function testLowerPaymentWithoutFractionSignalRequiresReview(): void
    {
        $result = (new CourseFiscalOriginCoverageContextResolver())->resolve(
            'ORDER-AMBIGUOUS-1',
            [
                'inscription' => [
                    'ID' => 11,
                    'IDPAG' => 400,
                    'A_PAGAR' => '120.00',
                    'FRACCIONAT' => 0,
                    'FRACCIO' => '',
                ],
                'payment' => [
                    'idpag' => 400,
                    'amount' => '90.00',
                ],
            ]
        );

        Assert::same('REVIEW_REQUIRED', $result['mode']);
        Assert::same(
            'PAYMENT_BELOW_A_PAGAR_AMBIGUOUS_FRACTION_OR_DISCOUNT',
            $result['reason_code']
        );
        Assert::same(false, $result['safe_for_shared_claim']);
    }

    public function testRejectsPaymentAboveLegacyUpperBound(): void
    {
        Assert::throws(
            SifException::class,
            function (): void {
                (new CourseFiscalOriginCoverageContextResolver())->resolve(
                    'ORDER-OVER-1',
                    [
                        'inscription' => [
                            'ID' => 11,
                            'IDPAG' => 400,
                            'A_PAGAR' => '120.00',
                        ],
                        'payment' => [
                            'idpag' => 400,
                            'amount' => '121.00',
                        ],
                    ]
                );
            },
            409
        );
    }
}
