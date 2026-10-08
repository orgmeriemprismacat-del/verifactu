<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseIntentSnapshotValidator;
use Prisma\Sif\Tests\Support\Assert;

final class CourseIntentSnapshotValidatorTest
{
    public function testAcceptsFractionWithinFrozenCoverageCapacity(): void
    {
        (new CourseIntentSnapshotValidator())->validate(
            $this->snapshot('120.00', '40.00'),
            400,
            '410',
            '40.00'
        );

        Assert::same(true, true);
    }

    public function testRejectsCourseIntentWithoutCoverageCapacity(): void
    {
        $snapshot = $this->snapshot('120.00', '40.00');
        unset($snapshot['inscription']['A_PAGAR']);

        Assert::throws(
            SifException::class,
            static function () use ($snapshot): void {
                (new CourseIntentSnapshotValidator())->validate(
                    $snapshot,
                    400,
                    '410',
                    '40.00'
                );
            },
            422
        );
    }

    public function testRejectsPaymentAboveCoverageCapacity(): void
    {
        Assert::throws(
            SifException::class,
            function (): void {
                (new CourseIntentSnapshotValidator())->validate(
                    $this->snapshot('30.00', '40.00'),
                    400,
                    '410',
                    '40.00'
                );
            },
            409
        );
    }

    private function snapshot(string $capacity, string $payment): array
    {
        return [
            'inscription' => [
                'ID' => 410,
                'IDPAG' => 400,
                'ANY' => 2026,
                'MES' => '10',
                'CURS' => 'ABC',
                'NOM' => 'Alumna',
                'DNI' => '12345678Z',
                'A_PAGAR' => $capacity,
            ],
            'course' => [
                'NOM_CURS' => 'Curs de prova',
            ],
            'payment' => [
                'amount' => $payment,
            ],
        ];
    }
}
