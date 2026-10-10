<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class FiscalRectificationTypeCompatibility
{
    public function assertCompatible(array $invoice, string $rectificationType): void
    {
        $sourceType = strtoupper(trim((string) ($invoice['TIPUS_FACTURA'] ?? '')));
        $sourceSeries = strtoupper(trim((string) ($invoice['TIPUS_SERIE'] ?? '')));
        $rectificationType = strtoupper(trim($rectificationType));

        if (!in_array($rectificationType, ['R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw SifException::validation('Invalid rectification invoice type');
        }

        if (in_array($sourceType, ['F1', 'F2'], true) && $sourceSeries !== 'A') {
            throw SifException::conflict(
                'Ordinary source invoice type/series is inconsistent for UC-005'
            );
        }

        if (str_starts_with($sourceType, 'R')) {
            throw SifException::conflict(
                'Rectifying an already rectificative invoice requires an explicit fiscal policy'
            );
        }

        if ($sourceType === 'F2') {
            throw SifException::conflict(
                'F2 rectification is not functionally accredited for UC-005 in SIF PrisMa 1.0.0'
            );
        }

        if ($sourceType === 'F3') {
            throw SifException::conflict(
                'F3 is outside the declared SIF PrisMa 1.0.0 functional scope'
            );
        }

        if ($sourceType !== 'F1') {
            throw SifException::conflict(
                'Unsupported source invoice type for UC-005 rectification'
            );
        }

        if ($rectificationType === 'R2') {
            throw SifException::conflict(
                'R2 is outside the declared SIF PrisMa 1.0.0 functional scope'
            );
        }

        if ($rectificationType === 'R5') {
            throw SifException::conflict(
                'R5 requires an accredited simplified-invoice source flow'
            );
        }
    }
}
