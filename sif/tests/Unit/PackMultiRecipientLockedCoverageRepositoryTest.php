<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackMultiRecipientLockedCoverageRepository;
use Prisma\Sif\Tests\Support\Assert;

/** Pure field/invariant tests; NO PDO connection or MySQL coverage claim. */
final class PackMultiRecipientLockedCoverageRepositoryTest
{
    private function call(string $method, mixed ...$arguments): mixed
    {
        $reflection = new \ReflectionMethod(PackMultiRecipientLockedCoverageRepository::class, $method);
        return $reflection->invoke(null, ...$arguments);
    }

    public function testRejectsRoundedAndExponentMonetaryEvidence(): void
    {
        Assert::same(109, $this->call('cents', '1.09'));
        Assert::same(100, $this->call('cents', '1'));
        foreach (['1.009', '1e0', '-0.01', '01.00', '0,01'] as $bad) {
            Assert::throws(SifException::class, fn () => $this->call('cents', $bad), 422);
        }
        Assert::throws(SifException::class, fn () => $this->call('cents', 1.01), 422);
    }

    public function testSignedDiscountCentsRemainExact(): void
    {
        Assert::same(-10, $this->call('signedCents', '-0.10'));
        Assert::same(30, $this->call('signedCents', '0.30'));
        Assert::throws(SifException::class, fn () => $this->call('signedCents', '-0.101'), 422);
    }

    public function testValidAndInvalidFiscalGraphUuids(): void
    {
        Assert::same(true, $this->call('uuid', 'abcd1111-1111-4111-8111-aaaaaaaaaaaa'));
        Assert::same(false, $this->call('uuid', 'not-a-uuid'));
        Assert::same(false, $this->call('uuid', 'abcd1111-1111-4111-8111-aaaaaaaaaaab '));
    }

    public function testBucketHasNoPaymentSideEffectsOrPayerInferences(): void
    {
        $bucket = $this->call('bucket', [
            'id_insc' => 701,
            'recipient_key' => 'NIF:12345678Z',
            'net' => 50,
        ], 'bbbb1111-1111-4111-8111-aaaaaaaaaaaa', 35, null, null);
        Assert::same('0.35', $bucket['pending_amount']);
        Assert::same('NOT_ISSUED', $bucket['invoice_state']);
        Assert::same('LOCKED_RECONCILED', $bucket['coverage_status']);
        Assert::same(null, $bucket['invoice_uuid']);
    }
}
