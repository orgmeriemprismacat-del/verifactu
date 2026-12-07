<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

/** An application receipt is distinct from the pool of credit funding it. */
final class CreditCompensationReceiptIdentity
{
    public static function reference(string $creditUuid, string $applicationKey): string
    {
        return 'COMP|' . hash('sha256', $creditUuid . '|' . $applicationKey);
    }

    public static function matches(array $payment, string $creditUuid): bool
    {
        if ($creditUuid === '') { return false; }
        $reference = (string) ($payment['PROVIDER_REF'] ?? '');
        if (hash_equals($creditUuid, $reference)) { return true; } // Historical application.
        $key = (string) ($payment['IDEMPOTENCY_KEY'] ?? '');
        return $key !== '' && hash_equals(self::reference($creditUuid, $key), $reference);
    }
}
