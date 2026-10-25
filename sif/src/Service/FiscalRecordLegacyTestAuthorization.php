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
        (new FiscalRecordLegacyCliWriteGate())->assertAllowed(
            $environment, '1', $dsn
        );
        return new self();
    }
}
