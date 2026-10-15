<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackMultiRecipientLockedCoverageRepository;

/**
 * Read-only boundary, not a payment worker. All SIF evidence is reread under
 * locks in ONE transaction. The resulting plan is informative ONLY: locks
 * are released on return and must be reacquired for actual settlement.
 */
final class PackMultiRecipientLockedPreflightService
{
    public function __construct(
        private ?PackMultiRecipientLockedCoverageRepository $coverage = null
    ) {
        $this->coverage ??= new PackMultiRecipientLockedCoverageRepository();
    }

    public function preview(PDO $db, string $uuidOperation, string $dsOrder): array
    {
        if ($db->inTransaction()) {
            throw SifException::conflict(
                'PACK read-only preflight owns its entire transaction; nested transactions are forbidden'
            );
        }
        return (new TransactionRunner($db))->run(
            fn (PDO $lockedDb): array => $this->coverage->planLocked(
                $lockedDb, $uuidOperation, $dsOrder
            )
        );
    }
}
