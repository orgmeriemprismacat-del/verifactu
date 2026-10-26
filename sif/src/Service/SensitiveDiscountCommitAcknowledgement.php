<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** A COMMIT exception can follow a durable commit. Never retry the write here. */
final class SensitiveDiscountCommitAcknowledgement
{
    /** Cleanup must not overwrite the original ambiguous-commit response. */
    public static function rollbackBestEffort(\PDO $db): bool
    {
        try { return !$db->inTransaction() || $db->rollBack() === true; }
        catch (\Throwable $error) { return false; }
    }

    public static function commit(\PDO $db, string $publicMessage): void
    {
        try {
            if ($db->commit() === true) return;
        } catch (\Throwable $error) {
            // Do not expose driver messages or infer rollback from an exception.
        }
        throw SifException::conflict($publicMessage);
    }
}
