<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;

final class RedsysPackSnapshotExactCentsTest
{
    private function snapshot(string $first = '0.10', string $second = '0.20'): array
    {
        $items = [];
        foreach ([$first, $second] as $i => $amount) {
            $items[] = [
                'ordinal' => $i + 1,
                'inscription' => [
                    'ID' => $i + 11,
                    'IDPAG' => 999,
                    'ANY' => 2026,
                    'MES' => '10',
                    'NOM' => 'Participant ' . $i,
                    'DNI' => '12345678Z',
                    'TOTAL' => $amount,
                ],
                'course' => ['NOM_CURS' => 'Curs ' . $i],
            ];
        }
        return ['pack' => ['ID_PACK' => 7], 'items' => $items];
    }

    private function check(array $snapshot, string $total): void
    {
        $object = (new \ReflectionClass(RedsysPaymentIntentService::class))
            ->newInstanceWithoutConstructor();
        (new \ReflectionMethod(RedsysPaymentIntentService::class, 'validatePackSnapshot'))
            ->invoke($object, $snapshot, 999, '7', $total);
    }

    public function testAcceptedSumUsesExactCents(): void
    {
        $this->check($this->snapshot('0.10', '0.20'), '0.30');
    }

    public function testRejectsHiddenSubCentsRatherThanRounding(): void
    {
        Assert::throws(SifException::class,
            fn () => $this->check($this->snapshot('10.005', '20.00'), '30.01'), 422);
    }

    public function testRejectsWrongPackTotal(): void
    {
        Assert::throws(SifException::class,
            fn () => $this->check($this->snapshot('10.25', '20.00'), '30.26'), 409);
    }

    public function testPreservesExactHighValueTotals(): void
    {
        $this->check($this->snapshot('9999999999.98', '0.01'), '9999999999.99');
    }

    public function testRejectsNegativeAndExponentLineValues(): void
    {
        foreach (['-1.00', '1e2', '2.345'] as $bad) {
            Assert::throws(SifException::class,
                fn () => $this->check($this->snapshot($bad, '0.50'), '1.00'), 422);
        }
    }
}
