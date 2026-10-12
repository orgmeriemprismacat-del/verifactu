<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Explicit TEST/DEV-only opt-in. No environment is automatically enabled,
 * and PRE/PROD cannot accidentally activate the unfinished shared pipeline.
 */
final class SharedReceiptRuntimePolicy
{
    public function enabled(): bool
    {
        $environment = strtoupper(trim((string) (getenv('SIF_ENV') ?: '')));
        return in_array($environment, ['TEST', 'TESTING', 'DEV', 'DEVELOPMENT'], true)
            && (string) (getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') ?: '') === '1';
    }
}
