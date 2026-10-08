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

        if (str_starts_with($sourceType, 'R')) {
            throw SifException::conflict(
                'Rectifying an already rectificative invoice requires an explicit fiscal policy'
            );
        }

        if (!in_array($sourceType, ['F1', 'F2', 'F3'], true)) {
            throw SifException::conflict(
                'Unsupported source invoice type for UC-005 rectification'
            );
        }

        $sourceIsSimplified = $sourceType === 'F2';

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
