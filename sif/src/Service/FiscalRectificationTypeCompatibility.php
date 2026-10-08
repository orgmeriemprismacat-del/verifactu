<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class FiscalRectificationTypeCompatibility
{
    public function assertCompatible(array $invoice, string $rectificationType): void
    {
        $sourceType = strtoupper(trim((string) ($invoice['TIPUS_FACTURA'] ?? '')));
        $rectificationType = strtoupper(trim($rectificationType));

        if (!in_array($rectificationType, ['R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw SifException::validation('Invalid rectification invoice type');
        }

        $sourceIsSimplified = in_array($sourceType, ['F2', 'R5'], true);

        if ($sourceIsSimplified && $rectificationType !== 'R5') {
            throw SifException::conflict(
                'A simplified invoice must be rectified with type R5'
            );
        }

        if (!$sourceIsSimplified && $rectificationType === 'R5') {
            throw SifException::conflict(
                'R5 can only rectify a simplified invoice'
            );
        }
    }
}
