<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualPaymentPayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;

final class ManualPaymentExactAmountTest
{
    private function payload(mixed $amount): array
    {
        return (new ManualPaymentPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'method' => 'TRANSFERENCIA',
                'amount' => $amount,
                'movement_date' => '2026-10-11 10:00:00',
                'reference' => 'TRANSFER-TEST-123',
            ]
        );
    }

    public function testPreservesLargeExactCentAmount(): void
    {
        $result = $this->payload('9999999999.99');
        Assert::same('9999999999.99', $result['amount']);
        Assert::same('9999999999.99', $result['allocations'][0]['amount']);
    }

    public function testAcceptsExactIntegerAndCommaDecimal(): void
    {
        Assert::same('20.00', $this->payload(20)['amount']);
        Assert::same('20.30', $this->payload('20,30')['amount']);
    }

    public function testRejectsSubCentAmountWithoutRounding(): void
    {
        Assert::throws(SifException::class, fn () => $this->payload('10.005'), 422);
    }

    public function testRejectsInvalidAndNonPositiveAmounts(): void
    {
        foreach (['0.00', '-1.00', '1e3', '10000000000.00', 'NaN', ''] as $invalid) {
            Assert::throws(SifException::class, fn () => $this->payload($invalid), 422);
        }
    }

    public function testPreservesExistingInvoiceIdempotencyKey(): void
    {
        $result = $this->payload('20.30');
        Assert::same('TRANSFERENCIA|REF:TRANSFER-TEST-123', $result['idempotency_key']);
        Assert::same('TRANSFERENCIA', $result['method']);
        Assert::same('INTRANET', $result['source_channel']);
    }
}
