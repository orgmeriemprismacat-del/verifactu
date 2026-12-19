<?php
declare(strict_types=1);

namespace Prisma\Sif\Exception;

final class OwningTransactionRollbackRequired extends \RuntimeException
{
    public function __construct(
        \Throwable $original,
        public readonly \Throwable $cleanupFailure
    ) {
        parent::__construct(
            'Transfer savepoint cleanup failed; rollback owning transaction: '.$cleanupFailure->getMessage(),
            0,
            $original
        );
    }
}
