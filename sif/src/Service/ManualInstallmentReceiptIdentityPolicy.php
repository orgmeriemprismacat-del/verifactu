<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Preserve old idempotency aliases ONLY for the replay of persisted money. */
final class ManualInstallmentReceiptIdentityPolicy
{
    public function assertNewReceiptIdentity(string $idempotencyKey, bool $alreadyPersisted): void
    {
        if (!$alreadyPersisted
            && str_starts_with($idempotencyKey, 'MANUAL|FRACCIO|ID_INSC:')
        ) {
            throw SifException::validation(
                'New manual installment requires an immutable operation_id'
            );
        }
    }
}
