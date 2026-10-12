<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * The callback can be authenticated while a concurrent operator revokes
 * the intent. Re-check its locked state before writing the first CHARGE.
 *
 * This guard applies ONLY to a not-yet-settled receipt. A previously committed
 * CHARGE follows the separate immutable replay path, including when the
 * intent has since been revoked. Do not recompute its original allocations.
 *
 * Expiration is deliberately checked when the FIRST callback is recorded:
 * a previously accepted callback should not become invalid merely because
 * the worker runs after its original expiration time.
 */
final class SharedReceiptFirstSettlementIntentGate
{
    public function assertPending(array $lockedIntent): void
    {
        if (strtoupper(trim((string) ($lockedIntent['STATUS'] ?? ''))) !== 'PENDING') {
            throw SifException::conflict(
                'Shared Redsys receipt intent is no longer pending; reconcile before first settlement'
            );
        }
    }
}
