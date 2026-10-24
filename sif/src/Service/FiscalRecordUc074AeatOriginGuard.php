<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail closed when a UC-074-approved record correction would have no genuine
 * AEAT snapshot to cancel or correct. The legacy CLI contract is unchanged.
 */
final class FiscalRecordUc074AeatOriginGuard
{
    public function assertOfficial(array $recordPayload): void
    {
        $original = $recordPayload['aeat_original'] ?? null;
        if (!is_array($original)
            || ($original['type'] ?? null) !== 'RegistroAlta'
            || !is_array($original['header'] ?? null)
            || $original['header'] === []
            || !is_array($original['record'] ?? null)
            || !is_array($original['record']['IDFactura'] ?? null)
            || $original['record']['IDFactura'] === []
            || !is_array($original['record']['SistemaInformatico'] ?? null)
            || $original['record']['SistemaInformatico'] === []
        ) {
            throw SifException::conflict(
                'UC-074 requires an immutable original AEAT RegistroAlta snapshot'
            );
        }
    }
}
