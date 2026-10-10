<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Ensures that only duplicate payment identities / receipt claims are treated
 * as potential idempotent retries. Unrelated PRIMARY collisions must surface.
 */
final class PaymentDuplicateKeyClassificationTest
{
    public function testRecognizesOnlySupportedIdempotencyAndReceiptConstraints(): void
    {
        foreach ([
            "Duplicate entry 'K' for key 'IDEMPOTENCY_KEY'",
            "Duplicate entry 'K' for key 'uq_payment_external_receipt_type_value'",
            "Duplicate entry 'DS_ORDER|123' for key 'PRIMARY'",
            "Duplicate entry 'PROVIDER_REF|PSP-123' for key 'PRIMARY'",
            "Duplicate entry 'BANK_REFERENCE|BR-123' for key 'payment_external_receipt_claim.PRIMARY'",
            "Duplicate entry 'BANK_REF|BR-123' for key 'PRIMARY'",
        ] as $message) {
            Assert::same(true, $this->classifies($message), $message);
        }
    }

    public function testDoesNotTreatUnrelatedPrimaryCollisionsAsPaymentRetries(): void
    {
        foreach ([
            "Duplicate entry 'unrelated-row' for key 'PRIMARY'",
            "Duplicate entry '9a00-1234' for key 'PRIMARY'",
            "Duplicate entry 'A' for key 'unrelated_unique_key'",
            "Duplicate entry 'PROVIDER_REF|123' for key 'unrelated_unique_key'",
        ] as $message) {
            Assert::same(false, $this->classifies($message), $message);
        }
    }

    public function testRequiresMySqlDuplicateIntegrityError(): void
    {
        Assert::same(false, $this->classifies(
            "Duplicate entry 'DS_ORDER|123' for key 'PRIMARY'",
            1205,
            'HY000'
        ));
        Assert::same(false, $this->classifies(
            "Duplicate entry 'DS_ORDER|123' for key 'PRIMARY'",
            1062,
            'HY000'
        ));
    }

    private function classifies(
        string $message,
        int $driverCode = 1062,
        string $sqlState = '23000'
    ): bool {
        $exception = new \PDOException($message, $sqlState);
        $exception->errorInfo = [$sqlState, $driverCode, $message];
        $service = (new \ReflectionClass(PaymentService::class))->newInstanceWithoutConstructor();
        return (new \ReflectionMethod(PaymentService::class, 'isDuplicateKeyException'))
            ->invoke($service, $exception);
    }
}
