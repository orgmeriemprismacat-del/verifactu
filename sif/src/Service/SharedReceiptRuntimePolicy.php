<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Explicit TEST/DEV-only opt-in. No environment is automatically enabled,
 * and PRE/PROD cannot accidentally activate the unfinished shared pipeline.
 */
final class SharedReceiptRuntimePolicy
{
    public function assertDevelopmentDatabase(\PDO $db): void
    {
        $name = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if (preg_match('/^sif_(?:dev|test)(?:_[a-z0-9_]+)?$/D', $name) !== 1) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Shared PACK/GRUP settlement is forbidden outside sif_dev/sif_test databases'
            );
        }
    }

    public function enabled(): bool
    {
        $environment = strtoupper(trim((string) (getenv('SIF_ENV') ?: '')));
        return in_array($environment, ['TEST', 'TESTING', 'DEV', 'DEVELOPMENT'], true)
            && (string) (getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') ?: '') === '1';
    }
}
