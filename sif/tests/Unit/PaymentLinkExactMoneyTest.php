<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentLinkService;
use ReflectionClass;
use RuntimeException;

/** Pure isolated money-contract checks without DB or Redsys. */
final class PaymentLinkExactMoneyTest
{
    private function service(): PaymentLinkService
    {
        return (new ReflectionClass(PaymentLinkService::class))->newInstanceWithoutConstructor();
    }

    private function canonical(mixed $raw, bool $positive = true): string
    {
        return (new \ReflectionMethod(PaymentLinkService::class, 'canonicalAmount'))
            ->invoke($this->service(), $raw, $positive);
    }

    private function same(mixed $a, mixed $b): void
    {
        if ($a !== $b) throw new RuntimeException('Exact money assertion failed');
    }

    public function testCanonicalCentsAreExact(): void
    {
        $this->same('90.00', $this->canonical('90'));
        $this->same('90.90', $this->canonical('90.9'));
        $this->same('90.99', $this->canonical('90.99'));
        $this->same('0.01', $this->canonical('0.01'));
        $this->same('999999999999.99', $this->canonical('999999999999.99'));
        $this->same('4.00', $this->canonical(4));
        $this->same('0.00', $this->canonical('0', false));
    }

    public function testRejectsExtraPrecisionWithoutRounding(): void
    {
        foreach (['1.999','1.001','0.000','1.000','2.345','1e2','-1.00',
            '+1.00','01.00',' 1.00','1.00 ','','NaN'] as $value) {
            try {
                $this->canonical($value);
                throw new RuntimeException('Accepted invalid money: ' . $value);
            } catch (SifException $expected) {
                // Correct; never silently round.
            }
        }
    }

    public function testRejectsFloatingPointInput(): void
    {
        foreach ([1.23,0.01,INF,NAN] as $value) {
            try {
                $this->canonical($value);
                throw new RuntimeException('Accepted float money');
            } catch (SifException $expected) {
            }
        }
    }

    public function testZeroCannotStartPaymentLink(): void
    {
        try {
            $this->canonical('0.00', true);
            throw new RuntimeException('Zero was accepted for payment link');
        } catch (SifException $expected) {
        }
    }
}
