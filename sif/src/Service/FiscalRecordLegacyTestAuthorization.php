<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Explicit test-only capability for invoking old fiscal record mutators.
 * Obtain only after verifying TEST environment and localhost sif_test* DSN.
 *
 * This is never needed by the UC-074-approved production path.
 */
final class FiscalRecordLegacyTestAuthorization
{
    private function __construct()
    {
    }

    public static function forIsolatedTest(string $environment, string $dsn): self
    {
        // Do not trust a caller-supplied 'test' label from code running in
        // another process environment (especially production).
        if (strtolower(trim((string) getenv('SIF_ENV'))) !== 'test') {
            throw \Prisma\Sif\Exception\SifException::forbidden(
                'Legacy fiscal records require the actual SIF_ENV=test runtime'
            );
        }
        (new FiscalRecordLegacyCliWriteGate())->assertAllowed(
            $environment, '1', $dsn
        );
        return new self();
    }
}
