<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Pure contract tests: no MySQL required; full payment persistence is covered
 * by Uc002ExternalReceiptIdentityContractTest with isolated sif_test* MySQL.
 */
final class PaymentReceiptIdentityTest
{
    public function testProviderOnlyReceivesItsOwnUniqueClaim(): void
    {
        Assert::same([[
            'key' => 'PROVIDER_REF|PSP-TEST-100',
            'aliases' => ['PROVIDER_REF|PSP-TEST-100'],
            'type' => 'PROVIDER_REF',
            'value' => 'PSP-TEST-100',
        ]], $this->receipts(['provider_ref' => 'PSP-TEST-100']));
    }

    public function testBankReceiptPreservesCanonicalAndLegacyAlias(): void
    {
        Assert::same([[
            'key' => 'BANK_REFERENCE|BANK-TEST-100',
            'aliases' => [
                'BANK_REFERENCE|BANK-TEST-100',
                'BANK_REF|BANK-TEST-100',
            ],
            'type' => 'BANK_REFERENCE',
            'value' => 'BANK-TEST-100',
        ]], $this->receipts(['reference' => 'BANK-TEST-100']));
    }

    public function testAllThreeExternalReceiptIdentifiersAreRetained(): void
    {
        $result = $this->receipts([
            'ds_order' => '123456789012',
            'provider_ref' => 'PSP-1234',
            'reference' => 'BANK-1234',
        ]);
        Assert::same(3, count($result));
        Assert::same(['DS_ORDER', 'PROVIDER_REF', 'BANK_REFERENCE'], array_column($result, 'type'));
        Assert::same(
            ['DS_ORDER|123456789012', 'PROVIDER_REF|PSP-1234', 'BANK_REFERENCE|BANK-1234'],
            array_column($result, 'key')
        );
    }

    public function testProviderIdentifierCannotContradictStoredPaymentMetadata(): void
    {
        $repository = $this->repository();
        $check = new \ReflectionMethod($repository, 'assertReceiptCompatibleWithPayment');
        $exception = Assert::throws(
            SifException::class,
            static fn () => $check->invoke(
                $repository,
                ['type' => 'PROVIDER_REF', 'value' => 'PSP-B'],
                ['PROVIDER_REF' => 'PSP-A']
            ),
            409
        );
        Assert::same('External receipt identifier conflicts with existing payment metadata', $exception->getMessage());
    }

    private function receipts(array $payload): array
    {
        $repository = $this->repository();
        $method = new \ReflectionMethod($repository, 'externalReceipts');
        return $method->invoke($repository, $payload);
    }

    private function repository(): PaymentRepository
    {
        return new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        );
    }
}

