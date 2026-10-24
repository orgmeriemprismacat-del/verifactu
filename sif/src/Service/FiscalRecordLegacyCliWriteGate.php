<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Emergency cutover fence for the old fiscal-record CLI writer.
 * Only disposable, explicitly opted-in tests may exercise that legacy path.
 * Operators must use the authenticated UC-074 approval/execution route.
 */
final class FiscalRecordLegacyCliWriteGate
{
    public function assertAllowed(string $environment, string|false $optIn): void
    {
        if (strtolower(trim($environment)) !== 'test' || $optIn !== '1') {
            throw SifException::forbidden(
                'Legacy fiscal record CLI writes are disabled; use approved UC-074 workflow'
            );
        }
    }
}
